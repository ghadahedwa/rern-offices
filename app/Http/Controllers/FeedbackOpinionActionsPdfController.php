<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersFeedbackPdf;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\FeedbackFilterSet;
use App\Support\FeedbackResults\OpinionActionsReport;
use App\Support\FeedbackResults\OpinionsQuery;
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
        $summary = OpinionActionsReport::summary($filters, $request->user());
        $type    = $this->param($request, 'type');
        $tab     = in_array($type, FeedbackAccess::viewableOpinionTabs($request->user()), true) ? $type : '';
        $status  = $this->param($request, 'st');
        $acted   = OpinionActionsReport::acted($filters, $request->user(), self::MAX_ROWS, $tab, $status);

        return $this->renderPdf('print.feedback-opinion-actions-pdf', [
            'summary'     => $summary,
            'totals'      => OpinionActionsReport::totals($summary),
            'tab'         => $tab,
            'personal'    => $request->boolean('personal'),
            'rows'        => $acted['rows'],
            'total'       => $acted['total'],
            'maxRows'     => self::MAX_ROWS,
            'filters'     => $filters,
            'generatedAt' => now(),
        ], 'feedback-opinion-actions', landscape: true);
    }
}
