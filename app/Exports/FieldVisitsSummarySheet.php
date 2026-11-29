<?php

namespace App\Exports;

use App\Models\FieldVisit;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * ملخّص الإجابات طويلاً (بند · إجابة · عدد) — الشكل الصالح لجدول محوري.
 * من FieldVisitsQuery::summary() نفسه الذي تطبعه صفحة الـPDF الأولى.
 */
class FieldVisitsSummarySheet implements FromArray, WithEvents, WithHeadings, WithStrictNullComparison, WithTitle
{
    use FormatsFeedbackSheet;

    public function __construct(protected array $summary) {}

    public function title(): string
    {
        return __('home.fv_summary');
    }

    public function headings(): array
    {
        return [__('home.fv_item'), __('home.fv_answer'), __('home.fv_visits_count')];
    }

    public function array(): array
    {
        $rows = [];
        foreach (FieldVisit::CHOICES as $column => [, $label, $options]) {
            foreach ($options as $value => $optionLabel) {
                $rows[] = [$label, $optionLabel, $this->summary['choices'][$column][$value] ?? 0];
            }
        }

        $tx = $this->summary['transactions'];
        $rows[] = [FieldVisit::DAILY_TRANSACTIONS[1], __('home.fv_tx_sum'), $tx['sum']];
        $rows[] = [FieldVisit::DAILY_TRANSACTIONS[1], __('home.fv_tx_avg'), $tx['avg']];

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $this->styleSheet($sheet, 'C');
                $sheet->getColumnDimension('A')->setWidth(55);
                $sheet->getColumnDimension('B')->setWidth(28);
                $sheet->getColumnDimension('C')->setWidth(14);
            },
        ];
    }
}
