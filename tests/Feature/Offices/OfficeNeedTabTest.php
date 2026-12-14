<?php

use App\Livewire\OfficeNeeds\Form;
use App\Livewire\Offices\Create;
use App\Livewire\Offices\Show;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeNeed;
use App\Models\User;
use App\Support\OfficeNeedsLink;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * «احتياجات المقر» في صفحة المقر (2026-12-14، «زي الزيارة الميدانية بالظبط»): تابٌ خامس للقراءة في العرض،
 * وخطوةٌ خامسة في فورم المقر لمن يعدّله في نطاقه — تعمل والرابط موقوف، والاستبيان واحد للمقر، والخطوة
 * التي لم تتغيّر لا تُحفظ. (الدوال المساعدة هنا مستقلة — يعمل الملف وحده.)
 */

function ontAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

function ontUser(Governorate $governorate, array $abilities): User
{
    foreach ($abilities as $ability) {
        Permission::findOrCreate($ability, 'web');
    }
    $role = Role::findOrCreate('ont-'.uniqid(), 'web')->givePermissionTo($abilities);
    $user = tap(User::factory()->create())->assignRole($role);
    $user->governorates()->sync([$governorate->id]);

    return $user->fresh();
}

function ontNeed(Office $office, array $attrs = []): OfficeNeed
{
    return OfficeNeed::create($attrs + [
        'governorate_id' => $office->governorate_id,
        'office_id'      => $office->id,
        'requester_name' => 'كاتب',
        'reported_on'    => '2026-11-20',
        'address'        => 'عنوان',
    ]);
}

function ontStepUrl(Office $office): string
{
    return route('offices.edit', ['office' => $office->id, 'step' => Create::STEP_OFFICE_NEEDS]);
}

function ontWizard($user, Office $office)
{
    return Livewire::actingAs($user)->withQueryParams(['step' => Create::STEP_OFFICE_NEEDS])
        ->test(Create::class, ['office' => $office]);
}

it('shows the survey in the office tab with who last edited it and from where', function () {
    $office = Office::factory()->create();
    ontNeed($office, ['requester_name' => 'منى علي', 'c_paint' => true, 'd_printers' => 3, 'notes' => 'نص الملاحظة']);

    Livewire::actingAs(ontAdmin())->test(Show::class, ['office' => $office])
        ->set('activeTab', 'office-needs')
        ->assertSee('منى علي')
        ->assertSee('دهانات')
        ->assertSee('طابعات')
        ->assertSee('نص الملاحظة')
        ->assertSee(__('home.fv_via_link'))
        ->assertSee(ontStepUrl($office));
});

it('says no survey was recorded, and links the step for its editor only', function () {
    $office = Office::factory()->create();

    Livewire::actingAs(ontAdmin())->test(Show::class, ['office' => $office])
        ->set('activeTab', 'office-needs')
        ->assertSee(__('home.nd_not_recorded'))
        ->assertSee(ontStepUrl($office));

    // يرى المقر ولا يعدّله — لا رابط
    Livewire::actingAs(ontUser($office->governorate, ['offices.view']))->test(Show::class, ['office' => $office])
        ->set('activeTab', 'office-needs')
        ->assertSee(__('home.nd_not_recorded'))
        ->assertDontSee(ontStepUrl($office));
});

it('adds the step to the office form for its editor in scope only', function () {
    $office = Office::factory()->create();

    $editor = ontWizard(ontUser($office->governorate, ['offices.edit']), $office)
        ->assertSet('step', Create::STEP_OFFICE_NEEDS)
        ->assertSeeHtml('wire:model="need.construction.c_paint"')
        ->assertSeeHtml('wire:model="need.counts.d_printers"')
        ->assertSeeHtml('wire:model="need.notes"')
        ->assertSeeHtml('wire:model="need.address"');
    expect($editor->instance()->steps())->toHaveKey(Create::STEP_OFFICE_NEEDS);

    // مقرٌّ جديد لم يُحفظ بعد: لا خطوة
    $creator = Livewire::actingAs(ontUser($office->governorate, ['offices.create', 'offices.edit']))->test(Create::class);
    expect($creator->instance()->steps())->not->toHaveKey(Create::STEP_OFFICE_NEEDS);

    // خارج النطاق: الفورم نفسه ٤٠٣
    $this->actingAs(ontUser(Governorate::factory()->create(), ['offices.edit']))->get(ontStepUrl($office))->assertForbidden();
});

it('saves the survey on leaving the step — even with the link stopped', function () {
    OfficeNeedsLink::setActive(false, ontAdmin());
    $office = Office::factory()->create(['address' => 'عنوان المقر']);
    $user   = ontUser($office->governorate, ['offices.edit']);

    ontWizard($user, $office)
        ->assertSet('need.name', $user->name)
        ->assertSet('need.address', 'عنوان المقر')
        ->set('need.construction.c_paint', true)
        ->set('need.counts.d_printers', '٣')
        ->call('prevStep')
        ->assertHasNoErrors()
        ->assertSet('step', Create::STEP_FIELD_VISIT);

    $need = OfficeNeed::sole();
    expect($need->office_id)->toBe($office->id)
        ->and($need->governorate_id)->toBe($office->governorate_id)
        ->and($need->requester_name)->toBe($user->name)
        ->and($need->address)->toBe('عنوان المقر')
        ->and($need->c_paint)->toBeTrue()
        ->and($need->d_printers)->toBe(3)
        ->and($need->updated_via)->toBe('app')
        ->and($need->updated_by)->toBe($user->id);
});

it('leaves an untouched step without saving or errors', function () {
    $office = Office::factory()->create();   // بلا عنوان — الخطوة الفارغة لا تطلبه
    $user   = ontUser($office->governorate, ['offices.edit']);

    ontWizard($user, $office)->call('save')->assertHasNoErrors();
    expect(OfficeNeed::count())->toBe(0);

    // باستبيانٍ من الرابط: لا يُكتب «آخر تعديل» باسم مَن فتحه ولم يغيّر
    ontNeed($office);
    ontWizard($user, $office)->call('save')->assertHasNoErrors();
    expect(OfficeNeed::sole()->updated_via)->toBe('link');
});

it('requires the name, date and address once filling starts', function () {
    $office = Office::factory()->create(['address' => null]);

    ontWizard(ontAdmin(), $office)
        ->set('need.counts.d_printers', '2')
        ->set('need.name', '')
        ->call('save')
        ->assertHasErrors(['need.name', 'need.address'])
        ->assertSet('step', Create::STEP_OFFICE_NEEDS);

    expect(OfficeNeed::count())->toBe(0);
});

it('edits the single survey loaded with its values, and the link edits it back', function () {
    $office = Office::factory()->create();
    ontNeed($office, ['requester_name' => 'منى علي', 'reported_on' => '2026-11-20', 'address' => 'عنوان قديم', 'f_cabinets' => 4, 'notes' => 'نص قديم']);

    $component = ontWizard(ontUser($office->governorate, ['offices.edit']), $office)
        ->assertSet('need.name', 'منى علي')
        ->assertSet('need.reported_on', '2026-11-20')
        ->assertSet('need.address', 'عنوان قديم')
        ->assertSet('need.counts.f_cabinets', '4')
        ->assertSet('need.notes', 'نص قديم')
        ->assertSee(__('home.fv_last_update'))
        ->assertSee(__('home.fv_via_link'));

    $component->set('need.notes', 'نص جديد')->set('need.counts.f_cabinets', '')->call('save')->assertHasNoErrors();

    $need = OfficeNeed::sole();
    expect($need->notes)->toBe('نص جديد')
        ->and($need->f_cabinets)->toBeNull()
        ->and($need->requester_name)->toBe('منى علي')
        ->and($need->updated_via)->toBe('app');

    // ومن الرابط بعده: يعدّل الاستبيان نفسه ويصير «من الرابط»
    Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()])
        ->set('name', 'سارة')
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->call('submit')->assertHasNoErrors();

    expect(OfficeNeed::count())->toBe(1)
        ->and(OfficeNeed::sole()->updated_via)->toBe('link')
        ->and(OfficeNeed::sole()->updated_by)->toBeNull();
});

it('re-checks the scope on save — governorate removed while the form is open', function () {
    $office = Office::factory()->create(['address' => 'عنوان']);
    $user   = ontUser($office->governorate, ['offices.edit']);

    $component = ontWizard($user, $office)->set('need.counts.d_printers', '2');
    $user->governorates()->sync([]);
    $user->refresh();

    $component->call('save')->assertForbidden();
    expect(OfficeNeed::count())->toBe(0);
});
