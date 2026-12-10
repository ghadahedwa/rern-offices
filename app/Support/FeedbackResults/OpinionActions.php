<?php

namespace App\Support\FeedbackResults;

use App\Models\OpinionAction;
use App\Models\OpinionStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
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
 *  - السجل **لا يُعدَّل ولا يُحذف**.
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

        return OpinionAction::with('user:id,name')->where('kind', $kind)->where('source_id', $id)
            ->orderBy('id')->get()
            ->each(function (OpinionAction $action) use (&$previous) {
                $action->reopened = $previous === self::DONE && $action->status_after === self::IN_PROGRESS;
                $previous         = $action->status_after;
            })
            ->reverse()->values();
    }

    /** هل يستطيع المستخدم الكتابة على هذا الرأي (صلاحية + تاب + نطاق محافظات)؟ */
    public static function canWriteOn(?User $user, string $kind, int $id): bool
    {
        if (! FeedbackAccess::canWriteActions($user) || ! self::isKind($kind)) {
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

        return DB::transaction(function () use ($user, $kind, $id, $body, $status) {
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
    }
}
