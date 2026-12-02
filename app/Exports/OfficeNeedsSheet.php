<?php

namespace App\Exports;

use App\Models\OfficeNeed;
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
 * صفٌّ لكل مقر — أعمدته من OfficeNeed. الاحتياج الإنشائي «نعم» أو خانةٌ فارغة، والعدد رقمٌ خالص
 * (الفارغ فارغ — «لم يُطلب» — فيجمعه Excel صحيحاً).
 */
class OfficeNeedsSheet implements FromQuery, ShouldAutoSize, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithTitle
{
    use FormatsFeedbackSheet;

    public function __construct(protected Builder $query) {}

    public function title(): string
    {
        return __('home.nd_title');
    }

    public function query()
    {
        return $this->query;
    }

    public function headings(): array
    {
        return array_merge(
            [__('home.nd_reported_on'), __('home.nd_governorate'), __('home.nd_office'), __('home.fv_office_type'), __('home.nd_name'), __('home.nd_address')],
            array_values(OfficeNeed::CONSTRUCTION),
            array_values(OfficeNeed::FURNITURE),
            [__('home.nd_furniture_total')],
            array_values(OfficeNeed::DEVICES),
            [__('home.nd_devices_total'), __('home.nd_notes'), __('home.fv_last_update')],
        );
    }

    /** @param  OfficeNeed  $need */
    public function map($need): array
    {
        return array_merge(
            [
                $need->reported_on->format('Y-m-d'),
                $need->governorate?->name ?? '—',
                $need->office?->name ?? __('home.fv_office_deleted'),
                $need->office?->officeType?->name ?? '—',
                $need->requester_name,
                $need->address,
            ],
            array_map(fn ($column) => $need->{$column} ? __('home.nd_yes') : null, array_keys(OfficeNeed::CONSTRUCTION)),
            array_map(fn ($column) => $need->{$column}, array_keys(OfficeNeed::FURNITURE)),
            [$need->groupTotal(OfficeNeed::FURNITURE)],
            array_map(fn ($column) => $need->{$column}, array_keys(OfficeNeed::DEVICES)),
            [$need->groupTotal(OfficeNeed::DEVICES), $need->notes, LocalTime::stamp($need->updated_at)],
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
