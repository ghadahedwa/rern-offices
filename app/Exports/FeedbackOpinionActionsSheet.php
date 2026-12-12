<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/** ورقة جدولٍ بسيطة بتنسيق ملفات رأي المواطن؛ `$wide` = [موضع العمود (من ١) ← عرضه الثابت مع اللفّ]. */
class FeedbackOpinionActionsSheet implements FromArray, ShouldAutoSize, WithEvents, WithHeadings, WithStrictNullComparison, WithTitle
{
    use FormatsFeedbackSheet;

    public function __construct(
        protected string $title,
        protected array $headings,
        protected array $rows,
        protected array $wide = [],
    ) {}

    public function title(): string
    {
        return mb_substr($this->title, 0, 31);
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet   = $event->sheet->getDelegate();
                $lastCol = Coordinate::stringFromColumnIndex(count($this->headings));

                $this->styleSheet($sheet, $lastCol);

                foreach ($this->wide as $position => $width) {
                    $col = Coordinate::stringFromColumnIndex($position);
                    $sheet->getColumnDimension($col)->setAutoSize(false)->setWidth($width);
                    $sheet->getStyle($col.'2:'.$col.$sheet->getHighestRow())->getAlignment()->setWrapText(true);
                }
            },
        ];
    }
}
