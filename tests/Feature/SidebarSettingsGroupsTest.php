<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function sidebarHtmlFor(User $user): string
{
    return test()->actingAs($user)->get(route('vehicle-equipment-items.index'))->assertOk()->getContent();
}

it('يفصل إعدادات المقرات عن السيارات ويضعهما بعد الاستبيانات', function () {
    Permission::findOrCreate('offices.settings', 'web');
    $user = User::factory()->create();
    $user->givePermissionTo('offices.settings');

    $html = sidebarHtmlFor($user);
    $offices = strpos($html, __('home.program_settings'));
    $vehicles = strpos($html, __('home.vehicle_settings'));
    expect($offices)->not->toBeFalse()->and($vehicles)->not->toBeFalse()->and($offices)->toBeLessThan($vehicles);
    expect(strpos($html, route('office-types.index')))->toBeBetween($offices, $vehicles)
        ->and(strpos($html, route('vehicle-types.index')))->toBeGreaterThan($vehicles);
});

it('المستندات تحت إعدادات رأي المواطن وتجميد النظام والتصميم تحت إعدادات النظام، بعد السيارات', function () {
    Permission::findOrCreate('offices.settings', 'web');
    Role::findOrCreate('super-admin', 'web');
    $user = User::factory()->create();
    $user->assignRole('super-admin');

    $html = sidebarHtmlFor($user);
    $vehicles = strpos($html, __('home.vehicle_settings'));
    $citizen = strpos($html, __('home.citizen_settings'));
    $system = strpos($html, __('home.system_group_settings'));
    expect($vehicles)->toBeLessThan($citizen)->and($citizen)->toBeLessThan($system);
    expect(strpos($html, route('portal-transactions.index')))->toBeBetween($citizen, $system)
        ->and(strpos($html, route('system-freeze')))->toBeGreaterThan($system)
        ->and(strpos($html, route('design-guide')))->toBeGreaterThan($system);
});

it('إعدادات رأي المواطن والنظام لا تظهر لغير السوبر أدمن', function () {
    Permission::findOrCreate('offices.settings', 'web');
    $user = User::factory()->create();
    $user->givePermissionTo('offices.settings');

    $html = sidebarHtmlFor($user);
    expect($html)->not->toContain(__('home.citizen_settings'))->not->toContain(__('home.system_group_settings'));
});
