<?php

namespace App\Support\FeedbackResults;

use App\Models\FeedbackMessage;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\SuggestionTopic;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * حسابات لوحة نتائج رأي المواطن.
 *
 * تعيش خارج المكوّن حتى تقرأها الشاشة وتقرير الـ PDF/Excel من مصدر واحد —
 * تقرير مطبوع بأرقام تخالف الشاشة أسوأ من غياب التقرير.
 *
 * قواعد لا تُكسر (مغطّاة باختبارات):
 *  - المحور السادس nullable: AVG/COUNT في SQL يتجاهلان NULL فيُحسب على المجيبين فقط.
 *  - حد أدنى للعينة قبل ترتيب المقر: مقر بتقييم واحد بخمس نجوم ليس أفضل مقر.
 *  - التقييم العام ومتوسط المحاور رقمان مختلفان، يُعرضان معاً.
 */
final class DashboardReport
{
    public function __construct(
        private readonly FeedbackFilterSet $filters,
        private readonly ?User $user = null,
    ) {}

    public function filters(): FeedbackFilterSet
    {
        return $this->filters;
    }

    /** الحد الأدنى للعينة قبل ترتيب المقر. */
    public function minSample(): int
    {
        return max(1, (int) config('feedback.min_ratings_for_ranking', 5));
    }

    /**
     * ⚠️ «التقييم العام» خرج من فورم تقييم الخدمة (2026-12-09 — صار كارتاً مستقلاً)، فالتقييمات
     * الجديدة بلا `overall_rating`. المتوسطات والترتيب والاتجاه أدناه تأخذ `overall_rating` حيث وُجد
     * (فلا يتغيّر رقمٌ قديم) وإلا **متوسط المحاور الخمسة الإلزامية** — وإلا ظهر كل مقرٍّ جديد بصفر.
     */
    public function ratingsQuery(): Builder
    {
        return RatingsQuery::build($this->filters, $this->user);
    }

    public function suggestionsQuery(): Builder
    {
        return SuggestionsQuery::build($this->filters, $this->user);
    }

    /** كل ما تعرضه الشاشة ويطبعه التقرير — مفاتيح واحدة للاثنين. */
    public function all(): array
    {
        return [
            'kpis'       => $this->kpis(),
            'criteria'   => $this->criteriaAverages(),
            'waits'      => $this->waitDistribution(),
            'ranking'    => $this->officesRanking(),
            'govRanking' => $this->governoratesRanking(),
            'trend'      => $this->monthlyTrend(),
            'priority'   => $this->topicsPriority(),
            'rejected'   => $this->rejectedSummary(),
            'identityShare' => $this->identityShare(),
            'clusters'   => $this->ipClusters(),
            // كرت المنصات الرقمية — الأرقام من DigitalReport نفسه الذي يحسب صفحة الملخص
            'digital'    => $this->digitalHeadline(),
            'messages'   => $this->messagesSummary(),
            'clusterMin' => $this->clusterThreshold(),
            'minSample'  => $this->minSample(),
        ];
    }

    /** بطاقات المؤشرات الأربعة. */
    public function kpis(): array
    {
        $agg = $this->ratingsQuery()
            ->selectRaw('COUNT(*) as total, AVG(COALESCE(overall_rating, (rating_speed + rating_staff + rating_queue + rating_cleanliness + rating_clarity) / 5.0)) as avg_overall, COUNT(DISTINCT office_id) as offices')
            ->first();

        return [
            'ratings'       => (int) ($agg->total ?? 0),
            'suggestions'   => $this->suggestionsQuery()->count(),
            'avg_overall'   => $agg->avg_overall !== null ? round((float) $agg->avg_overall, 2) : null,
            'rated_offices' => (int) ($agg->offices ?? 0),
        ];
    }

    /**
     * متوسط كل محور مع عدد المجيبين.
     * AVG/COUNT في SQL يتجاهلان NULL، فالمحور الاختياري يُحسب على مَن أجاب فقط.
     */
    public function criteriaAverages(): array
    {
        $select = [];
        foreach (array_keys(FeedbackRating::CRITERIA) as $field) {
            $select[] = "AVG({$field}) as avg_{$field}";
            $select[] = "COUNT({$field}) as cnt_{$field}";
        }

        $row = $this->ratingsQuery()->selectRaw(implode(', ', $select))->first();

        $out = [];
        foreach (FeedbackRating::CRITERIA as $field => [$label, $optional]) {
            $avg = $row?->{"avg_{$field}"};
            $out[] = [
                'label'    => $label,
                'optional' => $optional,
                'avg'      => $avg !== null ? round((float) $avg, 2) : null,
                'count'    => (int) ($row?->{"cnt_{$field}"} ?? 0),
            ];
        }

        return $out;
    }

    /** توزيع مدة الانتظار بالترتيب المعرَّف في الموديل. */
    public function waitDistribution(): array
    {
        $counts = $this->ratingsQuery()
            ->selectRaw('wait_time, COUNT(*) as total')
            ->groupBy('wait_time')
            ->pluck('total', 'wait_time');

        $sum = max(1, (int) $counts->sum());

        $out = [];
        foreach (FeedbackRating::WAIT_TIMES as $key => $label) {
            $count = (int) ($counts[$key] ?? 0);
            $out[] = [
                'label'   => $label,
                'count'   => $count,
                'percent' => round($count * 100 / $sum),
            ];
        }

        return $out;
    }

    /**
     * ترتيب المقرات حسب متوسط التقييم العام.
     * المقرات دون الحد الأدنى للعينة تُفصل في مجموعة مستقلة دون ترتيب.
     */
    public function officesRanking(): array
    {
        $rows = $this->ratingsQuery()
            ->whereNotNull('office_id')
            ->selectRaw('office_id, COUNT(*) as total, AVG(COALESCE(overall_rating, (rating_speed + rating_staff + rating_queue + rating_cleanliness + rating_clarity) / 5.0)) as avg_overall')
            ->groupBy('office_id')
            ->get();

        // المحذوف حذفاً ناعماً يُقرأ اسمه، لكنه **خارج الترتيب** (مقرٌّ لا وجود له لا يتصدّر ولا يتأخر)
        // وتقييماته تبقى في المتوسطات العامة — مجموعة مستقلة تحت الترتيب
        $offices = Office::withTrashed()->whereIn('id', $rows->pluck('office_id'))->get(['id', 'name', 'deleted_at'])->keyBy('id');

        $mapped = $rows->map(fn ($r) => [
            'office'  => $offices[$r->office_id]->name ?? __('home.fr_deleted_office'),
            'count'   => (int) $r->total,
            'avg'     => round((float) $r->avg_overall, 2),
            'deleted' => ($offices[$r->office_id] ?? null)?->trashed() ?? true,
        ]);

        $deleted = $mapped->where('deleted', true)->sortByDesc('count')->values();
        $mapped  = $mapped->where('deleted', false)->values();

        $min    = $this->minSample();
        $ranked = $mapped->where('count', '>=', $min)->sortByDesc('avg')->values();

        return [
            'top'          => $ranked->take(5)->values(),
            'bottom'       => $ranked->reverse()->take(5)->values(),
            'insufficient' => $mapped->where('count', '<', $min)->sortByDesc('count')->take(10)->values(),
            'deleted'      => $deleted->take(10)->values(),
            'ranked_count' => $ranked->count(),
        ];
    }

    /**
     * كل المقرات المقيَّمة بمتوسطها وعدد آرائها، معلَّم عليها ما دون حد العينة.
     * الشاشة تعرض أعلى/أدنى خمسة فقط لأن المساحة محدودة؛ الملف المصدَّر لا يحتمل
     * هذا الاختصار — مَن يفتحه يريد الصورة كاملة ليفرزها بنفسه.
     */
    public function officesTable()
    {
        $rows = $this->ratingsQuery()
            ->whereNotNull('office_id')
            ->selectRaw('office_id, COUNT(*) as total, AVG(COALESCE(overall_rating, (rating_speed + rating_staff + rating_queue + rating_cleanliness + rating_clarity) / 5.0)) as avg_overall')
            ->groupBy('office_id')
            ->get();

        $offices = Office::withTrashed()->with('governorate:id,name')
            ->whereIn('id', $rows->pluck('office_id'))->get(['id', 'name', 'governorate_id', 'deleted_at']);
        $min = $this->minSample();

        return $rows->map(fn ($r) => [
            'office'      => ($o = $offices->firstWhere('id', $r->office_id)) ? $o->name.($o->trashed() ? ' ('.__('home.fr_deleted_office').')' : '') : __('home.fr_deleted_office_archived'),
            'governorate' => $offices->firstWhere('id', $r->office_id)?->governorate?->name ?? '—',
            'count'       => (int) $r->total,
            'avg'         => round((float) $r->avg_overall, 2),
            'enough'      => (int) $r->total >= $min,
        ])->sortByDesc('avg')->values();
    }

    /** ترتيب المحافظات حسب متوسط التقييم — نفس حد العينة المطبَّق على المقرات. */
    public function governoratesRanking()
    {
        $rows = $this->ratingsQuery()
            ->whereNotNull('governorate_id')
            ->selectRaw('governorate_id, COUNT(*) as total, AVG(COALESCE(overall_rating, (rating_speed + rating_staff + rating_queue + rating_cleanliness + rating_clarity) / 5.0)) as avg_overall')
            ->groupBy('governorate_id')
            ->get();

        $names = Governorate::whereIn('id', $rows->pluck('governorate_id'))->pluck('name', 'id');
        $min   = $this->minSample();

        return $rows->map(fn ($r) => [
            'governorate' => $names[$r->governorate_id] ?? '—',
            'count'       => (int) $r->total,
            'avg'         => round((float) $r->avg_overall, 2),
            'enough'      => (int) $r->total >= $min,
        ])->sortByDesc('avg')->values();
    }

    /**
     * الاتجاه الشهري: متوسط التقييم العام وعدد الآراء شهراً بشهر.
     * يجيب على «هل الخدمة بتتحسن؟» — وهو ما لا تقوله لقطة الفترة الواحدة.
     * بلا فلتر فترة نقتصر على آخر ١٢ شهراً حتى لا يتمدّد المخطط بلا حدود.
     */
    public function monthlyTrend(): array
    {
        $query = $this->ratingsQuery();

        if ($this->filters->from === '' && $this->filters->to === '') {
            $query->where('created_at', '>=', now()->subMonths(11)->startOfMonth());
        }

        $rows = $query->selectRaw(self::monthExpression().' as ym, COUNT(*) as total, AVG(COALESCE(overall_rating, (rating_speed + rating_staff + rating_queue + rating_cleanliness + rating_clarity) / 5.0)) as avg_overall')
            ->groupBy('ym')->orderBy('ym')->get();

        return $rows->map(fn ($r) => [
            'label' => $r->ym,
            'count' => (int) $r->total,
            'avg'   => round((float) $r->avg_overall, 2),
        ])->all();
    }

    /** تجميع الشهر يختلف بين MySQL (الإنتاج) وsqlite (الاختبارات) — يقرؤه DigitalReport أيضاً. */
    public static function monthExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m')";
    }

    /**
     * أكثر عناوين المقترحات طلباً + توزيع المجالات.
     * نعدّ على جدول الربط مقيَّداً بمقترحات النطاق المفلتَر (subquery لا تحميل كامل).
     */
    public function topicsPriority(): array
    {
        $counts = DB::table('feedback_suggestion_topic')
            ->whereIn('feedback_suggestion_id', $this->suggestionsQuery()->select('feedback_suggestions.id')->toBase())
            ->selectRaw('suggestion_topic_id, COUNT(*) as total')
            ->groupBy('suggestion_topic_id')
            ->pluck('total', 'suggestion_topic_id');

        if ($counts->isEmpty()) {
            return ['topics' => collect(), 'domains' => collect(), 'max' => 0];
        }

        $topics = SuggestionTopic::with('domain')->whereIn('id', $counts->keys())->get();

        $rows = $topics->map(fn ($t) => [
            'name'   => $t->name,
            'domain' => $t->domain?->name ?? '—',
            'count'  => (int) ($counts[$t->id] ?? 0),
        ])->sortByDesc('count')->values();

        $domains = $rows->groupBy('domain')
            ->map(fn ($group, $domain) => ['name' => $domain, 'count' => $group->sum('count')])
            ->sortByDesc('count')->values();

        return [
            'topics'  => $rows->take(10),
            'domains' => $domains,
            'max'     => (int) $rows->max('count'),
        ];
    }

    /** نصوص حرة: ملاحظات التقييمات + الاقتراحات الحرة (الأحدث أولاً). */
    public function freeTexts(int $limit = 6): array
    {
        $notes = $this->ratingsQuery()
            ->whereNotNull('notes')->where('notes', '!=', '')
            ->with('office:id,name,deleted_at')
            ->latest('created_at')->limit($limit)->get();

        $others = $this->suggestionsQuery()
            ->whereNotNull('other_suggestion')->where('other_suggestion', '!=', '')
            ->with('office:id,name,deleted_at')
            ->latest('created_at')->limit($limit)->get();

        return ['notes' => $notes, 'others' => $others];
    }

    /**
     * ملخص المحاولات المرفوضة حسب السبب — نفس فلترة شاشة المرفوضات.
     *
     * ⚠️ الحارس هنا لا في القالب: اللوحة تُطبع وتُصدَّر من نفس الدالة،
     *    فإخفاء البطاقة من الشاشة وحدها كان يُخرج الأرقام في الملف.
     */
    /**
     * نسبة الآراء المجهولة — الهوية اختيارية، والآراء المجهولة داخلة في كل
     * المتوسطات (قرار المستخدمة 2026-09-14). النسبة تُعلِم قارئ الرقم كم منه
     * غير قابل للتدقيق.
     *
     * ⚠️ «مجهول» يُقرأ من scope الموديل وحده (HasFeedbackIdentity) — تعريف ثانٍ هنا
     * يُخرج نسبة تخالف عدد صفوف فلتر «مجهول».
     */
    public function identityShare(): array
    {
        return [
            'ratings'     => $this->shareOf($this->ratingsQuery()),
            'suggestions' => $this->shareOf($this->suggestionsQuery()),
            'digital'     => $this->shareOf(DigitalRatingsQuery::build($this->filters, $this->user)),
            'messages'    => $this->messagesShare(),
        ];
    }

    /**
     * مجهول الرسائل (الأنواع التي يفتحها المستخدم مجتمعةً). أغلب الأنواع هويتها إلزامية فالنسبة منخفضة بطبيعتها؛
     * وما يهمّ فيها السلوك غير اللائق (هويته اختيارية). «مدى الرضا» خارجه: هاتفه إلزامي فلا مجهول فيه.
     */
    private function messagesShare(): array
    {
        $total = $anonymous = 0;

        foreach (FeedbackAccess::viewableMessageTypes($this->user) as $type) {
            $query = MessagesQuery::build($type, MessagesQuery::filtersFor($type, $this->filters), $this->user);
            $total += (clone $query)->count();
            $anonymous += (clone $query)->anonymous()->count();
        }

        return [
            'total'     => $total,
            'anonymous' => $anonymous,
            'percent'   => $total > 0 ? round($anonymous * 100 / $total, 1) : null,
        ];
    }

    private function shareOf(Builder $query): array
    {
        $total     = (clone $query)->count();
        $anonymous = (clone $query)->anonymous()->count();

        return [
            'total'     => $total,
            'anonymous' => $anonymous,
            'percent'   => $total > 0 ? round($anonymous * 100 / $total, 1) : null,
        ];
    }

    /** كرت المنصات الرقمية — من DigitalReport نفسه الذي يحسب صفحة الملخص. */
    public function digitalHeadline(): array
    {
        return (new DigitalReport($this->filters, $this->user))->headline();
    }

    /** ترتيب قسم «رسائل المواطنين» — البلاغات أولاً: هي الأحوج للمتابعة. */
    public const MESSAGES_ORDER = [
        FeedbackMessage::TYPE_BEHAVIOR, FeedbackMessage::TYPE_PROBLEM,
        FeedbackMessage::TYPE_NEEDS, FeedbackMessage::TYPE_IDEA, FeedbackMessage::TYPE_THANKS,
    ];

    /**
     * عدد رسائل كل نوع في فلاتر اللوحة — **الأنواع التي يفتحها المستخدم وحدها** (البلاغات
     * للسوبر أدمن). والعدد من MessagesQuery نفسه الذي تبني به شاشة النوع، وبالفلاتر كما
     * تطبّقها (filtersFor) — فالرقم هنا هو ما يجده حين يفتحها.
     *
     * @return list<array{type: string, count: int, national: bool, query: array}>
     */
    public function messagesSummary(): array
    {
        $viewable = FeedbackAccess::viewableMessageTypes($this->user);
        $ordered = [
            ...array_values(array_intersect(self::MESSAGES_ORDER, $viewable)),
            ...array_values(array_diff($viewable, self::MESSAGES_ORDER)),   // نوعٌ جديد لم يُرتَّب بعد لا يختفي
        ];

        return array_map(function (string $type) {
            $filters = MessagesQuery::filtersFor($type, $this->filters);

            return [
                'type'     => $type,
                'count'    => MessagesQuery::build($type, $filters, $this->user)->count(),
                'national' => ! FeedbackMessage::needsOffice($type),
                'query'    => $filters->toQuery(),
            ];
        }, $ordered);
    }

    public function clusterThreshold(): int
    {
        return max(2, (int) config('feedback.ip_cluster_alert', 10));
    }

    /**
     * مؤشر تدقيق: خطوط إنترنت (IP) جاء منها لمقر واحد عددٌ من الآراء يبلغ حدّ التنبيه.
     *
     * التلاعب المصمَّم لا يوقفه قفل (الهوية غير موثَّقة، والكوكي يُمسح) — لكنه
     * **ينكشف** هنا. وعمود «أجهزة مختلفة» هو الدليل: عشرون رأياً من خط واحد
     * بعشرين بصمة جهاز = مسحٌ متكرر للكوكيز، لا عشرون مواطناً على شبكة محمول
     * (هؤلاء يتوزّعون على أيام وأوقات، ويُقرأ ذلك من أول/آخر إرسال).
     *
     * ⚠️ خلف feedback.rejected كملخص المرفوضات: الـIP بيانات أمنية لا تقريرية،
     * والحارس هنا لا في القالب — اللوحة تُصدَّر من نفس الدالة.
     */
    public function ipClusters(int $limit = 20): Collection
    {
        if (! FeedbackAccess::canViewRejected($this->user)) {
            return collect();
        }

        $threshold = $this->clusterThreshold();

        // كل كروت البوابة بمقر: التقييم والمقترح والخدمات الإلكترونية ومدى الرضا وكل نوع رسائل يفتحه المستخدم.
        // ⚠️ مدى الرضا (ip_address) من 2026-12-09 فصفوفه السابقة بلا IP لا تدخل؛ والبلاغ السرّي بلا IP أصلاً فلا يدخل.
        $sources = [
            'rating'       => $this->ratingsQuery(),
            'suggestion'   => $this->suggestionsQuery(),
            'digital'      => DigitalRatingsQuery::build($this->filters, $this->user),
            'satisfaction' => $this->filters->apply(FeedbackScope::apply(\App\Models\FeedbackSatisfaction::query(), $this->user)),
        ];
        foreach (FeedbackAccess::viewableMessageTypes($this->user) as $type) {
            $sources[$type] = MessagesQuery::build($type, MessagesQuery::filtersFor($type, $this->filters), $this->user);
        }

        $rows = collect($sources)->flatMap(fn (Builder $query, string $type) => $query->toBase()
            ->whereNotNull('ip_address')
            ->whereNotNull('office_id')
            ->selectRaw('ip_address, office_id, COUNT(*) as total, COUNT(DISTINCT device_token) as devices, MIN(created_at) as first_at, MAX(created_at) as last_at')
            ->groupBy('ip_address', 'office_id')
            ->havingRaw('COUNT(*) >= ?', [$threshold])
            ->get()
            ->map(fn ($row) => (array) $row + ['type' => $type]))
            ->sortByDesc('total')
            ->take($limit)
            ->values();

        $offices = Office::withTrashed()->whereIn('id', $rows->pluck('office_id')->unique())->pluck('name', 'id');

        return $rows->map(fn (array $row) => [
            'type'     => $row['type'],
            'ip'       => $row['ip_address'],
            'office'   => $offices[$row['office_id']] ?? __('home.fr_deleted_office'),
            'total'    => (int) $row['total'],
            'devices'  => (int) $row['devices'],
            'first_at' => \Carbon\CarbonImmutable::parse($row['first_at']),
            'last_at'  => \Carbon\CarbonImmutable::parse($row['last_at']),
        ]);
    }

    public function rejectedSummary()
    {
        if (! FeedbackAccess::canViewRejected($this->user)) {
            return collect();
        }

        return RejectedAttemptsQuery::build($this->filters, $this->user)
            ->selectRaw('reason, COUNT(*) as total')
            ->groupBy('reason')
            ->pluck('total', 'reason');
    }
}
