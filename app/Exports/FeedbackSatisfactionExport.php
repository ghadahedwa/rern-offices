<?php

namespace App\Exports;

use App\Models\FeedbackSatisfaction;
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
 * تقييمات «مدى رضائك بشكل عام» — صف لكل تقييم: التاريخ والمحافظة والمقر والدرجة واسمها (+ الهاتف بخانة التصدير).
 *
 * ⚠️ الاستعلام يأتي جاهزاً مرتَّباً من الشاشة (SatisfactionQuery) — لا يُعاد بناؤه هنا. والدرجة رقم خالص
 *    (`WithStrictNullComparison`) لتُجمع وتُرتَّب في Excel.
 */
class FeedbackSatisfactionExport implements FromQuery, ShouldAutoSize, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithTitle
{
    use FormatsFeedbackSheet;

    public function __construct(
        protected Builder $query,
        protected bool $includePersonal = false,
    ) {}

    public function title(): string
    {
        return mb_substr(__('home.fr_type_satisfaction'), 0, 31);
    }

    public function query()
    {
        return $this->query->with(['office:id,name,deleted_at', 'governorate:id,name']);
    }

    public function headings(): array
    {
        return array_merge(
            [__('home.fr_date'), __('home.fr_governorate'), __('home.fr_office'), __('home.fr_sat_c_score'), __('home.fr_sat_c_label')],
            $this->includePersonal ? [__('home.fr_phone')] : [],
        );
    }

    /** @param  FeedbackSatisfaction  $row */
    public function map($row): array
    {
        return array_merge(
            [
                LocalTime::date($row->created_at),
                $row->governorate?->name ?? '—',
                $row->office?->name ?? ($row->office_id ? __('home.fr_deleted_office') : '—'),
                (int) $row->score,
                FeedbackSatisfaction::LABELS[$row->score] ?? '',
            ],
            $this->includePersonal ? [$row->phone] : [],
        );
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $this->styleSheet($event->sheet->getDelegate(), Coordinate::stringFromColumnIndex(count($this->headings())));
            },
        ];
    }
}
