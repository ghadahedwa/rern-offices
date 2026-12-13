<?php

namespace App\Support\Notifications;

use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\FeedbackFilterSet;
use App\Support\FeedbackResults\OpinionActions;
use App\Support\FeedbackResults\OpinionsQuery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * تنبيهات «الإجراء المتخذ» (مركز التنبيهات — المرحلة ٢): المنتِج الوحيد لثلاثة أنواع فوق `Notifier`.
 *
 *  - `opinion_new`      رأيٌ وصل (خطّاف الإنشاء في الموديلات الأربعة).
 *  - `opinion_reopened` رأيٌ منتهٍ أُعيد فتحه بإجراء — لا يصل لكاتب الإجراء نفسه.
 *  - `opinion_late`     رأيٌ بلا إجراء منذ `late_after_days` (أمر مجدول يومي، مرة لكل رأي لكل مستلم).
 *
 * **المستلم** = مَن يملك `feedback.notifications` **و**تنطبق عليه `OpinionActions::canWriteOn`
 * (صلاحية الكتابة + التاب + نطاق المحافظات): يُنبَّه مَن يستطيع التصرّف وحده.
 * **الإغلاق**: أي إجراء على رأي يغلق تنبيهاته الثلاثة عند الجميع (`resolveFor`).
 *
 * ⚠️ التنبيه تابعٌ لا شرط: فشله **لا** يُسقط إرسال المواطن ولا كتابة الإجراء (`guarded`).
 */
final class OpinionNotifications
{
    public const NEW      = 'opinion_new';
    public const REOPENED = 'opinion_reopened';
    public const LATE     = 'opinion_late';

    public static function key(string $type, string $kind, int $id): string
    {
        return match ($type) {
            self::NEW      => "new:{$kind}:{$id}",
            self::REOPENED => "reopen:{$kind}:{$id}",
            self::LATE     => "late:{$kind}:{$id}",
        };
    }

    /** يُنفِّذ دون أن يُسقط المنادي — التنبيه لا يُعطّل رأي مواطن ولا إجراء موظف. */
    public static function guarded(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * مرشّحو الاستلام: صاحب الصلاحية (مباشرةً أو بدور) والسوبر أدمن (يتجاوز الصلاحيات
     * بـGate::before فلا تُقرأ منه). النطاق يُفحص لاحقاً لكل رأي.
     *
     * @return Collection<int, User>
     */
    public static function candidates(): Collection
    {
        return User::permission(FeedbackAccess::NOTIFICATIONS)->get()
            // whereHas لا ->role(): الأخيرة ترمي حين لا يوجد دورٌ بهذا الاسم (قاعدةٌ جديدة)
            ->merge(User::whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->get())
            ->unique('id')->values();
    }

    /** مستلمو رأيٍ بعينه (مع استثناء مستخدمٍ اختيارياً — كاتب الإجراء). */
    public static function recipientsFor(string $kind, int $id, ?int $exceptUserId = null): Collection
    {
        return self::candidates()
            ->reject(fn (User $u) => $u->id === $exceptUserId)
            ->filter(fn (User $u) => OpinionActions::canWriteOn($u, $kind, $id))
            ->values();
    }

    /** رأيٌ وُلد: ينبّه مستلميه. تُستدعى من الموديل بعد إنشائه. */
    public static function opinionCreated(Model $model): void
    {
        DB::afterCommit(fn () => self::guarded(function () use ($model) {
            foreach (self::kindsOf($model) as $kind) {
                // الفارغ بلا نصّ «منتهٍ» من ولادته (OpinionsQuery::STATUS_SQL) — لا تنبيه عليه
                if (self::isBlank($model)) {
                    continue;
                }

                self::sendTo(self::recipientsFor($kind, $model->getKey()), self::NEW, $kind, $model->getKey(), self::context($kind, $model->getKey()));
            }
        }));
    }

    /**
     * رأيٌ بلا نصّ: تقييمٌ بلا ملاحظة · مقترحٌ بلا نصّ ولا عناوين — تعريف `is_blank` في OpinionsQuery نفسه.
     * يُقرأ بعد الاعتماد فعناوين المقترح (تُربط بعد إنشائه) موجودة.
     */
    private static function isBlank(Model $model): bool
    {
        return match (class_basename($model)) {
            'FeedbackRating'     => blank(trim((string) $model->notes)),
            'FeedbackSuggestion' => blank(trim((string) $model->other_suggestion)) && ! $model->topics()->exists(),
            default              => false,
        };
    }

    /** إجراءٌ كُتب: يغلق تنبيهات الرأي، وإن أعاد فتح منتهٍ ينبّه الباقين. */
    public static function actionRecorded(User $actor, string $kind, int $id, string $before, string $after, string $body = ''): void
    {
        self::guarded(function () use ($actor, $kind, $id, $before, $after, $body) {
            self::resolveFor($kind, $id);

            if ($before === OpinionActions::DONE && $after === OpinionActions::IN_PROGRESS) {
                self::sendTo(
                    self::recipientsFor($kind, $id, $actor->id), self::REOPENED, $kind, $id,
                    self::context($kind, $id) + ['by' => $actor->name, 'excerpt' => Str::limit($body, 90)],
                );
            }
        });
    }

    /** يغلق كل تنبيهات رأيٍ (جديد · أُعيد فتحه · متأخر) عند الجميع. */
    public static function resolveFor(string $kind, int $id): void
    {
        Notifier::resolve([
            self::key(self::NEW, $kind, $id),
            self::key(self::REOPENED, $kind, $id),
            self::key(self::LATE, $kind, $id),
        ]);
    }

    /**
     * الآراء التي مضى عليها `late_after_days` بلا إجراء، لكلّ مستلمٍ في نطاقه، ويُنبَّه **مرة لكل رأي**
     * (يُفحص وجود تنبيهٍ سابق بأي حالة قراءة). ⚠️ نافذة `late_window_days` تمنع سيلاً من التنبيهات
     * أول تشغيل (الآراء القديمة كلها «جديدة» لأنها بلا سجلّ حالة).
     *
     * @return int عدد التنبيهات المُنشأة
     */
    public static function notifyLate(): int
    {
        $after  = (int) config('feedback.late_after_days', 7);
        $window = (int) config('feedback.late_window_days', 30);
        $from   = now()->subDays($window)->format('Y-m-d H:i:s');
        $to     = now()->subDays($after)->format('Y-m-d H:i:s');
        $made   = 0;

        foreach (self::candidates() as $user) {
            foreach (FeedbackAccess::viewableOpinionTabs($user) as $tab) {
                $rows = OpinionsQuery::build(new FeedbackFilterSet, $user, '', $tab, 'asc', OpinionActions::NEW)
                    ->where('o.created_at', '>=', $from)->where('o.created_at', '<=', $to)
                    ->get(['o.kind', 'o.id']);

                foreach ($rows as $row) {
                    if (! OpinionActions::canWriteOn($user, $row->kind, $row->id)) {
                        continue;
                    }

                    $key = self::key(self::LATE, $row->kind, $row->id);

                    // مرة لكل رأي: وجود تنبيهٍ سابق (مقروءاً أو لا) يكفي
                    if (\App\Models\AppNotification::where('user_id', $user->id)->where('subject_key', $key)->exists()) {
                        continue;
                    }

                    $extra = ['office' => $row->office_name, 'governorate' => $row->governorate_name, 'opinion_at' => $row->created_at];

                    if (self::send($user, self::LATE, $row->kind, $row->id, $extra)) {
                        $made++;
                    }
                }
            }
        }

        return $made;
    }

    /** @param array<string, mixed> $extra */
    private static function sendTo(Collection $users, string $type, string $kind, int $id, array $extra = []): void
    {
        foreach ($users as $user) {
            self::send($user, $type, $kind, $id, $extra);
        }
    }

    /**
     * المقر والمحافظة وقت الحدث — لقطةٌ تُعرض في التنبيه (نصّه يُبنى من اللغة عند العرض لا يُخزَّن)،
     * باستعلامٍ واحد لا اتحاد OpinionsQuery كله.
     *
     * @return array{office: ?string, governorate: ?string}
     */
    private static function context(string $kind, int $id): array
    {
        $table = match (true) {
            $kind === 'rating'     => 'feedback_ratings',
            $kind === 'suggestion' => 'feedback_suggestions',
            str_starts_with($kind, 'digital_') => 'feedback_digital_ratings',
            default                => 'feedback_messages',
        };

        $row = DB::table($table)->leftJoin('offices', 'offices.id', '=', "{$table}.office_id")
            ->leftJoin('governorates', 'governorates.id', '=', 'offices.governorate_id')
            ->where("{$table}.id", $id)
            ->first(['offices.name as office', 'governorates.name as governorate']);

        return ['office' => $row->office ?? null, 'governorate' => $row->governorate ?? null];
    }

    /** رابط التنبيه: تاب الرأي على فلتر نوعه — «أُعيد فتحه» حالته «قيد الإجراء» فلا يظهر تحت «جديد». */
    public static function url(string $type, string $tab): string
    {
        return route('feedback-results.opinions', ['type' => $tab, 'st' => match ($type) {
            self::REOPENED => OpinionsQuery::REOPENED,
            self::LATE     => OpinionsQuery::LATE,
            default        => OpinionActions::NEW,
        }]);
    }

    /** @param array<string, mixed> $extra */
    private static function send(User $user, string $type, string $kind, int $id, array $extra = []): bool
    {
        $tab = OpinionActions::KINDS[$kind];

        $notification = Notifier::send(
            $user,
            $type,
            ['kind' => $kind, 'tab' => $tab, 'id' => $id] + $extra,
            self::url($type, $tab),
            self::key($type, $kind, $id),
        );

        // يرنّ على الموبايل ما أُنشئ الآن فقط (القائم غير المقروء رنّ من قبل)
        if ($notification?->wasRecentlyCreated && self::pushes($type, $kind)) {
            PushSender::push($notification);
        }

        return $notification !== null;
    }

    /**
     * ما يرنّ على الموبايل (قرار المستخدمة 2026-12-13 بعد أرقام السيرفر: التقييمات ~١٤ يومياً وبلغت ٤١):
     * «جديد» في البلاغات الحساسة وحدها + «أُعيد فتحه». الباقي — و«متأخر» كله — في الجرس وحده.
     */
    public const PUSH_NEW_KINDS = ['problem', 'behavior', 'needs'];

    public static function pushes(string $type, string $kind): bool
    {
        return match ($type) {
            self::REOPENED => true,
            self::NEW      => in_array($kind, self::PUSH_NEW_KINDS, true),
            default        => false,
        };
    }

    /**
     * أنواع الرأي (kind) التي يُنتجها هذا الموديل: الرسالة بنوعها · الخدمات الإلكترونية بنصّيها الحرّين
     * (لمن كتب نصاً وحده — كالتاب) · التقييم والمقترح بنفسيهما.
     *
     * @return array<int, string>
     */
    private static function kindsOf(Model $model): array
    {
        $kinds = match (class_basename($model)) {
            'FeedbackRating'        => ['rating'],
            'FeedbackSuggestion'    => ['suggestion'],
            'FeedbackMessage'       => [(string) $model->type],
            'FeedbackDigitalRating' => array_keys(array_filter([
                'digital_problem' => filled($model->q204),
                'digital_reason'  => filled($model->q210),
            ])),
            default => [],
        };

        return array_values(array_filter($kinds, fn ($k) => OpinionActions::isKind($k)));
    }
}
