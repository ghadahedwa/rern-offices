<?php

namespace App\Http\Controllers;

use App\Models\FieldVisit;
use App\Support\FieldVisitsQuery;
use App\Support\PdfFonts;
use Illuminate\Http\Request;
use Mpdf\Mpdf;

/**
 * تقرير الزيارات الميدانية المجمَّع (طلب العميل: «نطبع شمال القاهرة كلهم») — صفحة ملخّص
 * ثم كل زيارة في صفحتها. الفلاتر في الرابط والاستعلام نفسه الذي تعرضه الشاشة.
 *
 * ⚠️ الحارس هنا لا في الشاشة وحدها: الرابط يُفتح منسوخاً.
 */
class FieldVisitsPdfController extends Controller
{
    /** mpdf يبني الشجرة كلها في الذاكرة — صفحةٌ لكل زيارة */
    public const MAX_VISITS = 300;

    public function __invoke(Request $request)
    {
        $user = $request->user();
        abort_unless(FieldVisit::canView($user), 403);

        $filters = FieldVisitsQuery::fromInput($request->query());
        $total   = $filters->query($user)->count();
        $visits  = $filters->ordered($user)->limit(self::MAX_VISITS)->get();

        $html = view('print.field-visits-pdf', [
            'visits'    => $visits,
            'total'     => $total,
            'truncated' => $total > self::MAX_VISITS,
            'summary'   => $filters->summary($user),
            'describe'  => $filters->describe(),
            'offices'   => $filters->query($user)->distinct()->count('office_id'),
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
            'Content-Disposition' => 'inline; filename="field-visits-'.now()->format('Ymd').'.pdf"',
        ]);
    }
}
