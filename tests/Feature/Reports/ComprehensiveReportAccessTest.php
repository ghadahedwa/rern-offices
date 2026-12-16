<?php

use App\Livewire\Reports\MultiOffice;
use App\Livewire\Reports\MultiVehicle;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * طلب العميل (م. محمد عبده 2026-12-15): التقرير الشامل يُحذف من السيارات (يكفي المخصّص)،
 * وفي المقرات يبقى للسوبر أدمن وحده.
 */
beforeEach(function () {
    $this->gov = Governorate::factory()->create();
    $this->admin = tap(User::factory()->create())->assignRole(Role::findOrCreate('super-admin', 'web'));

    Permission::findOrCreate('offices.export', 'web');
    Permission::findOrCreate('vehicles.export', 'web');
    $this->exporter = tap(User::factory()->create())->givePermissionTo(['offices.export', 'vehicles.export']);
    $this->exporter->governorates()->attach($this->gov->id);

    $this->office = Office::factory()->create(['governorate_id' => $this->gov->id]);
    Vehicle::create(['governorate_id' => $this->gov->id, 'name' => 'سيارة']);
});

it('removes the comprehensive vehicles report entirely', function () {
    expect(Route::has('reports.multi-vehicle.pdf'))->toBeFalse()
        ->and(method_exists(MultiVehicle::class, 'exportPdf'))->toBeFalse()
        ->and(method_exists(MultiVehicle::class, 'exportExcel'))->toBeFalse();

    Livewire::actingAs($this->admin)->test(MultiVehicle::class)->call('search')
        ->assertDontSee(__('home.report_comprehensive_title'))
        ->assertSee(__('home.report_custom_title'));
});

it('hides the comprehensive offices report from a non super-admin', function () {
    Livewire::actingAs($this->exporter)->test(MultiOffice::class)->call('search')
        ->assertDontSee(__('home.report_comprehensive_title'))
        ->assertSee(__('home.report_custom_title'));
});

it('refuses the comprehensive offices exports to a non super-admin even without the button', function (string $action) {
    Livewire::actingAs($this->exporter)->test(MultiOffice::class)->call('search')
        ->call($action)
        ->assertForbidden();
})->with(['exportExcel', 'exportPdf']);

it('refuses the comprehensive offices pdf link to a non super-admin', function () {
    $this->actingAs($this->exporter)
        ->withSession(['report_office_ids' => [$this->office->id]])
        ->get(route('reports.multi-office.pdf'))
        ->assertForbidden();
});

it('keeps the comprehensive offices report for the super-admin', function () {
    Livewire::actingAs($this->admin)->test(MultiOffice::class)->call('search')
        ->assertSee(__('home.report_comprehensive_title'))
        ->call('exportPdf')
        ->assertOk();

    $this->actingAs($this->admin)
        ->withSession(['report_office_ids' => [$this->office->id]])
        ->get(route('reports.multi-office.pdf'))
        ->assertOk();
});
