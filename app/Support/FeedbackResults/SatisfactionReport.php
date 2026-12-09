<?php

namespace App\Support\FeedbackResults;

use App\Models\FeedbackRejectedAttempt;
use App\Models\FeedbackSatisfaction;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use App\Services\FeedbackGate;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;

/**
 * حسابات تقرير «مدى رضا المواطن» — المصدر الواحد: الشاشة (والـPDF لاحقاً) تقرآن منه.
 *
 * المعادلات (ورقة المواصفات):
 *   المتوسط        = مجموع الدرجات ÷ عدد التقييمات
 *   نسبة الرضا     = (تقييمات ٦–١٠) ÷ عدد التقييمات × ١٠٠
 *   المؤشر من ١٠٠  = (المتوسط − ١) ÷ ٩ × ١٠٠
 *
 * ⚠️ قواعد النشر: لا يُنشر المتوسط وحده · لا «هامش خطأ» (عينة اختيارية لا عشوائية) ·
 *    أي خلية أقل من MIN_CELL تقييماً تُعلَّم «عيّنة صغيرة» فتُعرض باهتة.
 * ⚠️ لا «نسبة استجابة»: مقامها عدد المعاملات المنتهية والنظام لا يسجّلها.
 *
 * النطاق (2026-12-09): الكارت صار بمحافظة ومقر، فالتقرير بنطاق محافظات المستخدم (FeedbackScope) وبفلتري
 * المحافظة والمقر، وبتفصيل بالمحافظة والمقر. ⚠️ صفوف ما قبل إلزام المقر بلا محافظة فلا يراها غير السوبر أدمن
 * (ولا تدخل جدولي التفصيل — تُجمع «بلا مقر»). والتواريخ بحدود يوم القاهرة كما كانت لا بحدود FeedbackFilterSet (UTC).
 */
final class SatisfactionReport
{
    /** أقل عدد تقييمات لخلية تُعرض بلا تعتيم. */
    public const MIN_CELL = 30;

    /** شهور الاتجاه حين لا فلتر فترة. */
    private const DEFAULT_MONTHS = 12;

    public function __construct(
        private readonly ?string $from = null,
        private readonly ?string $to = null,
        private readonly string $governorateId = '',
        private readonly string $officeId = '',
        private readonly ?User $user = null,
    ) {}

    private function base(): Builder
    {
        // $user = null بلا نطاق (الاختبارات والاستعمال الداخلي)؛ المعرّفان من الرابط فيُفحصان بـctype_digit
        $query = FeedbackSatisfaction::query();

        if ($this->user !== null) {
            $query = FeedbackScope::apply($query, $this->user);
        }

        return $query
            ->when(ctype_digit($this->governorateId), fn ($q) => $q->where('governorate_id', $this->governorateId))
            ->when(ctype_digit($this->officeId), fn ($q) => $q->where('office_id', $this->officeId))
            ->when(LocalTime::dayStart($this->from), fn ($q, $d) => $q->where('created_at', '>=', $d->utc()))
            ->when(LocalTime::dayAfter($this->to), fn ($q, $d) => $q->where('created_at', '<', $d->utc()));
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $counts = $this->base()
            ->selectRaw('score, COUNT(*) as c')->groupBy('score')->pluck('c', 'score')->all();

        $summary = self::summarize(array_map('intval', $counts));

        return $summary + [
            'monthly'        => $this->monthly(),
            'governorates'   => $this->byGovernorate(),
            'offices'        => $this->byOffice(),
            'duplicates'     => $this->rejected('duplicate_window'),
            'rejectedOther'  => $this->rejected(null, except: 'duplicate_window'),
            'minCell'        => self::MIN_CELL,
            'ranged'         => $this->from || $this->to,
        ];
    }

    /**
     * أرقام عدّ درجات: [الدرجة ← العدد] → المؤشرات. دالة نقية يقرؤها الاتجاه الشهري أيضاً.
     *
     * @param  array<int, int>  $counts
     * @return array{n: int, mean: ?float, satisfiedPct: ?float, index: ?float, distribution: array, categories: array, small: bool}
     */
    public static function summarize(array $counts): array
    {
        $n = array_sum($counts);
        $sum = 0;
        foreach ($counts as $score => $c) {
            $sum += $score * $c;
        }

        $distribution = [];
        for ($s = FeedbackSatisfaction::MIN; $s <= FeedbackSatisfaction::MAX; $s++) {
            $c = $counts[$s] ?? 0;
            $distribution[$s] = ['count' => $c, 'pct' => $n ? round($c / $n * 100, 1) : null];
        }

        $categories = [];
        foreach (FeedbackSatisfaction::CATEGORIES as $key => [$from, $to, $label]) {
            $c = 0;
            for ($s = $from; $s <= $to; $s++) {
                $c += $counts[$s] ?? 0;
            }
            $categories[$key] = ['label' => $label, 'from' => $from, 'to' => $to, 'count' => $c, 'pct' => $n ? round($c / $n * 100, 1) : null];
        }

        $satisfied = 0;
        for ($s = FeedbackSatisfaction::SATISFIED_FROM; $s <= FeedbackSatisfaction::MAX; $s++) {
            $satisfied += $counts[$s] ?? 0;
        }

        $mean = $n ? $sum / $n : null;

        return [
            'n'            => $n,
            'mean'         => $mean === null ? null : round($mean, 1),
            'satisfiedPct' => $n ? round($satisfied / $n * 100, 1) : null,
            'satisfiedN'   => $satisfied,
            'index'        => $mean === null ? null : round(($mean - 1) / 9 * 100, 1),
            'distribution' => $distribution,
            'categories'   => $categories,
            'small'        => $n < self::MIN_CELL,
        ];
    }

    /**
     * الاتجاه الشهري. بلا فلتر فترة: آخر ١٢ شهراً. الشهر بتوقيت التخزين (UTC) كباقي الموديول.
     *
     * @return array<int, array>
     */
    private function monthly(): array
    {
        $month = DashboardReport::monthExpression();

        $rows = $this->base()
            ->when(! $this->from && ! $this->to, fn ($q) => $q->where('created_at', '>=', now()->startOfMonth()->subMonths(self::DEFAULT_MONTHS - 1)))
            ->selectRaw("{$month} as m, score, COUNT(*) as c")
            ->groupBy('m', 'score')->orderBy('m')->get();

        $byMonth = [];
        foreach ($rows as $row) {
            $byMonth[$row->m][(int) $row->score] = (int) $row->c;
        }

        $out = [];
        foreach ($byMonth as $m => $counts) {
            $out[] = ['month' => $m] + self::summarize($counts);
        }

        return $out;
    }

    /**
     * تفصيل بمحافظة: صفٌّ لكل محافظة بأرقامها (المؤشرات نفسها). المحافظات دون حدّ العينة بعد المرتَّبة
     * وتُعلَّم — لا تُرتَّب فوق غيرها بعشرة تقييمات.
     *
     * @return array<int, array>
     */
    private function byGovernorate(): array
    {
        $names = Governorate::pluck('name', 'id');

        return $this->grouped('governorate_id', fn ($id) => $names[$id] ?? null);
    }

    /**
     * تفصيل بمقر — كل المقرات التي لها تقييم، مرتَّبة (الكافية العيّنة أولاً بالمؤشر تنازلياً ثم الباقي).
     * الشاشة تعرض أعلى/أدنى عشرة، والباقي عدّاد.
     *
     * @return array{all: array<int, array>, top: array<int, array>, bottom: array<int, array>, insufficient: int, total: int}
     */
    private function byOffice(): array
    {
        $offices = Office::with('governorate:id,name')->whereIn('id', $this->base()->whereNotNull('office_id')->select('office_id')->distinct()->pluck('office_id'))
            ->get(['id', 'name', 'governorate_id'])->keyBy('id');

        $rows = $this->grouped('office_id', fn ($id) => $offices[$id]->name ?? null);
        foreach ($rows as &$row) {
            $row['governorate'] = $offices[$row['id']]->governorate->name ?? '—';
        }
        unset($row);

        $enough = array_values(array_filter($rows, fn ($r) => ! $r['small']));

        return [
            'all'          => $rows,
            // نصفان بلا تداخل: مقرٌّ لا يظهر في «الأعلى» و«الأدنى» معاً حين تقلّ المقرات عن عشرين
            'top'          => array_slice($enough, 0, min(10, (int) ceil(count($enough) / 2))),
            'bottom'       => array_slice(array_reverse($enough), 0, min(10, intdiv(count($enough), 2))),
            'insufficient' => count($rows) - count($enough),
            'total'        => count($rows),
        ];
    }

    /**
     * يجمّع درجات الاستعلام الأساسي بعمودٍ ويحسب مؤشرات كل مجموعة. الصفوف بلا قيمة في العمود
     * (ما قبل إلزام المقر) لا تدخل — «بلا مقر» رقم واحد خارج الجدول.
     *
     * @param  callable(int): ?string  $label
     * @return array<int, array>
     */
    private function grouped(string $column, callable $label): array
    {
        $counts = [];
        foreach ($this->base()->whereNotNull($column)->selectRaw("{$column} as g, score, COUNT(*) as c")->groupBy('g', 'score')->get() as $row) {
            $counts[(int) $row->g][(int) $row->score] = (int) $row->c;
        }

        $out = [];
        foreach ($counts as $id => $perScore) {
            $out[] = ['id' => $id, 'name' => $label($id) ?? '—'] + self::summarize($perScore);
        }

        // الكافية العيّنة أولاً بالمؤشر تنازلياً، ثم الباقي بعددها — العيّنة الصغيرة لا تتصدّر
        usort($out, function (array $a, array $b) {
            if ($a['small'] !== $b['small']) {
                return $a['small'] <=> $b['small'];
            }

            return $a['small'] ? $b['n'] <=> $a['n'] : $b['index'] <=> $a['index'];
        });

        return $out;
    }

    /** محاولات «مدى رضائك» المرفوضة في الفترة — صندوق جودة البيانات. */
    private function rejected(?string $reason, ?string $except = null): int
    {
        return FeedbackRejectedAttempt::query()
            ->where('type', FeedbackGate::TYPE_SATISFACTION)
            ->when($this->user !== null, fn ($q) => FeedbackScope::apply($q, $this->user))
            ->when(ctype_digit($this->officeId), fn ($q) => $q->where('office_id', $this->officeId))
            ->when(ctype_digit($this->governorateId), fn ($q) => $q->whereHas('office', fn ($o) => $o->where('governorate_id', $this->governorateId)))
            ->when($reason, fn ($q, $r) => $q->where('reason', $r))
            ->when($except, fn ($q, $r) => $q->where('reason', '!=', $r))
            ->when(LocalTime::dayStart($this->from), fn ($q, $d) => $q->where('created_at', '>=', $d->utc()))
            ->when(LocalTime::dayAfter($this->to), fn ($q, $d) => $q->where('created_at', '<', $d->utc()))
            ->count();
    }
}
