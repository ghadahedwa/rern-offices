<?php

namespace App\Exports;

use App\Models\OfficeNeed;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * ملخّص الإجماليات طويلاً (القسم · البند · الإجمالي) — من OfficeNeedsQuery::summary() نفسه الذي تعرضه
 * الشاشة وتطبعه صفحة الـPDF الأولى. الاحتياج الإنشائي بعدد المقرات، والصنف بمجموع أعداده.
 */
class OfficeNeedsSummarySheet implements FromArray, WithEvents, WithHeadings, WithStrictNullComparison, WithTitle
{
    use FormatsFeedbackSheet;

    public function __construct(protected array $summary) {}

    public function title(): string
    {
        return __('home.nd_summary');
    }

    public function headings(): array
    {
        return [__('home.nd_section'), __('home.nd_item'), __('home.nd_count')];
    }

    public function array(): array
    {
        $rows = [];
        $section = __('home.nd_sec_construction').' ('.__('home.nd_offices_requested').')';
        foreach (OfficeNeed::CONSTRUCTION as $column => $label) {
            $rows[] = [$section, $label, $this->summary['construction'][$column]];
        }
        foreach (['nd_sec_furniture' => OfficeNeed::FURNITURE, 'nd_sec_devices' => OfficeNeed::DEVICES, 'nd_sec_supplies' => OfficeNeed::SUPPLIES] as $secKey => $group) {
            foreach ($group as $column => $label) {
                $rows[] = [__('home.'.$secKey), $label, $this->summary['counts'][$column]];
            }
        }

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $this->styleSheet($sheet, 'C');
                $sheet->getColumnDimension('A')->setWidth(40);
                $sheet->getColumnDimension('B')->setWidth(28);
                $sheet->getColumnDimension('C')->setWidth(14);
            },
        ];
    }
}
