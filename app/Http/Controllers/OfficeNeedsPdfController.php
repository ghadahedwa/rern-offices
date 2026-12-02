<?php

namespace App\Http\Controllers;

use App\Models\OfficeNeed;
use App\Support\OfficeNeedsQuery;
use App\Support\PdfFonts;
use Illuminate\Http\Request;
use Mpdf\Mpdf;

/**
 * تقرير احتياجات المقرات — صفحة ملخّص الإجماليات ثم صفحةٌ لكل مقر. الفلاتر في الرابط والاستعلام
 * نفسه الذي تعرضه الشاشة.
 *
 * ⚠️ الحارس هنا لا في الشاشة وحدها: الرابط يُفتح منسوخاً.
 */
class OfficeNeedsPdfController extends Controller
{
    /** mpdf يبني الشجرة كلها في الذاكرة — صفحةٌ لكل مقر */
    public const MAX_ROWS = 300;

    public function __invoke(Request $request)
    {
        $user = $request->user();
        abort_unless(OfficeNeed::canView($user), 403);

        $filters = OfficeNeedsQuery::fromInput($request->query());
        $summary = $filters->summary($user);
        $needs   = $filters->ordered($user)->limit(self::MAX_ROWS)->get();

        $html = view('print.office-needs-pdf', [
            'needs'     => $needs,
            'total'     => $summary['offices'],
            'truncated' => $summary['offices'] > self::MAX_ROWS,
            'summary'   => $summary,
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
            'Content-Disposition' => 'inline; filename="office-needs-'.now()->format('Ymd').'.pdf"',
        ]);
    }
}
