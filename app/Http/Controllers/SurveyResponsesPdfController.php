<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Support\PdfFonts;
use App\Support\Surveys\SurveyResponsesQuery;
use Illuminate\Http\Request;
use Mpdf\Mpdf;

/**
 * تقرير ردود استبيان — رأسٌ بالفلاتر ثم جدولٌ صغير لكل رد (السؤال · الإجابة). الفلاتر في الرابط
 * والاستعلام نفسه الذي تعرضه الشاشة.
 *
 * ⚠️ الحارس هنا لا في الشاشة وحدها: الرابط يُفتح منسوخاً.
 */
class SurveyResponsesPdfController extends Controller
{
    /** mpdf يبني الشجرة كلها في الذاكرة — جدولٌ لكل رد */
    public const MAX_ROWS = 300;

    public function __invoke(Request $request, Survey $survey)
    {
        $user = $request->user();
        abort_if($survey->isDraft(), 404);
        abort_unless($survey->canViewResponses($user), 403);

        $filters   = SurveyResponsesQuery::fromInput($survey, $request->query());
        $total     = $filters->query($user)->count();
        $responses = $filters->ordered($user)->limit(self::MAX_ROWS)->get();

        $html = view('print.survey-responses-pdf', [
            'survey'    => $survey,
            'questions' => $survey->questions()->get(),
            'responses' => $responses,
            'total'     => $total,
            'truncated' => $total > self::MAX_ROWS,
            'describe'  => $filters->describe(),
        ])->render();

        $mpdf = new Mpdf(PdfFonts::config() + [
            'mode'              => 'utf-8',
            'format'            => 'A4',
            'default_font_size' => 11,
            'margin_top'        => 14,
            'margin_bottom'     => 14,
            'margin_left'       => 14,
            'margin_right'      => 14,
            'tempDir'           => storage_path('mpdf'),
        ]);
        $mpdf->SetDirectionality('rtl');
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="survey-'.$survey->id.'-responses-'.now()->format('Ymd').'.pdf"',
        ]);
    }
}
