<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersFeedbackPdf;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\FeedbackFilterSet;
use App\Support\FeedbackResults\OpinionActionFilter;
use App\Support\FeedbackResults\OpinionActionsReport;
use Illuminate\Http\Request;

/**
 * تقرير «الإجراء المتخذ» المطبوع — من OpinionActionsReport نفسه الذي تقرأ منه الشاشة.
 * بلا بيانات المواطن (الرأي والإجراء فقط).
 */
class FeedbackOpinionActionsPdfController extends Controller
{
    use RendersFeedbackPdf;

    public function __invoke(Request $request)
    {
        $this->guardPdf($request);
        abort_unless(FeedbackAccess::canViewOpinions($request->user()), 403);

        $filters = FeedbackFilterSet::fromRequest($request);
        $tabs    = OpinionActionsReport::tabsFrom($this->param($request, 'types'), $request->user());
        $status  = $this->param($request, 'st');
        $summary = OpinionActionsReport::forStatus(OpinionActionsReport::only(OpinionActionsReport::summary($filters, $request->user()), $tabs), $status);
        $actions = OpinionActionFilter::fromInput($this->param($request, 'by'), $this->param($request, 'afrom'), $this->param($request, 'ato'));
        $acted   = OpinionActionsReport::acted($filters, $request->user(), self::MAX_ROWS, $tabs, $status, $actions);

        return $this->renderPdf('print.feedback-opinion-actions-pdf', [
            'summary'     => $summary,
            'totals'      => OpinionActionsReport::totals($summary),
            'breakdown'   => OpinionActionsReport::breakdown($filters, $request->user(), $tabs),
            'tabs'        => $tabs,
            'personal'    => $request->boolean('personal'),
            'rows'        => $acted['rows'],
            'total'       => $acted['total'],
            'maxRows'     => self::MAX_ROWS,
            'filters'     => $filters,
            'generatedAt' => now(),
        ], 'feedback-opinion-actions', landscape: true);
    }
}
