<?php

namespace App\Http\Controllers;

use App\Models\Office;
use App\Models\OfficeStat;
use App\Support\OfficeScope;
use Illuminate\Http\Request;
use Mpdf\Mpdf;

class OfficePdfController extends Controller
{
    public function __invoke(Request $request, Office $office)
    {
        $user = $request->user();
        abort_unless(
            $user?->hasRole('super-admin') || $user?->can('offices.view') || $user?->can('offices.export'),
            403
        );
        abort_unless(OfficeScope::allows($user, $office), 403);

        $office->load([
            'governorate',
            'officeType',
            'locationDescription',
            'workSystem',
            'workingHour',
            'connectionType',
            'contractualStatus',
            'structuralCondition',
            'counselorStructuralCondition',
            'MicrofilmOption',
            'DisabilitieAccess',
            'FireSafety',
            'DocumentPhotocopyingService',
            'BuffetService',
            'CleanlinessContract',
            'brokenDevices.deviceType',
            // الزيارة الميدانية والاحتياجات — كتابيهما في صفحة المقر (2026-12-14)
            'fieldVisit.updatedBy:id,name',
            'officeNeed.updatedBy:id,name',
        ]);

        $stats = OfficeStat::where('office_id', $office->id)
            ->with('statType')
            ->where('year', '>=', now()->year - 4)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get();

        $statGroups = $stats->groupBy(fn($s) => $s->statType->name ?? '—');

        $logoPath = public_path('images/logo3.png');
        $logoBase64 = file_exists($logoPath)
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
            : null;

        // تقريرا الزيارة يخرجان في الملف بصلاحية عرض كلٍّ منهما — كالتابين في شاشة العرض
        $reports = \App\Support\OfficeVisitReports::viewable($user);

        $html = view('print.office-pdf', compact('office', 'statGroups', 'logoBase64', 'reports'))->render();

        $mpdf = new Mpdf(\App\Support\PdfFonts::config() + [
            'mode'              => 'utf-8',
            'format'            => 'A4',
            'default_font_size' => 11,
            'margin_top'        => 15,
            'margin_bottom'     => 15,
            'margin_left'       => 15,
            'margin_right'      => 15,
            'tempDir'           => storage_path('mpdf'),
        ]);

        $mpdf->SetDirectionality('rtl');
        $mpdf->WriteHTML($html);

        $filename = 'office-' . $office->getKey() . '-' . now()->format('Ymd') . '.pdf';

        return response($mpdf->Output('', 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }
}
