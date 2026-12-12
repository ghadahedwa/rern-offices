<?php

namespace App\Support\FeedbackResults;

use App\Models\OpinionAction;
use App\Models\OpinionStatus;
use App\Models\User;
use App\Support\Notifications\OpinionNotifications;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «الإجراء المتخذ» على آراء المواطنين — المحرّك والمصدر الواحد لقواعده (المرحلة ١).
 *
 * الشاشة والعدّاد والتقرير (المراحل التالية) تقرأ وتكتب من هنا وحده، فلا تتفرّع القواعد:
 *  - **الحالة تتغيّر بكتابة إجراء** لا بزرّ منفصل: «منتهٍ» لا تتم بلا نص، وإعادة الفتح بإجراء.
 *  - **الرأي بلا سجل «جديد»** (لا صفّ له) — ولا تعبئة للقديم.
 *  - **الكتابة بـ`feedback.actions` وبنطاق محافظات المستخدم وتاب يفتحه** — الرأي يُقرأ
 *    من OpinionsQuery نفسه (فلا يُكتب على ما لا يراه صاحبه).
 *  - **التعديل والحذف بصلاحيتين مستقلتين وسببٍ إجباري**: التعديل يحفظ الأصل ولا يغيّر الحالة،
 *    والحذف ناعم (يبقى مشطوباً) وتُعاد الحالة من آخر إجراءٍ باقٍ.
 */
final class OpinionActions
{
    public const NEW = 'new';

    public const IN_PROGRESS = 'in_progress';

    public const DONE = 'done';

    /** الحالات بترتيب دورتها؛ «جديد» ضمنية بلا صفّ، والإجراء يُنتج الأخيرتين وحدهما. */
    public const STATUSES = [self::NEW, self::IN_PROGRESS, self::DONE];

    /** الحالات التي يضبطها إجراء. */
    public const SETTABLE = [self::IN_PROGRESS, self::DONE];

    public const MAX_BODY = 2000;

    public const MAX_REASON = 500;

    /** مصدر الرأي (kind في اتحاد OpinionsQuery) ← التاب الذي يظهر فيه. */
    public const KINDS = [
        'rating'          => 'rating',
        'suggestion'      => 'suggestion',
        'digital_problem' => 'digital',
        'digital_reason'  => 'digital',
        'thanks'          => 'thanks',
        'needs'           => 'needs',
        'idea'            => 'idea',
        'problem'         => 'problem',
        'behavior'        => 'behavior',
    ];

    public static function isKind(string $kind): bool
    {
        return array_key_exists($kind, self::KINDS);
    }

    /** حالة رأي — «جديد» إن لم يُكتب عليه إجراء. */
    public static function statusOf(string $kind, int $id): string
    {
        return OpinionStatus::where('kind', $kind)->where('source_id', $id)->value('status') ?? self::NEW;
    }

    /**
     * حالات مجموعة آراء من نوعٍ واحد باستعلامٍ واحد (لصفوف الصفحة).
     *
     * @param  array<int, int>  $ids
     * @return array<int, string> المعرّف ← الحالة (كل معرّف مذكور، «جديد» لما بلا صفّ)
     */
    public static function statusesFor(string $kind, array $ids): array
    {
        $found = OpinionStatus::where('kind', $kind)->whereIn('source_id', $ids)->pluck('status', 'source_id')->all();

        return collect($ids)->mapWithKeys(fn ($id) => [$id => $found[$id] ?? self::NEW])->all();
    }

    /**
     * سجل إجراءات رأي، الأحدث أولاً. كل إجراء يحمل `reopened`: هل أعاد فتح رأيٍ كان منتهياً
     * (إجراء «قيد الإجراء» تالٍ لإجراءٍ «منتهٍ») — يُشتقّ من التسلسل فلا عمود ولا هجرة.
     */
    public static function historyOf(string $kind, int $id)
    {
        $previous = null;

        return OpinionAction::with('user:id,name', 'editor:id,name', 'deleter:id,name')
            ->where('kind', $kind)->where('source_id', $id)
            ->orderBy('id')->get()
            ->each(function (OpinionAction $action) use (&$previous) {
                // المحذوف خارج التسلسل: «أُعيد فتحه» تُحسب بين ما بقي فعلاً
                if ($action->isDeleted()) {
                    $action->reopened = false;

                    return;
                }

                $action->reopened = $previous === self::DONE && $action->status_after === self::IN_PROGRESS;
                $previous         = $action->status_after;
            })
            ->reverse()->values();
    }

    /** هل يستطيع المستخدم الكتابة على هذا الرأي (صلاحية + تاب + نطاق محافظات)؟ */
    public static function canWriteOn(?User $user, string $kind, int $id): bool
    {
        return FeedbackAccess::canWriteActions($user) && self::inScope($user, $kind, $id);
    }

    /** تعديل إجراءٍ على هذا الرأي: صلاحية التعديل + النطاق (على أي إجراء فيه لا إجراءاته وحدها). */
    public static function canEditOn(?User $user, string $kind, int $id): bool
    {
        return FeedbackAccess::canEditActions($user) && self::inScope($user, $kind, $id);
    }

    public static function canDeleteOn(?User $user, string $kind, int $id): bool
    {
        return FeedbackAccess::canDeleteActions($user) && self::inScope($user, $kind, $id);
    }

    /** الرأي داخل ما يراه المستخدم (تابٌ يفتحه + نطاق محافظاته). */
    private static function inScope(?User $user, string $kind, int $id): bool
    {
        if (! self::isKind($kind)) {
            return false;
        }

        $tab = self::KINDS[$kind];

        // الرأي يُقرأ من استعلام التاب نفسه: النطاق والسلة والتاب المسموح كلها هناك
        // (التاب غير المسموح كان يسقط فيه الاستعلام إلى أول تابٍ للمستخدم — لذا يُفحص أولاً)
        if (! FeedbackAccess::canViewOpinionTab($user, $tab)) {
            return false;
        }

        return OpinionsQuery::build(new FeedbackFilterSet, $user, '', $tab)
            ->where('o.kind', $kind)->where('o.id', $id)
            ->exists();
    }

    /**
     * يكتب إجراءً ويضبط حالة الرأي بنتيجته.
     *
     * @param  string  $status  الحالة بعد الإجراء: in_progress | done
     *
     * @throws AuthorizationException بلا صلاحية أو رأيٌ خارج النطاق/التاب
     * @throws ValidationException نصٌّ فارغ أو طويل أو حالةٌ غير مسموحة
     */
    public static function record(User $user, string $kind, int $id, string $body, string $status): OpinionAction
    {
        if (! self::canWriteOn($user, $kind, $id)) {
            throw new AuthorizationException;
        }

        $body = trim($body);

        if ($body === '') {
            // «منتهٍ» لا تتم بلا إجراء، وقيد الإجراء كذلك — كل تغيير حالة بنص
            throw ValidationException::withMessages(['body' => __('home.fr_action_body_required')]);
        }

        if (mb_strlen($body) > self::MAX_BODY) {
            throw ValidationException::withMessages(['body' => __('home.fr_action_body_max', ['max' => self::MAX_BODY])]);
        }

        if (! in_array($status, self::SETTABLE, true)) {
            throw ValidationException::withMessages(['status' => __('home.fr_action_status_invalid')]);
        }

        $before = self::statusOf($kind, $id);

        $action = DB::transaction(function () use ($user, $kind, $id, $body, $status) {
            $action = OpinionAction::create([
                'kind'         => $kind,
                'source_id'    => $id,
                'body'         => $body,
                'status_after' => $status,
                'user_id'      => $user->id,
            ]);

            OpinionStatus::updateOrCreate(
                ['kind' => $kind, 'source_id' => $id],
                ['status' => $status, 'updated_by' => $user->id],
            );

            return $action;
        });

        // بعد الاعتماد: الإجراء يغلق تنبيهات الرأي، وإعادة فتح المنتهي تنبّه الباقين (لا كاتبه)
        OpinionNotifications::actionRecorded($user, $kind, $id, $before, $status, $body);

        return $action;
    }

    /**
     * يعدّل نص إجراء (النص فقط — الحالة لا تتغيّر إلا بإجراءٍ جديد) بسببٍ إجباري، ويحفظ الأصل
     * عند أول تعديل.
     *
     * @throws AuthorizationException بلا صلاحية أو خارج النطاق
     * @throws ValidationException نصٌّ أو سببٌ ناقص/طويل
     * @throws ModelNotFoundException إجراءٌ ليس لهذا الرأي أو محذوف
     */
    public static function edit(User $user, string $kind, int $id, int $actionId, string $body, string $reason): OpinionAction
    {
        if (! self::canEditOn($user, $kind, $id)) {
            throw new AuthorizationException;
        }

        $body   = self::checkedBody($body);
        $reason = self::checkedReason($reason);

        return DB::transaction(function () use ($user, $kind, $id, $actionId, $body, $reason) {
            $action = self::liveAction($kind, $id, $actionId);

            if ($action->body === $body) {
                throw ValidationException::withMessages(['body' => __('home.fr_action_unchanged')]);
            }

            $action->forceFill([
                'original_body' => $action->original_body ?? $action->body,
                'body'          => $body,
                'edited_at'     => now(),
                'edited_by'     => $user->id,
                'edit_reason'   => $reason,
            ])->save();

            return $action;
        });
    }

    /**
     * يحذف إجراءً حذفاً ناعماً بسببٍ إجباري، ثم يُعيد حساب حالة الرأي من آخر إجراءٍ باقٍ
     * («جديد» إن لم يبقَ شيء).
     *
     * @throws AuthorizationException|ValidationException|ModelNotFoundException
     */
    public static function delete(User $user, string $kind, int $id, int $actionId, string $reason): void
    {
        if (! self::canDeleteOn($user, $kind, $id)) {
            throw new AuthorizationException;
        }

        $reason = self::checkedReason($reason);

        DB::transaction(function () use ($user, $kind, $id, $actionId, $reason) {
            $action = self::liveAction($kind, $id, $actionId);

            $action->forceFill([
                'deleted_at'    => now(),
                'deleted_by'    => $user->id,
                'delete_reason' => $reason,
            ])->save();

            $last = OpinionAction::where('kind', $kind)->where('source_id', $id)
                ->whereNull('deleted_at')->orderByDesc('id')->first();

            if ($last === null) {
                OpinionStatus::where('kind', $kind)->where('source_id', $id)->delete();

                return;
            }

            OpinionStatus::updateOrCreate(
                ['kind' => $kind, 'source_id' => $id],
                ['status' => $last->status_after, 'updated_by' => $user->id],
            );
        });
    }

    /** الإجراء المطلوب لهذا الرأي تحديداً وغير المحذوف — معرّفٌ مدسوس من رأيٍ آخر لا يُمسّ. */
    private static function liveAction(string $kind, int $id, int $actionId): OpinionAction
    {
        return OpinionAction::where('kind', $kind)->where('source_id', $id)
            ->whereNull('deleted_at')->lockForUpdate()->findOrFail($actionId);
    }

    private static function checkedBody(string $body): string
    {
        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages(['body' => __('home.fr_action_body_required')]);
        }

        if (mb_strlen($body) > self::MAX_BODY) {
            throw ValidationException::withMessages(['body' => __('home.fr_action_body_max', ['max' => self::MAX_BODY])]);
        }

        return $body;
    }

    private static function checkedReason(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('home.fr_action_reason_required')]);
        }

        if (mb_strlen($reason) > self::MAX_REASON) {
            throw ValidationException::withMessages(['reason' => __('home.fr_action_reason_max', ['max' => self::MAX_REASON])]);
        }

        return $reason;
    }
}
