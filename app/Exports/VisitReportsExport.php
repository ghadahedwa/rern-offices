<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * تقرير زيارة (المفتش أو المستشار) لمقراتٍ مختارة — ورقةٌ لكل محافظة بترتيب المقرات المُمرَّر.
 * المقرات تصل مقصورةً على النطاق ومرتَّبة من `VisitReportsIndex::exportOffices()`.
 */
class VisitReportsExport implements WithMultipleSheets
{
    public function __construct(
        protected Collection $offices,
        protected string $type,
    ) {}

    public function sheets(): array
    {
        return $this->offices
            ->groupBy('governorate_id')
            ->map(fn (Collection $offices) => new VisitReportsSheet($offices, $this->type))
            ->values()
            ->all();
    }
}
