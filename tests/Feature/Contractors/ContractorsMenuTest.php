<?php

use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function ctMenuUser(array $abilities): App\Models\User
{
    foreach ($abilities as $ability) {
        Spatie\Permission\Models\Permission::findOrCreate($ability, 'web');
    }

    $role = Spatie\Permission\Models\Role::findOrCreate('ct-menu-'.uniqid(), 'web');
    $role->givePermissionTo($abilities);

    $user = tap(App\Models\User::factory()->create())->assignRole($role);
    $user->governorates()->sync([Governorate::factory()->create()->id]);

    return $user->fresh();
}

it('منيو العاملين: ثلاث مجموعات والتقارير تحت «تقارير الحضور»', function () {
    $this->actingAs(ctMenuUser(['contractors.index', 'contractors.attendance', 'contractors.create', 'contractors.delete']));

    $this->get(route('contractors.index'))
        ->assertOk()
        ->assertSeeInOrder([
            __('home.ct_dash_title'),
            __('home.ct_grp_workers'), __('home.ct_workers'), __('home.ct_roster_title'),
            __('home.ct_grp_attendance'), __('home.ct_attendance'), __('home.ct_att_file_title'),
            __('home.ct_grp_attendance_reports'),
            __('home.ct_rep_governorates_title'), __('home.ct_rep_offices_title'), __('home.ct_rep_contractor_title'),
        ]);
});

it('صاحب التسجيل وحده يرى مجموعة «الحضور» وحدها', function () {
    $this->actingAs(ctMenuUser(['contractors.attendance']));

    $this->get(route('contractors.attendance'))
        ->assertOk()
        ->assertSee(__('home.ct_grp_attendance'))
        ->assertDontSee(__('home.ct_grp_attendance_reports'))
        ->assertDontSee(__('home.ct_grp_workers'))
        ->assertDontSee(__('home.ct_rep_governorates_title'));
});

it('صاحب العرض بلا تسجيل لا يرى مجموعة «الحضور» ولا «تحديث البيانات»', function () {
    $this->actingAs(ctMenuUser(['contractors.index']));

    $this->get(route('contractors.index'))
        ->assertOk()
        ->assertSee(__('home.ct_grp_attendance_reports'))
        ->assertDontSee(__('home.ct_att_file_title'))
        ->assertDontSee(__('home.ct_roster_title'));
});
