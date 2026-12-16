<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function officesMenuHtml(User $user): string
{
    return test()->actingAs($user)->get(route('offices.index'))->assertOk()->getContent();
}

it('منيو فرع المقرات: مجموعتا المقرات والزيارات ثم السيارات والمطالبات', function () {
    Role::findOrCreate('super-admin', 'web');
    $user = User::factory()->create();
    $user->assignRole('super-admin');
    $html = officesMenuHtml($user);

    $grpOffices = strpos($html, 'data-sidebar-group');
    $pos = fn (string $r) => strpos($html, route($r));
    $dash = $pos('dashboard');
    $offices = $pos('offices.index');
    $gov = $pos('governorates.index');
    $phone = $pos('offices.phone-directory');
    $trash = $pos('offices.trash');
    $field = $pos('offices.field-visits');
    $needs = $pos('offices.needs');
    $veh = $pos('vehicles.index');
    $claims = $pos('claims.index');

    expect($dash)->toBeLessThan($grpOffices)
        ->and($offices)->toBeLessThan($gov)->and($gov)->toBeLessThan($phone)->and($phone)->toBeLessThan($trash)
        ->and($trash)->toBeLessThan($field)->and($field)->toBeLessThan($needs)
        ->and($needs)->toBeLessThan($veh)->and($veh)->toBeLessThan($claims);
    expect(substr_count($html, __('home.offices_grp_offices')))->toBeGreaterThan(0)
        ->and($html)->toContain(__('home.offices_grp_visits'));
});

it('مجموعة الزيارات لا تُرسم لمن لا يفتح أياً من بنودها', function () {
    Permission::findOrCreate('offices.index', 'web');
    $user = User::factory()->create();
    $user->givePermissionTo('offices.index');
    $html = officesMenuHtml($user);

    expect($html)->toContain(__('home.offices_grp_offices'))->not->toContain(__('home.offices_grp_visits'));
});

it('مجموعة الزيارات مقفولة افتراضياً وتنفتح على صفحاتها', function () {
    Role::findOrCreate('super-admin', 'web');
    $user = User::factory()->create();
    $user->assignRole('super-admin');

    $closed = officesMenuHtml($user);
    $needsHtml = test()->actingAs($user)->get(route('offices.needs'))->assertOk()->getContent();

    $state = fn (string $html) => preg_match("/open: (true|false) \\}\" data-sidebar-group>(?:(?!data-sidebar-group).)*?".preg_quote(__("home.offices_grp_visits"), "/")."/us", $html, $m) ? $m[1] : null;
    expect($state($closed))->toBe('false')->and($state($needsHtml))->toBe('true');
});
