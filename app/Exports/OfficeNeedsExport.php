<?php

namespace App\Exports;

use App\Models\User;
use App\Support\OfficeNeedsQuery;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * احتياجات المقرات بورقتين: صفٌّ لكل مقر بكل بنوده · وملخّص الإجماليات.
 * الاستعلام والفلاتر من OfficeNeedsQuery — ما تعرضه الشاشة نفسه.
 */
class OfficeNeedsExport implements WithMultipleSheets
{
    public function __construct(
        protected OfficeNeedsQuery $filters,
        protected ?User $user,
    ) {}

    public function sheets(): array
    {
        return [
            new OfficeNeedsSheet($this->filters->ordered($this->user)),
            new OfficeNeedsSummarySheet($this->filters->summary($this->user)),
        ];
    }
}
