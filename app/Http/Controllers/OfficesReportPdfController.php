<?php

namespace App\Http\Controllers;

use App\Models\Governorate;
use App\Models\Office;
use App\Support\OfficeScope;
use Illuminate\Http\Request;
use Mpdf\Mpdf;

class OfficesReportPdfController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        // التقرير الشامل للسوبر أدمن وحده (طلب العميل 2026-12-15) — الرابط يُفتح منسوخاً
        abort_unless($user?->hasRole('super-admin'), 403);

        $ids = session('report_office_ids', []);
        abort_if(empty($ids), 404, 'لا توجد نتائج للعرض');

        // تقارير كبيرة: رفع حدود الـ PCRE/الذاكرة/الوقت (mPDF يفشل لو الـ HTML تجاوز pcre.backtrack_limit)
        ini_set('pcre.backtrack_limit', '100000000');
        ini_set('pcre.recursion_limit', '100000000');
        ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $isSuperAdmin  = $user->hasRole('super-admin');
        $allowedGovIds = $isSuperAdmin ? null : $user->governorates()->pluck('governorates.id')->all();

        // المعرّفات من الـsession — يُعاد فحص النطاق كله (المحافظة + قيد النوع/الوصف) لا الاعتماد عليها
        $offices = Office::whereIn('id', $ids)
            ->when($allowedGovIds !== null, fn ($q) => $q->whereIn('governorate_id', $allowedGovIds))
            ->tap(fn ($q) => OfficeScope::applyRestrictions($q, OfficeScope::restrictionsFor($user)))
            ->with([
                'governorate', 'officeType', 'locationDescription', 'workSystem', 'workingHour',
                'connectionType', 'contractualStatus', 'structuralCondition',
                'MicrofilmOption', 'DisabilitieAccess', 'FireSafety',
                'DocumentPhotocopyingService', 'BuffetService', 'CleanlinessContract',
                'brokenDevices.deviceType', 'fieldVisit:id,office_id,visited_on',
            ])
            ->orderBy(Governorate::select('order')->whereColumn('governorates.id', 'offices.governorate_id'))
            ->orderBy('governorate_id')
            ->orderBy('name')
            ->get();

        $logoPath   = public_path('images/logo3.png');
        $logoBase64 = file_exists($logoPath)
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
            : null;

        $html = view('print.multi-office-pdf', compact('offices', 'logoBase64'))->render();

        $mpdf = new Mpdf(\App\Support\PdfFonts::config() + [
            'mode'          => 'utf-8',
            'format'        => 'A4-L',
            'orientation'   => 'L',
            'margin_top'    => 8,
            'margin_bottom' => 8,
            'margin_left'   => 4,
            'margin_right'  => 4,
            'tempDir'       => storage_path('mpdf'),
            // امنع mPDF من تصغير خط الجدول لو اتسع — يفضل الخط ثابت والمحتوى يلتف
            'shrink_tables_to_fit' => 0,
        ]);
        $mpdf->SetDirectionality('rtl');
        $mpdf->WriteHTML($html);

        $filename = 'offices-report-' . now()->format('Ymd-His') . '.pdf';

        return response($mpdf->Output('', 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'              => 'no-cache',
        ]);
    }
}
