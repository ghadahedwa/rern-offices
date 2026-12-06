<?php

namespace App\Exports;

use App\Models\Office;
use App\Support\OfficeVisitReports;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * ورقة محافظة: صفٌّ لكل مقر ببنود التقرير (`OfficeVisitReports::FIELDS`).
 * المقر الذي لم يُزر يبقى بخاناتٍ فارغة — هو ما يبحث عنه قارئ التقرير.
 */
class VisitReportsSheet implements FromCollection, WithColumnWidths, WithEvents, WithHeadings, WithMapping, WithTitle
{
    use FormatsFeedbackSheet;

    private int $row = 0;

    public function __construct(
        protected Collection $offices,
        protected string $type,
    ) {}

    public function collection()
    {
        return $this->offices;
    }

    public function title(): string
    {
        // اسم الورقة في Excel ٣١ حرفاً على الأكثر
        return mb_substr($this->offices->first()?->governorate?->name ?? '—', 0, 31);
    }

    public function headings(): array
    {
        return [
            '#',
            __('home.governorate_name'),
            __('home.office_name'),
            __('home.office_type'),
            __('home.visited_at'),
            __('home.structural_condition'),
            __('home.cleanliness_rating'),
            __('home.archive_rating'),
            __('home.work_schedule_commitment'),
            __('home.citizen_treatment_commitment'),
            __('home.office_needs'),
            __('home.negatives_and_solutions'),
            __('home.development_proposals'),
        ];
    }

    /** @param  Office  $office */
    public function map($office): array
    {
        $value = fn (string $field) => $office->{OfficeVisitReports::column($this->type, $field)};
        $condition = $this->type === OfficeVisitReports::COUNSELOR ? 'counselorStructuralCondition' : 'structuralCondition';

        return [
            ++$this->row,
            $office->governorate?->name,
            $office->name,
            $office->officeType?->name,
            // يومٌ كتبه المستخدم — بلا تحويل توقيت
            $value('visited_at')?->format('Y-m-d'),
            $office->{$condition}?->name,
            Office::CLEANLINESS_RATINGS[$value('cleanliness_rating')] ?? null,
            Office::ARCHIVE_RATINGS[$value('archive_rating')] ?? null,
            Office::COMMITMENT_RATINGS[$value('work_schedule_commitment')] ?? null,
            Office::COMMITMENT_RATINGS[$value('citizen_treatment_commitment')] ?? null,
            $value('office_needs'),
            $value('negatives_and_solutions'),
            $value('development_proposals'),
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 5, 'B' => 14, 'C' => 38, 'D' => 18, 'E' => 14, 'F' => 16, 'G' => 14,
            'H' => 16, 'I' => 16, 'J' => 18, 'K' => 45, 'L' => 45, 'M' => 45];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $this->styleSheet($sheet, 'M', false);

                $last = $sheet->getHighestRow();
                $sheet->getStyle("A2:M{$last}")->getAlignment()->setVertical('top')->setWrapText(true);
                $sheet->freezePane('D2');
                $sheet->setAutoFilter("A1:M{$last}");
            },
        ];
    }
}
