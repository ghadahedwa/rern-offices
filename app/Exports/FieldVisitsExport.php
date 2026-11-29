<?php

namespace App\Exports;

use App\Models\User;
use App\Support\FieldVisitsQuery;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * الزيارات الميدانية بورقتين: صفٌّ لكل زيارة بكل بنودها · وملخّص توزيع الإجابات.
 * الاستعلام والفلاتر من FieldVisitsQuery — ما تعرضه الشاشة نفسه.
 */
class FieldVisitsExport implements WithMultipleSheets
{
    public function __construct(
        protected FieldVisitsQuery $filters,
        protected ?User $user,
    ) {}

    public function sheets(): array
    {
        return [
            new FieldVisitsSheet($this->filters->ordered($this->user)),
            new FieldVisitsSummarySheet($this->filters->summary($this->user)),
        ];
    }
}
