<?php

namespace App\Support\FeedbackResults;

use App\Models\FeedbackMessage;
use App\Models\FeedbackSuggestion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «آراء المواطنين» — كل نصٍّ حر في تاب بمصدره (طلب العميل 2026-12-09):
 * التقييمات · المقترحات · الخدمات الإلكترونية (المشاكل المكتوبة + أسباب عدم الاستخدام) ·
 * الإشادة · أصحاب الهمم · أفكار التطوير · المشكلات · السلوك غير اللائق.
 *
 * ⚠️ كل تاب يُبنى من كلاس استعلام شاشته الأصلية (RatingsQuery / SuggestionsQuery /
 *    DigitalRatingsQuery / MessagesQuery) لا من جديد: النطاق والفلاتر والبحث والسلة هناك،
 *    فلا تخرج الصفحة بصفوف تخالف الشاشات الأصلية.
 *
 * الأعمدة موحَّدة بين المصادر (kind · id · created_at · governorate_id · office_id · name ·
 * national_id · phone · overall_rating · opinion · employee_name)، وتُلفّ في استعلامٍ خارجي
 * يضمّ أسماء المقر والمحافظة — الضمّ داخل كل مصدر كان سيجعل أعمدة الفلاتر ملتبسة.
 */
final class OpinionsQuery
{
    /** التابات بترتيبها — المصدر الواحد في FeedbackAccess. */
    public const TABS = FeedbackAccess::OPINION_TABS;

    /**
     * التاب المعروض: من الرابط بقائمة بيضاء **ومما يفتحه المستخدم** — القيمة المجهولة أو التي
     * لا يملك صلاحيتها تسقط إلى أول تابٍ له (لا تُفرغ الشاشة ولا تفتح بلاغاً حسّاساً برابط).
     * يرجع '' لمن لا يفتح تابات أصلاً.
     */
    public static function type(string $type, ?User $user): string
    {
        $allowed = FeedbackAccess::viewableOpinionTabs($user);

        return in_array($type, $allowed, true) ? $type : ($allowed[0] ?? '');
    }

    /** «أُعيد فتحه»: قيد الإجراء الآن وكان منتهياً بإجراءٍ باقٍ (غير محذوف) — فلترٌ لا حالة مخزَّنة. */
    public const REOPENED = 'reopened';

    /** «متأخر»: جديد (بلا إجراء) منذ `feedback.late_after_days` يوماً — المدة نفسها التي تُنتج تنبيه «متأخر». */
    public const LATE = 'late';

    /** قيم فلتر الحالة: الحالات الثلاث ثم الفلتران المشتقّان (الترتيب ترتيب الأزرار). */
    public const STATUS_FILTERS = [...OpinionActions::STATUSES, self::REOPENED, self::LATE];

    /** فلتر الحالة من الرابط: قائمة بيضاء، والمجهول يُهمَل (لا يُخرج شاشة فارغة). */
    public static function status(string $status): string
    {
        return in_array($status, self::STATUS_FILTERS, true) ? $status : '';
    }

    /**
     * عدد الآراء «الجديدة» (بلا إجراء) في كل تابٍ يفتحه المستخدم — بنطاق محافظاته وبلا فلاتر الشاشة،
     * فهو «ما ينتظر إجراءً» لا نتيجة بحث. استعلامٌ لكل تاب من OpinionsQuery نفسه فلا يخالف الجدول.
     *
     * @return array<string, int> التاب ← العدد (كل تابٍ مسموح مذكور ولو صفراً)
     */
    public static function newCounts(?User $user): array
    {
        $counts = [];

        foreach (FeedbackAccess::viewableOpinionTabs($user) as $tab) {
            $counts[$tab] = self::build(new FeedbackFilterSet, $user, '', $tab, 'desc', OpinionActions::NEW)->count();
        }

        return $counts;
    }
    /** اسم التاب كما يظهر للمستخدم. */
    public static function tabLabel(string $tab): string
    {
        return match ($tab) {
            'rating'     => __('home.fr_ratings'),
            'suggestion' => __('home.fr_suggestions'),
            'digital'    => __('home.fr_type_digital'),
            default      => __('home.fr_msg_'.$tab),
        };
    }

    /** أعمدة كل مصدر بالترتيب نفسه — الاتحاد يطابق الأعمدة بالموضع. */
    private static function columns(string $kind, string $overall, string $opinion, string $employee, ?string $blank = null): array
    {
        $blank ??= self::blankText($opinion);

        return [
            DB::raw("'{$kind}' as kind"), 'id', 'created_at', 'governorate_id', 'office_id',
            'name', 'national_id', 'phone', DB::raw("{$overall} as overall_rating"),
            DB::raw("{$opinion} as opinion"), DB::raw("{$employee} as employee_name"),
            DB::raw("CASE WHEN {$blank} THEN 1 ELSE 0 END as is_blank"),
        ];
    }

    /** شرط «لا نصّ مكتوب» على عمود. */
    private static function blankText(string $column): string
    {
        return "({$column} IS NULL OR TRIM({$column}) = '')";
    }

    /**
     * الحالة الفعلية للرأي (طلب المستخدمة 2026-12-13): المكتوب عليه إجراء بحالته · **الفارغ بلا نصّ «منتهٍ»**
     * (تقييمٌ بلا ملاحظة · مقترحٌ بلا نصّ ولا عناوين — لا شيء يُتصرَّف فيه) · والباقي «جديد».
     * ⚠️ الفارغ لا صفّ له في opinion_statuses: «منتهٍ» مشتقّ لا مخزَّن، فلا يدخل متوسط سرعة الإنجاز
     * ولا قائمة «تقرير الإجراءات» (ما كُتب عليه إجراء فعلاً). وإجراءٌ يُكتب عليه يغلب الاشتقاق.
     */
    public const STATUS_SQL = "CASE WHEN os.status IS NOT NULL THEN os.status WHEN o.is_blank = 1 THEN 'done' ELSE 'new' END";

    public static function build(
        FeedbackFilterSet $filters,
        ?User $user = null,
        string $search = '',
        string $type = '',
        string $dir = 'desc',
        string $status = '',
    ): Builder {
        $tab   = self::type($type, $user);
        $parts = [];

        switch ($tab) {
            case 'rating':
                $parts[] = RatingsQuery::build($filters, $user, $search, inText: true)->toBase()
                    ->select(self::columns('rating', 'overall_rating', 'notes', 'NULL'));
                break;

            case 'suggestion':
                $parts[] = SuggestionsQuery::build($filters, $user, $search, inText: true)->toBase()
                    ->select(self::columns('suggestion', 'NULL', 'other_suggestion', 'NULL',
                        // المقترح بعناوينه المختارة ليس فارغاً — الفارغ بلا نصّ وبلا عنوان
                        self::blankText('other_suggestion').' AND NOT EXISTS (SELECT 1 FROM feedback_suggestion_topic fst WHERE fst.feedback_suggestion_id = feedback_suggestions.id)'));
                break;

            case 'digital':
                // نصّان حرّان اختياريان: يُعرض مَن كتب نصاً وحده (أغلب الآراء بلا نص فتغرق الصفحة)
                foreach (['digital_problem' => 'q204', 'digital_reason' => 'q210'] as $kind => $column) {
                    $parts[] = DigitalRatingsQuery::build($filters, $user, $search, inText: true)->toBase()
                        ->whereNotNull($column)->where($column, '!=', '')
                        ->select(self::columns($kind, 'NULL', $column, 'NULL'));
                }
                break;

            case '':
                // لا يفتح تابات — استعلام فارغ (يُرجع صفراً)
                $parts[] = RatingsQuery::build($filters, $user, $search)->toBase()->whereRaw('1 = 0')
                    ->select(self::columns('rating', 'overall_rating', 'notes', 'NULL'));
                break;

            default:   // رسائل: thanks · needs · idea · problem · behavior
                // أفكار التطوير بلا محافظة فلا نطاق محافظات عليها — يراها كلها مَن يفتح تابها (FeedbackAccess)
                $parts[] = MessagesQuery::build($tab, MessagesQuery::filtersFor($tab, $filters), $user, $search, scoped: (bool) FeedbackMessage::config($tab)['office'], inText: true)
                    ->toBase()
                    ->select(self::columns($tab, 'NULL', 'body', 'employee_name'));
        }

        $union = array_shift($parts);
        foreach ($parts as $part) {
            $union->unionAll($part);
        }

        // الحالة: الرأي بلا صفٍّ في opinion_statuses «جديد» (لا تعبئة للقديم) — الربط بالنوع والمعرّف معاً
        $query = DB::query()->fromSub($union, 'o')
            ->leftJoin('offices', 'offices.id', '=', 'o.office_id')
            ->leftJoin('governorates', 'governorates.id', '=', 'o.governorate_id')
            ->leftJoin('opinion_statuses as os', function ($join) {
                $join->on('os.kind', '=', 'o.kind')->on('os.source_id', '=', 'o.id');
            })
            ->select('o.*', DB::raw('offices.name as office_name'), DB::raw('offices.deleted_at as office_deleted_at'), DB::raw('governorates.name as governorate_name'),
                DB::raw(self::STATUS_SQL.' as action_status'));

        $status = self::status($status);

        if ($status === OpinionActions::NEW) {
            $query->whereNull('os.status')->where('o.is_blank', 0);
        } elseif ($status === self::REOPENED) {
            $query->where('os.status', OpinionActions::IN_PROGRESS)
                ->whereExists(fn ($sub) => $sub->selectRaw('1')->from('opinion_actions as oa')
                    ->whereColumn('oa.kind', 'o.kind')->whereColumn('oa.source_id', 'o.id')
                    ->where('oa.status_after', OpinionActions::DONE)->whereNull('oa.deleted_at'));
        } elseif ($status === self::LATE) {
            $query->whereNull('os.status')->where('o.is_blank', 0)
                ->where('o.created_at', '<=', now()->subDays((int) config('feedback.late_after_days', 7))->format('Y-m-d H:i:s'));
        } elseif ($status !== '') {
            $query->whereRaw(self::STATUS_SQL.' = ?', [$status]);
        }

        return $query
            // النوع والمعرّف مُرجِّحان حتى يثبت ترتيب الصفوف المتساوية في الوقت بين الصفحات
            ->orderBy('o.created_at', $dir === 'asc' ? 'asc' : 'desc')
            ->orderBy('o.kind')
            ->orderBy('o.id');
    }

    /**
     * عناوين الكتالوج المختارة لمقترحات الصفوف — استعلام واحد للصفحة كلها،
     * والعنوان مكمّل للمكتوب: مقترحٌ بلا نص ليس مقترحاً فارغاً.
     *
     * @return array<int, string> معرّف المقترح ← العناوين مفصولة بفاصلة
     */
    public static function topicsFor(Collection $rows): array
    {
        $ids = $rows->where('kind', 'suggestion')->pluck('id')->all();

        if ($ids === []) {
            return [];
        }

        return FeedbackSuggestion::withTrashed()->with('topics:id,name')->whereKey($ids)->get()
            ->mapWithKeys(fn ($s) => [$s->id => $s->topics->pluck('name')->implode('، ')])
            ->all();
    }

    /** نوع الصفّ كما يُكتب في العمود (الإشادة · مشكلة مكتوبة · …). */
    /**
     * حالة المقر في الصف: `name` له مقر (حيّ أو محذوف ناعماً) · `none` نوعٌ بلا مقر أصلاً (فكرة تطوير)
     * · `archived` مقرٌّ حُذف قبل الأرشفة (فُقد معرّفه).
     * ⚠️ المقر الفارغ ليس «محذوفاً» دائماً: فكرة التطوير بلا مقر بتصميمها.
     */
    public static function officeState(object $row): string
    {
        if ($row->office_name !== null) {
            return 'name';
        }

        $noOffice = isset(FeedbackMessage::TYPES[$row->kind]) && ! FeedbackMessage::config($row->kind)['office'];

        return $noOffice ? 'none' : 'archived';
    }

    /** نصّ المقر للملفات (Excel · PDF) */
    public static function officeLabel(object $row): string
    {
        return match (self::officeState($row)) {
            'name'  => $row->office_name.($row->office_deleted_at ? ' ('.__('home.fr_deleted_office').')' : ''),
            'none'  => __('home.fr_no_office_chosen'),
            default => __('home.fr_deleted_office_archived'),
        };
    }

    public static function kindLabel(string $kind): string
    {
        return __('home.fr_type_'.$kind);
    }

    /** الرأي المكتوب ومعه اسم الموظف حين يكون (الإشادة) — للتصدير والطباعة. */
    public static function opinionWithEmployee(object $row): ?string
    {
        $employee = filled($row->employee_name ?? null) ? __('home.fr_msg_employee').': '.$row->employee_name : null;

        return collect([$employee, $row->opinion])->filter(fn ($v) => filled($v))->implode("\n") ?: null;
    }

    /**
     * الصفّ الخام يحمل created_at نصاً (لا كاست بلا موديل) — يُحوَّل لحظةً بتوقيت
     * التخزين (UTC) حتى يعرضها LocalTime بتوقيت القاهرة كباقي الشاشات.
     */
    public static function hydrate(object $row): object
    {
        $row->created_at = $row->created_at !== null
            ? CarbonImmutable::parse($row->created_at, config('app.timezone'))
            : null;

        return $row;
    }

    /** «مجهول» = بلا رقم قومي وبلا هاتف — تعريف HasFeedbackIdentity نفسه على صفّ خام. */
    public static function isAnonymous(object $row): bool
    {
        return $row->national_id === null && $row->phone === null;
    }
}
