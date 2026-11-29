<?php

namespace App\Exports;

use App\Models\FieldVisit;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * صفٌّ لكل زيارة — أعمدته من FieldVisit (البنود · قوة المكتب · النصوص).
 * WithStrictNullComparison: العدد صفر يُكتب صفراً لا خانةً فارغة.
 */
class FieldVisitsSheet implements FromQuery, ShouldAutoSize, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithTitle
{
    use FormatsFeedbackSheet;

    public function __construct(protected Builder $query) {}

    public function title(): string
    {
        return __('home.fv_visits');
    }

    public function query()
    {
        return $this->query;
    }

    public function headings(): array
    {
        return array_merge(
            [__('home.fv_visited_on'), __('home.fv_governorate'), __('home.fv_office'), __('home.fv_office_type'), __('home.fv_name')],
            array_map(fn ($item) => $item[1], array_values(FieldVisit::CHOICES)),
            [FieldVisit::DAILY_TRANSACTIONS[1]],
            array_values(FieldVisit::STAFF),
            [__('home.fv_staff_total')],
            array_values(FieldVisit::TEXTS),
            [__('home.fv_received_at')],
        );
    }

    /** @param  FieldVisit  $visit */
    public function map($visit): array
    {
        return array_merge(
            [
                $visit->visited_on->format('Y-m-d'),
                $visit->governorate?->name ?? '—',
                $visit->office?->name ?? __('home.fv_office_deleted'),
                $visit->office?->officeType?->name ?? '—',
                $visit->visitor_name,
            ],
            array_map(fn ($column) => $visit->choiceLabel($column), array_keys(FieldVisit::CHOICES)),
            [$visit->daily_transactions],
            array_map(fn ($column) => $visit->{$column}, array_keys(FieldVisit::STAFF)),
            [$visit->staffTotal()],
            array_map(fn ($column) => $visit->{$column}, array_keys(FieldVisit::TEXTS)),
            [LocalTime::stamp($visit->created_at)],
        );
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $this->styleSheet($sheet, Coordinate::stringFromColumnIndex(count($this->headings())));
            },
        ];
    }
}
