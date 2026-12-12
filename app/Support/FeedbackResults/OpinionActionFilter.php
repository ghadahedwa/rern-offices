<?php

namespace App\Support\FeedbackResults;

use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * فلتر الإجراءات في تقرير «الإجراء المتخذ»: مَن كتب الإجراء وتاريخه (لا تاريخ الرأي).
 * يُطبَّق مرتين بالقاعدة نفسها: على الآراء (يبقى رأيٌ له إجراءٌ مطابق) وعلى الإجراءات المعروضة تحته
 * (يظهر المطابق وحده) — فـ«إجراءات نجاح الشهر ده» لا تعرض إجراء زميلٍ له على الرأي نفسه.
 * التاريخ يوم القاهرة: حدّاه بالتوقيت المحلي ومقارنتهما بالمخزَّن UTC عبر LocalTime، ونطاقه مفتوح على الأعلى.
 */
final class OpinionActionFilter
{
    public function __construct(
        public readonly ?int $by = null,
        public readonly string $from = '',
        public readonly string $to = '',
    ) {}

    /** من قيمٍ تصل من الرابط: المعرّف أرقامٌ وحدها، والتاريخ التالف يُهمَل. */
    public static function fromInput(mixed $by, mixed $from, mixed $to): self
    {
        $by = is_scalar($by) ? (string) $by : '';

        return new self(
            ctype_digit($by) && $by !== '' ? (int) $by : null,
            self::validDate($from),
            self::validDate($to),
        );
    }

    private static function validDate(mixed $value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value !== '' && FeedbackFilterSet::parse($value) !== null ? $value : '';
    }

    public function isActive(): bool
    {
        return $this->by !== null || $this->from !== '' || $this->to !== '';
    }

    /** شروط الإجراء على استعلامٍ فيه `{$alias}.user_id` و`{$alias}.created_at`. */
    public function apply(Builder|EloquentBuilder $query, string $alias = 'oa'): Builder|EloquentBuilder
    {
        $from = LocalTime::dayStart($this->from);
        $to   = LocalTime::dayAfter($this->to);

        return $query
            ->when($this->by !== null, fn ($q) => $q->where("{$alias}.user_id", $this->by))
            ->when($from, fn ($q) => $q->where("{$alias}.created_at", '>=', $from))
            ->when($to, fn ($q) => $q->where("{$alias}.created_at", '<', $to));
    }

    /** للرابط (PDF). */
    public function toQuery(): array
    {
        return array_filter([
            'by'    => $this->by,
            'afrom' => $this->from,
            'ato'   => $this->to,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
