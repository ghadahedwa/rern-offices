<?php

namespace App\Exports;

use App\Support\FeedbackResults\OpinionActions;
use App\Support\FeedbackResults\OpinionActionsReport;
use App\Support\FeedbackResults\OpinionsQuery;
use App\Support\LocalTime;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * تقرير «الإجراء المتخذ» — ورقتان: الملخص (آراء كل تاب بحالتها ونسبة المنتهي) والإجراءات
 * (صفٌّ لكل إجراء بالرأي الذي اتُّخذ عليه). الأرقام والصفوف تأتي جاهزة من OpinionActionsReport.
 */
class FeedbackOpinionActionsExport implements WithMultipleSheets
{
    /**
     * @param  array<string, array>  $summary  OpinionActionsReport::summary
     * @param  Collection  $rows  OpinionActionsReport::acted()['rows']
     */
    public function __construct(protected array $summary, protected array $breakdown, protected Collection $rows, protected bool $includePersonal = false) {}

    public function sheets(): array
    {
        return [
            new FeedbackOpinionActionsSheet(__('home.fr_ar_sheet_summary'), $this->summaryHeadings(), $this->summaryRows()),
            new FeedbackOpinionActionsSheet(__('home.fr_ar_sheet_places'), $this->placeHeadings(), $this->placeRows()),
            // الرأي والإجراء نصّان طويلان: عرضٌ ثابت ولفّ (ويزيحهما عمودا بيانات المواطن الثلاثة)
            new FeedbackOpinionActionsSheet(__('home.fr_ar_sheet_actions'), $this->actionHeadings(), $this->actionRows(), $this->includePersonal ? [8 => 45, 10 => 60] : [5 => 45, 7 => 60]),
        ];
    }

    public function summaryHeadings(): array
    {
        return [
            __('home.fr_type'), __('home.fr_status_new'), __('home.fr_status_in_progress'),
            __('home.fr_status_done'), __('home.fr_ar_total'), __('home.fr_ar_done_rate'),
        ];
    }

    public function summaryRows(): array
    {
        $rows = collect($this->summary)->map(fn ($r, $tab) => [
            OpinionsQuery::tabLabel($tab), $r['new'] ?? '—', $r['in_progress'] ?? '—', $r['done'] ?? '—', $r['total'], $r['rate'] ?? '—',
        ])->values()->all();

        $t = OpinionActionsReport::totals($this->summary);

        // عمودُ حالةٍ محجوبٌ بفلتر الحالة (null في كل صفوفه) يُعرض «—» لا صفراً
        $col = fn (string $key) => $this->summary !== [] && collect($this->summary)->every(fn ($r) => $r[$key] === null) ? '—' : $t[$key];
        $rows[] = [__('home.fr_ar_total'), $col('new'), $col('in_progress'), $col('done'), $t['total'], $t['rate'] ?? '—'];

        return $rows;
    }

    public function placeHeadings(): array
    {
        return [
            __('home.fr_governorate'), __('home.fr_office'), __('home.fr_status_new'), __('home.fr_status_in_progress'),
            __('home.fr_status_done'), __('home.fr_ar_total'), __('home.fr_ar_done_rate'),
        ];
    }

    /** صفُّ المحافظة (مقرُّه فارغ) ثم مقراتها — الأرقام أرقامٌ خالصة. */
    public function placeRows(): array
    {
        $out = [];

        foreach ($this->breakdown as $g) {
            $out[] = [$g['name'], '', $g['new'], $g['in_progress'], $g['done'], $g['total'], $g['rate'] ?? '—'];

            foreach ($g['offices'] as $o) {
                $out[] = [$g['name'], $o['name'], $o['new'], $o['in_progress'], $o['done'], $o['total'], $o['rate'] ?? '—'];
            }
        }

        return $out;
    }

    public function actionHeadings(): array
    {
        return array_merge([
            __('home.fr_type'), __('home.fr_governorate'), __('home.fr_office'), __('home.fr_date'),
        ], $this->includePersonal ? [__('home.fr_name'), __('home.fr_national_id'), __('home.fr_phone')] : [], [
            __('home.fr_opinion_text'), __('home.fr_action_status'),
            __('home.fr_ar_action_text'), __('home.fr_ar_action_by'), __('home.fr_ar_action_date'), __('home.fr_ar_status_after'),
        ]);
    }

    public function actionRows(): array
    {
        $out = [];

        foreach ($this->rows as $row) {
            foreach ($row->actions as $action) {
                $out[] = array_merge([
                    OpinionsQuery::tabLabel($row->tab),
                    $row->governorate_name ?? '—',
                    OpinionsQuery::officeLabel($row),
                    LocalTime::date($row->created_at),
                ], $this->includePersonal ? self::personal($row) : [], [
                    OpinionsQuery::opinionWithEmployee($row),
                    __('home.fr_status_'.$row->action_status),
                    $action->body,
                    $action->user?->name ?? '—',
                    LocalTime::stamp($action->created_at),
                    __('home.fr_status_'.$action->status_after),
                ]);
            }
        }

        return $out;
    }

    /** الاسم والرقم القومي والهاتف — «مجهول» مكانها لمن لم يترك رقماً قومياً ولا هاتفاً. */
    public static function personal(object $row): array
    {
        return OpinionsQuery::isAnonymous($row)
            ? [$row->name ?? __('home.fr_anonymous'), null, null]
            : [$row->name, $row->national_id, $row->phone];
    }
}
