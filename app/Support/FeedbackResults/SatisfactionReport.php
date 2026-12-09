<?php

namespace App\Support\FeedbackResults;

use App\Models\FeedbackRejectedAttempt;
use App\Models\FeedbackSatisfaction;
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
 */
final class SatisfactionReport
{
    /** أقل عدد تقييمات لخلية تُعرض بلا تعتيم. */
    public const MIN_CELL = 30;

    /** شهور الاتجاه حين لا فلتر فترة. */
    private const DEFAULT_MONTHS = 12;

    public function __construct(private readonly ?string $from = null, private readonly ?string $to = null) {}

    private function base(): Builder
    {
        return FeedbackSatisfaction::query()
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

    /** محاولات «رضاك عن الخدمة» المرفوضة في الفترة — صندوق جودة البيانات. */
    private function rejected(?string $reason, ?string $except = null): int
    {
        return FeedbackRejectedAttempt::query()
            ->where('type', FeedbackGate::TYPE_SATISFACTION)
            ->when($reason, fn ($q, $r) => $q->where('reason', $r))
            ->when($except, fn ($q, $r) => $q->where('reason', '!=', $r))
            ->when(LocalTime::dayStart($this->from), fn ($q, $d) => $q->where('created_at', '>=', $d->utc()))
            ->when(LocalTime::dayAfter($this->to), fn ($q, $d) => $q->where('created_at', '<', $d->utc()))
            ->count();
    }
}
