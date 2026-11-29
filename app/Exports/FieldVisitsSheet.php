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
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * صفٌّ لكل زيارة — أعمدته من FieldVisit (البنود · قوة المكتب · النصوص).
 * WithStrictNullComparison: العدد صفر يُكتب صفراً لا خانةً فارغة.
 */
class FieldVisitsSheet extends DefaultValueBinder implements WithCustomValueBinder, FromQuery, ShouldAutoSize, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithTitle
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
            [__('home.fv_visited_on'), __('home.fv_governorate'), __('home.fv_office'), __('home.fv_office_type'),
             __('home.fv_name'), __('home.fv_national_id'), __('home.fv_phone')],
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
                $visit->visitor_national_id,
                $visit->visitor_phone,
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

    /** الرقم القومي والهاتف نصّان — رقماً يسقط صفر الهاتف الأول ويصير القومي 2.85E+13 */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['F', 'G'], true) && $cell->getRow() > 1 && $value !== null) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
