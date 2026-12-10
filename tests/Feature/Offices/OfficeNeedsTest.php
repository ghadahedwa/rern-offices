<?php

use App\Exports\OfficeNeedsExport;
use App\Livewire\OfficeNeeds\Form;
use App\Livewire\Offices\OfficeNeeds;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeNeed;
use App\Models\User;
use App\Support\FieldVisitLink;
use App\Support\OfficeNeedsLink;
use App\Support\OfficeNeedsQuery;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * احتياجات المقرات: استبيانٌ برابطٍ سرّي ثانٍ (بلا حسابات) — الخانات الخمس الأولى إجبارية والباقي اختياري،
 * وصفٌّ واحد لكل مقر يعدّله الإرسال · شاشةٌ بنطاق المقرات وملخّص إجماليات · PDF/Excel.
 */

function ndAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

function ndUser(Governorate $governorate, array $abilities = ['offices.needs.view']): User
{
    foreach ($abilities as $ability) {
        Permission::findOrCreate($ability, 'web');
    }
    $role = Role::findOrCreate('nd-'.uniqid(), 'web')->givePermissionTo($abilities);
    $user = tap(User::factory()->create())->assignRole($role);
    $user->governorates()->sync([$governorate->id]);

    return $user->fresh();
}

/** الخانات الخمس الإجبارية وحدها */
function ndBasic($component, Office $office, string $address = 'شارع النيل')
{
    return $component->set('name', 'منى علي')
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->set('address', $address);
}

function ndNeed(Office $office, array $attrs = []): OfficeNeed
{
    return OfficeNeed::create($attrs + [
        'governorate_id' => $office->governorate_id,
        'office_id'      => $office->id,
        'requester_name' => 'كاتب',
        'reported_on'    => '2026-11-20',
        'address'        => 'عنوان',
    ]);
}

// ── الفورم العام ──

it('opens the form only with its own token — the field-visit token does not open it', function () {
    $this->get(route('office-needs.form', OfficeNeedsLink::token()))->assertOk()->assertSee(__('home.nd_form_title'));
    $this->get('/office-needs/'.str_repeat('a', 24))->assertNotFound();
    $this->get('/office-needs/'.FieldVisitLink::token())->assertNotFound();
});

it('saves with the five required fields only, deriving the governorate from the office', function () {
    $office = Office::factory()->create();

    ndBasic(Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()]), $office)
        ->call('submit')->assertHasNoErrors()->assertSet('submitted', true);

    $need = OfficeNeed::sole();
    expect($need->governorate_id)->toBe($office->governorate_id)
        ->and($need->address)->toBe('شارع النيل')
        ->and($need->c_paint)->toBeFalse()
        ->and($need->f_ceiling_fans)->toBeNull()
        ->and($need->notes)->toBeNull();
});

it('requires the five basic fields — the address too', function () {
    Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()])
        ->set('reported_on', '')
        ->call('submit')
        ->assertHasErrors(['name', 'reported_on', 'governorate_id', 'office_id', 'address']);

    expect(OfficeNeed::count())->toBe(0);
});

it('saves the construction needs and the counts, reading Arabic digits', function () {
    $office = Office::factory()->create();

    ndBasic(Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()]), $office)
        ->set('construction.c_paint', true)
        ->set('construction.c_internet', true)
        ->set('counts.f_ceiling_fans', '٤')
        ->set('counts.d_computers', '3')
        ->set('notes', 'السقف يحتاج ترميم')
        ->call('submit')->assertHasNoErrors();

    $need = OfficeNeed::sole();
    expect($need->constructionLabels())->toBe(['دهانات', 'نقاط إنترنت'])
        ->and($need->f_ceiling_fans)->toBe(4)
        ->and($need->d_computers)->toBe(3)
        ->and($need->f_bulbs)->toBeNull()
        ->and($need->notes)->toBe('السقف يحتاج ترميم');
});

it('rejects a count out of range and an office outside the chosen governorate', function () {
    $office = Office::factory()->create();
    $other = Office::factory()->create();

    ndBasic(Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()]), $office)
        ->set('counts.f_safes', '1000')
        ->set('counts.d_printers', 'abc')
        ->call('submit')->assertHasErrors(['counts.f_safes', 'counts.d_printers']);

    ndBasic(Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()]), $office)
        ->set('office_id', $other->id)
        ->call('submit')->assertHasErrors(['office_id']);

    expect(OfficeNeed::count())->toBe(0);
});

it('prefills the address from the office, and the saved needs (not the name or date) when it has some', function () {
    $office = Office::factory()->create(['address' => 'عنوان المقر']);

    Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()])
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->assertSet('address', 'عنوان المقر')
        ->assertSet('prefilledFrom', null);

    ndNeed($office, ['address' => 'العنوان المكتوب', 'c_flooring' => true, 'f_safes' => 2, 'notes' => 'ملاحظة سابقة']);

    Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()])
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->assertSet('address', 'العنوان المكتوب')
        ->assertSet('construction.c_flooring', true)
        ->assertSet('counts.f_safes', '2')
        ->assertSet('notes', 'ملاحظة سابقة')
        ->assertSet('name', '')
        ->assertSet('prefilledFrom.name', 'كاتب');
});

it('keeps only the latest version: a second submission for the office overwrites the first', function () {
    $office = Office::factory()->create();
    ndNeed($office, ['c_paint' => true, 'f_safes' => 2, 'notes' => 'قديمة']);

    ndBasic(Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()]), $office, 'عنوان جديد')
        ->set('construction.c_paint', false)
        ->set('counts.f_safes', '')
        ->set('notes', '')
        ->call('submit')->assertHasNoErrors();

    $need = OfficeNeed::sole();
    expect($need->requester_name)->toBe('منى علي')
        ->and($need->address)->toBe('عنوان جديد')
        ->and($need->c_paint)->toBeFalse()
        ->and($need->f_safes)->toBeNull()
        ->and($need->notes)->toBeNull();
});

it('clears the prefilled needs when switching to an office without any', function () {
    $office = Office::factory()->create();
    $plain = Office::factory()->create(['governorate_id' => $office->governorate_id, 'address' => null]);
    ndNeed($office, ['c_paint' => true, 'f_safes' => 2]);

    Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()])
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->set('office_id', $plain->id)
        ->assertSet('construction.c_paint', false)
        ->assertSet('counts.f_safes', '')
        ->assertSet('address', '')
        ->assertSet('prefilledFrom', null);
});

it('starts every count key empty and shows no group total (different items are not summed)', function () {
    Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()])
        ->assertSet('counts', array_fill_keys(OfficeNeed::countColumns(), ''))
        ->assertDontSee('الإجمالي');
});

it('leaves group totals out of the Excel sheet', function () {
    expect((new \App\Exports\OfficeNeedsSheet(OfficeNeed::query()))->headings())
        ->not->toContain('إجمالي الأثاث')
        ->not->toContain('إجمالي الأجهزة')
        ->toHaveCount(6 + count(OfficeNeed::CONSTRUCTION) + count(OfficeNeed::FURNITURE) + count(OfficeNeed::DEVICES) + count(OfficeNeed::SUPPLIES) + 2);
});

it('refuses to save once its link is stopped — and stopping it leaves the field-visit link open', function () {
    $office = Office::factory()->create();
    $component = ndBasic(Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()]), $office);

    OfficeNeedsLink::setActive(false, ndAdmin());

    $component->call('submit')->assertHasErrors('link');
    expect(OfficeNeed::count())->toBe(0)
        ->and(FieldVisitLink::isActive())->toBeTrue();
});

it('stops the old link when its token is regenerated', function () {
    $old = OfficeNeedsLink::token();
    OfficeNeedsLink::regenerate(null);

    $this->get(route('office-needs.form', $old))->assertNotFound();
});

it('drops a honeypot submission silently', function () {
    $office = Office::factory()->create();

    ndBasic(Livewire::test(Form::class, ['token' => OfficeNeedsLink::token()]), $office)
        ->set('website', 'spam')->call('submit')->assertSet('submitted', true);

    expect(OfficeNeed::count())->toBe(0);
});

// ── الشاشة والملخّص ──

it('shows each user the needs of their governorates only, with a summary of their totals', function () {
    $mine = Office::factory()->create();
    $theirs = Office::factory()->create();
    ndNeed($mine, ['requester_name' => 'عندي', 'c_paint' => true, 'f_ceiling_fans' => 4, 'd_computers' => 2]);
    ndNeed($theirs, ['requester_name' => 'عند غيري', 'c_paint' => true, 'f_ceiling_fans' => 900]);

    $user = ndUser($mine->governorate);

    Livewire::actingAs($user)->test(OfficeNeeds::class)
        ->assertSee('عندي')->assertDontSee('عند غيري')
        ->assertViewHas('summary', fn ($s) => $s['offices'] === 1
            && $s['construction']['c_paint'] === 1
            && $s['counts']['f_ceiling_fans'] === 4
            && $s['counts']['d_computers'] === 2);
});

it('sums the summary across offices and follows the filters', function () {
    $a = Office::factory()->create();
    $b = Office::factory()->create();
    ndNeed($a, ['c_paint' => true, 'c_flooring' => true, 'f_safes' => 2]);
    ndNeed($b, ['c_paint' => true, 'f_safes' => 3, 'f_bulbs' => 10]);

    $all = (new OfficeNeedsQuery)->summary(ndAdmin());
    expect($all['offices'])->toBe(2)
        ->and($all['construction']['c_paint'])->toBe(2)
        ->and($all['construction']['c_flooring'])->toBe(1)
        ->and($all['construction']['c_lighting'])->toBe(0)
        ->and($all['counts']['f_safes'])->toBe(5)
        ->and($all['counts']['f_bulbs'])->toBe(10);

    $one = OfficeNeedsQuery::fromInput(['gov' => (string) $b->governorate_id])->summary(ndAdmin());
    expect($one['offices'])->toBe(1)->and($one['counts']['f_safes'])->toBe(3);
});

it('opens the details row under its line with the needs, the requested counts and the notes', function () {
    $office = Office::factory()->create();
    $need = ndNeed($office, ['c_flooring' => true, 'f_wall_fans' => 6, 'notes' => 'الحمام معطّل']);

    Livewire::actingAs(ndAdmin())->test(OfficeNeeds::class)
        ->assertDontSee('الحمام معطّل')
        ->call('toggle', $need->id)
        ->assertSee('الحمام معطّل')
        ->assertSee('مراوح حائط')
        ->assertSee('أرضيات');
});

it('forbids the screen and the PDF without the permission', function () {
    $user = ndUser(Governorate::factory()->create(), ['offices.index']);

    Livewire::actingAs($user)->test(OfficeNeeds::class)->assertForbidden();
    $this->actingAs($user)->get(route('offices.needs.pdf'))->assertForbidden();
});

it('shows the link card to super-admin only, and guards its actions', function () {
    $user = ndUser(Governorate::factory()->create());

    Livewire::actingAs($user)->test(OfficeNeeds::class)
        ->assertDontSee(__('home.nd_link_title'))
        ->call('toggleLink')->assertForbidden();

    Livewire::actingAs(ndAdmin())->test(OfficeNeeds::class)
        ->assertSee(__('home.nd_link_title'))
        ->call('toggleLink');
    expect(OfficeNeedsLink::isActive())->toBeFalse();
});

it('deletes with the delete permission only, and never outside the scope', function () {
    $mine = Office::factory()->create();
    $theirs = Office::factory()->create();
    $own = ndNeed($mine);
    $foreign = ndNeed($theirs);

    Livewire::actingAs(ndUser($mine->governorate))->test(OfficeNeeds::class)
        ->call('confirmDelete', $own->id)->assertForbidden();

    $deleter = ndUser($mine->governorate, ['offices.needs.view', 'offices.needs.delete']);
    Livewire::actingAs($deleter)->test(OfficeNeeds::class)
        ->set('showDelete', true)->set('deletingId', $foreign->id)->call('deleteRow');
    expect(OfficeNeed::whereKey($foreign->id)->exists())->toBeTrue();

    Livewire::actingAs($deleter)->test(OfficeNeeds::class)
        ->call('confirmDelete', $own->id)->call('deleteRow');
    expect(OfficeNeed::whereKey($own->id)->exists())->toBeFalse();
});

it('prints the PDF with the summary of the screen filters', function () {
    $office = Office::factory()->create();
    ndNeed($office, ['c_paint' => true, 'f_safes' => 2, 'notes' => 'ملاحظة']);

    $captured = null;
    View::composer('print.office-needs-pdf', function ($view) use (&$captured) {
        $captured = $view->getData();
    });

    $response = $this->actingAs(ndAdmin())->get(route('offices.needs.pdf', ['gov' => $office->governorate_id]))->assertOk();

    expect(substr($response->getContent(), 0, 4))->toBe('%PDF')
        ->and($captured['summary']['counts']['f_safes'])->toBe(2)
        ->and($captured['needs'])->toHaveCount(1);
});

it('exports a row per office and the summary sheet', function () {
    $office = Office::factory()->create();
    ndNeed($office, ['c_paint' => true, 'f_safes' => 2, 'd_computers' => 0]);
    $admin = ndAdmin();

    $content = Excel::raw(new OfficeNeedsExport(new OfficeNeedsQuery, $admin), ExcelFormat::XLSX);
    $path = tempnam(sys_get_temp_dir(), 'nd').'.xlsx';
    file_put_contents($path, $content);
    $book = IOFactory::load($path);

    $rows = $book->getSheet(0)->toArray();
    $paint = array_search('دهانات', $rows[0], true);
    $safes = array_search('خزينة', $rows[0], true);
    $computers = array_search('حاسب آلي', $rows[0], true);
    expect($rows[1][$paint])->toBe(__('home.nd_yes'))
        ->and($rows[1][$safes])->toEqual(2)
        ->and($rows[1][$computers])->toEqual(0);

    $summary = collect($book->getSheet(1)->toArray())->keyBy(1);
    expect($summary['خزينة'][2])->toEqual(2)
        ->and($summary['دهانات'][2])->toEqual(1);

    $book->disconnectWorksheets();
    @unlink($path);
});
