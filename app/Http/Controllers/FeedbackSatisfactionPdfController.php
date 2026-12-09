<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersFeedbackPdf;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\FeedbackFilterSet;
use App\Support\FeedbackResults\SatisfactionReport;
use Illuminate\Http\Request;

/**
 * تقرير «مدى رضا المواطن» المطبوع — من SatisfactionReport نفسه الذي تقرأ منه الشاشة (الملخص والتفصيل
 * بالمحافظة والمقر والاتجاه الشهري). بلا بيانات مواطن (لا هاتف): الملف تجميعي، والهاتف في Excel بخانته.
 *
 * ⚠️ حارسان: `feedback.export` (تصدير لا عرض) **و** `feedback.view` — والنطاق محافظات المستخدم يسري لأن
 *    المستخدم يُمرَّر للتقرير. والتواريخ تُفحص (تالف يُهمَل والمقلوب يُعدَّل) كالشاشة.
 */
class FeedbackSatisfactionPdfController extends Controller
{
    use RendersFeedbackPdf;

    public function __invoke(Request $request)
    {
        $this->guardPdf($request);
        abort_unless(FeedbackAccess::canView($request->user()), 403);

        $filters = FeedbackFilterSet::fromRequest($request);
        $from = $filters->parsedFrom()?->toDateString();
        $to   = $filters->parsedTo()?->toDateString();

        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $report = (new SatisfactionReport($from, $to, $filters->governorateId, $filters->officeId, $request->user()))->all();

        return $this->renderPdf('print.feedback-satisfaction-pdf', $report + [
            'filters'     => $filters,
            'from'        => $from,
            'to'          => $to,
            'generatedAt' => now(),
        ], 'feedback-satisfaction', landscape: false);
    }
}
