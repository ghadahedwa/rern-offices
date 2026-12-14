<?php

use App\Models\FieldVisit;
use App\Models\Office;
use App\Models\OfficeNeed;
use App\Models\User;
use Illuminate\Support\Facades\View;
use Spatie\Permission\Models\Role;

/*
 * PDF المقر الواحد يضمّ «الزيارة الميدانية» و«احتياجات المقر» (2026-12-14) — كتابيهما في صفحة المقر —
 * وكلٌّ يظهر حين يوجد وحده. القالب يُلتقط بـView::composer ويُرسم نصّاً (الملف نفسه ثنائي).
 */

function opvnHtml($test, Office $office): string
{
    Role::findOrCreate('super-admin', 'web');
    $admin = tap(User::factory()->create())->assignRole('super-admin');

    $data = null;
    View::composer('print.office-pdf', function ($view) use (&$data) {
        $data ??= $view->getData();
    });

    $test->actingAs($admin)->get(route('offices.pdf', $office))->assertOk();

    return view('print.office-pdf', $data)->render();
}

it('prints the field visit and the needs survey of the office', function () {
    $office = Office::factory()->create();
    FieldVisit::create([
        'governorate_id' => $office->governorate_id, 'office_id' => $office->id,
        'visited_on' => '2026-11-20', 'visitor_name' => 'أحمد محمود',
        'cleanliness' => 'bad', 'service_level' => 'good', 'daily_transactions' => 85,
        'staff_notary' => 3, 'actions_taken' => 'تم توجيه رئيس الفرع',
    ]);
    OfficeNeed::create([
        'governorate_id' => $office->governorate_id, 'office_id' => $office->id,
        'requester_name' => 'منى علي', 'reported_on' => '2026-12-10', 'address' => 'شارع البحر',
        'c_paint' => true, 'd_printers' => 7, 'notes' => 'نص ملاحظة الاحتياجات',
    ]);

    $html = opvnHtml($this, $office);

    expect($html)
        ->toContain(__('home.fv_tab'))->toContain('أحمد محمود')->toContain('2026-11-20')
        ->toContain('تقييم نظافة المقر')->toContain('سيئة')->toContain('تم توجيه رئيس الفرع')
        ->toContain(__('home.nd_tab'))->toContain('منى علي')->toContain('شارع البحر')
        ->toContain('دهانات')->toContain('طابعات')->toContain('نص ملاحظة الاحتياجات');
});

it('leaves out both sections for an office without them', function () {
    $html = opvnHtml($this, Office::factory()->create());

    expect($html)->not->toContain(__('home.fv_tab'))->not->toContain(__('home.nd_tab'));
});

it('builds the actual PDF with both sections', function () {
    Role::findOrCreate('super-admin', 'web');
    $office = Office::factory()->create();
    FieldVisit::create(['governorate_id' => $office->governorate_id, 'office_id' => $office->id, 'visited_on' => '2026-11-20', 'visitor_name' => 'زائر', 'cleanliness' => 'good', 'service_level' => 'good']);
    OfficeNeed::create(['governorate_id' => $office->governorate_id, 'office_id' => $office->id, 'requester_name' => 'كاتب', 'reported_on' => '2026-12-10', 'address' => 'عنوان', 'f_cabinets' => 2]);

    $response = $this->actingAs(tap(User::factory()->create())->assignRole('super-admin'))->get(route('offices.pdf', $office));

    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
});
