<?php

use App\Exports\FieldVisitsExport;
use App\Livewire\FieldVisit\Form;
use App\Livewire\Offices\FieldVisits;
use App\Models\FieldVisit;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use App\Support\FieldVisitLink;
use App\Support\FieldVisitsQuery;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * البحث الميداني: فورمٌ عام برابطٍ سرّي (بلا حسابات) + شاشة الزيارات بنطاق المقرات + PDF/Excel.
 */

function fvToken(): string
{
    return FieldVisitLink::token();
}

function fvAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

function fvUser(Governorate $governorate, array $abilities = ['offices.field-visits.view']): User
{
    foreach ($abilities as $ability) {
        Permission::findOrCreate($ability, 'web');
    }
    $role = Role::findOrCreate('fv-'.uniqid(), 'web')->givePermissionTo($abilities);
    $user = tap(User::factory()->create())->assignRole($role);
    $user->governorates()->sync([$governorate->id]);

    return $user->fresh();
}

/** إجاباتٌ صحيحة كاملة للفورم */
function fvFill($component, Office $office)
{
    $component->set('name', 'أحمد محمود')
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->set('daily_transactions', '85');

    foreach (FieldVisit::CHOICES as $column => [, , $options]) {
        $component->set("choices.$column", array_key_first($options));
    }
    foreach (array_keys(FieldVisit::STAFF) as $column) {
        $component->set("staff.$column", '2');
    }

    return $component->set('texts.actions_taken', 'تم توجيه رئيس الفرع');
}

function fvVisit(Office $office, array $attrs = []): FieldVisit
{
    return FieldVisit::create($attrs + [
        'governorate_id'      => $office->governorate_id,
        'office_id'           => $office->id,
        'visited_on'          => '2026-11-20',
        'visitor_name'        => 'زائر',
        'cleanliness'         => 'good',
        'service_level'       => 'good',
    ]);
}

// ── الفورم العام ──

it('opens the form only with the current token', function () {
    $this->get('/field-visit/'.str_repeat('a', FieldVisitLink::TOKEN_LENGTH))->assertNotFound();

    $this->get(route('field-visit.form', fvToken()))
        ->assertOk()
        ->assertSee(__('home.fv_form_title'));
});

it('saves a full report and derives the governorate from the office', function () {
    $office = Office::factory()->create();

    fvFill(Livewire::test(Form::class, ['token' => fvToken()]), $office)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('submitted', true);

    $visit = FieldVisit::sole();
    expect($visit->office_id)->toBe($office->id)
        ->and($visit->governorate_id)->toBe($office->governorate_id)
        ->and($visit->staff_clerk)->toBe(2)
        // المسمّيات الثمانية (م. محمد عبده): موثق ومراجع مساحي محفوظان، و٨ × ٢ = ١٦
        ->and($visit->staff_notary)->toBe(2)
        ->and($visit->staff_survey_reviewer)->toBe(2)
        ->and($visit->staffTotal())->toBe(16)
        ->and($visit->actions_taken)->toBe('تم توجيه رئيس الفرع');
});

it('rejects an office outside the chosen governorate', function () {
    $office = Office::factory()->create();
    $other  = Office::factory()->create();

    fvFill(Livewire::test(Form::class, ['token' => fvToken()]), $office)
        ->set('office_id', $other->id)
        ->call('submit')
        ->assertHasErrors('office_id');

    expect(FieldVisit::count())->toBe(0);
});

it('rejects an answer outside the item options and a future visit date', function () {
    $office = Office::factory()->create();

    fvFill(Livewire::test(Form::class, ['token' => fvToken()]), $office)
        ->set('choices.cleanliness', 'excellent')
        ->set('visited_on', now()->addDays(3)->format('Y-m-d'))
        ->call('submit')
        ->assertHasErrors(['choices.cleanliness', 'visited_on']);

    expect(FieldVisit::count())->toBe(0);
});

it('asks item 16 (staff fit) right after the staff total numbered 15, and requires it', function () {
    $office = Office::factory()->create();

    expect(FieldVisit::CHOICES['service_level'][0])->toBe(14)
        ->and(FieldVisit::STAFF_ITEM[0])->toBe(15)
        ->and(FieldVisit::CHOICES['staffing_fit'][0])->toBe(16);

    fvFill(Livewire::test(Form::class, ['token' => fvToken()]), $office)
        ->set('choices.staffing_fit', null)
        ->call('submit')
        ->assertHasErrors('choices.staffing_fit');

    fvFill(Livewire::test(Form::class, ['token' => fvToken()]), $office)
        ->set('choices.staffing_fit', 'shortage')
        ->call('submit')
        ->assertHasNoErrors();
    expect(FieldVisit::sole()->choiceLabel('staffing_fit'))->toBe('عجز في عدد العاملين');
});

it('requires every staff count and the identity', function () {
    $office = Office::factory()->create();

    fvFill(Livewire::test(Form::class, ['token' => fvToken()]), $office)
        ->set('staff.staff_worker', '')
        ->set('name', '')
        ->call('submit')
        ->assertHasErrors(['staff.staff_worker', 'name']);
});

it('refuses to save once the link is stopped while the form is open', function () {
    $office    = Office::factory()->create();
    $component = fvFill(Livewire::test(Form::class, ['token' => fvToken()]), $office);

    FieldVisitLink::setActive(false, fvAdmin());

    $component->call('submit')->assertHasErrors('link');
    expect(FieldVisit::count())->toBe(0);

    $this->get(route('field-visit.form', fvToken()))->assertSee(__('home.fv_closed_title'));
});

it('stops the old link when the token is regenerated', function () {
    $old = fvToken();
    FieldVisitLink::regenerate(fvAdmin());

    $this->get(route('field-visit.form', $old))->assertNotFound();
});

it('drops a honeypot submission silently', function () {
    $office = Office::factory()->create();

    fvFill(Livewire::test(Form::class, ['token' => fvToken()]), $office)
        ->set('website', 'spam')
        ->call('submit')
        ->assertSet('submitted', true);

    expect(FieldVisit::count())->toBe(0);
});

it('prefills the items from the latest visit of the chosen office, whoever wrote it — not the texts, name or date', function () {
    $office = Office::factory()->create();
    fvVisit($office, ['visited_on' => '2026-11-10', 'visitor_name' => 'قديم', 'cleanliness' => 'bad']);
    fvVisit($office, ['visited_on' => '2026-11-20', 'visitor_name' => 'منى سعيد', 'cleanliness' => 'average',
        'daily_transactions' => 70, 'staff_notary' => 3, 'actions_taken' => 'نص زيارة سابقة']);

    Livewire::test(Form::class, ['token' => fvToken()])
        ->set('name', 'أحمد')
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->assertSet('choices.cleanliness', 'average')
        ->assertSet('daily_transactions', '70')
        ->assertSet('staff.staff_notary', '3')
        ->assertSet('texts', [])
        ->assertSet('name', 'أحمد')
        ->assertSet('visited_on', \App\Support\LocalTime::at(now())->format('Y-m-d'))
        ->assertSet('prefilledFrom', ['date' => '2026-11-20', 'name' => 'منى سعيد'])
        ->assertSee('منى سعيد');
});

it('starts the staff counts as the eight titles (not an empty list) so the live total follows typing', function () {
    $empty = array_fill_keys(array_keys(FieldVisit::STAFF), '');
    $office = Office::factory()->create();

    // `[]` يصل المتصفح مصفوفةً فلا يتابع الإجمالي ما يُكتب — فالمفاتيح الثمانية من البداية، وبعد مقرٍّ بلا زيارة، وبعد «تقرير لمقر آخر»
    Livewire::test(Form::class, ['token' => fvToken()])
        ->assertSet('staff', $empty)
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->assertSet('staff', $empty)
        ->call('another')
        ->assertSet('staff', $empty);
});

it('clears the prefilled answers when switching to an office never visited', function () {
    $visited = Office::factory()->create();
    $fresh   = Office::factory()->create(['governorate_id' => $visited->governorate_id]);
    fvVisit($visited, ['cleanliness' => 'bad']);

    Livewire::test(Form::class, ['token' => fvToken()])
        ->set('governorate_id', $visited->governorate_id)
        ->set('office_id', $visited->id)
        ->assertSet('choices.cleanliness', 'bad')
        ->set('office_id', $fresh->id)
        ->assertSet('choices', [])
        ->assertSet('prefilledFrom', null);
});

it('keeps the visitor and governorate for another office, clearing the answers', function () {
    $office = Office::factory()->create();

    fvFill(Livewire::test(Form::class, ['token' => fvToken()]), $office)
        ->call('submit')
        ->call('another')
        ->assertSet('submitted', false)
        ->assertSet('name', 'أحمد محمود')
        ->assertSet('governorate_id', $office->governorate_id)
        ->assertSet('office_id', null)
        ->assertSet('choices', []);
});

// ── شاشة الزيارات ──

it('shows each user the visits of their governorates only', function () {
    $mine  = Office::factory()->create(['name' => 'مكتب داخل النطاق']);
    $other = Office::factory()->create(['name' => 'مكتب خارج النطاق']);
    fvVisit($mine);
    fvVisit($other);

    $this->actingAs(fvUser($mine->governorate))->get(route('offices.field-visits'))
        ->assertOk()->assertSee('مكتب داخل النطاق')->assertDontSee('مكتب خارج النطاق');

    $this->actingAs(fvAdmin())->get(route('offices.field-visits'))
        ->assertSee('مكتب داخل النطاق')->assertSee('مكتب خارج النطاق');
});

it('opens the details row under its line, with the written texts and the items', function () {
    $office = Office::factory()->create();
    $visit  = fvVisit($office, ['actions_taken' => 'تم توجيه رئيس الفرع', 'structural' => 'unsuitable']);

    Livewire::actingAs(fvAdmin())->test(FieldVisits::class)
        ->assertDontSee('تم توجيه رئيس الفرع')
        ->call('toggle', $visit->id)
        ->assertSee('تم توجيه رئيس الفرع')
        ->assertSee(FieldVisit::STAFF['staff_survey_reviewer'])
        ->assertSee(__('home.fv_full_page'))
        ->assertSee(__('home.fv_visitor').':')
        // النص المتروك يظهر بعنوانه فارغاً لا يختفي (م. محمد عبده)
        ->assertSee(FieldVisit::TEXTS['unjustified_obstacles'])
        ->call('toggle', $visit->id)
        ->assertDontSee('تم توجيه رئيس الفرع');
});

it('forbids the screen without the permission', function () {
    $office = Office::factory()->create();
    $this->actingAs(fvUser($office->governorate, ['offices.index']))
        ->get(route('offices.field-visits'))->assertForbidden();
});

it('shows the link card to super-admin only, and guards its actions', function () {
    $office = Office::factory()->create();

    $this->actingAs(fvAdmin())->get(route('offices.field-visits'))->assertSee(FieldVisitLink::url());

    $user = fvUser($office->governorate);
    $this->actingAs($user)->get(route('offices.field-visits'))->assertDontSee(fvToken());
    Livewire::actingAs($user)->test(FieldVisits::class)->call('toggleLink')->assertForbidden();
    Livewire::actingAs($user)->test(FieldVisits::class)->set('confirmRegenerate', true)->call('regenerateLink')->assertForbidden();
});

it('does not open a visit outside the scope by its id', function () {
    $mine  = Office::factory()->create();
    $other = Office::factory()->create();
    $user  = fvUser($mine->governorate);

    $this->actingAs($user)->get(route('offices.field-visits.show', fvVisit($mine)))->assertOk();
    $this->actingAs($user)->get(route('offices.field-visits.show', fvVisit($other)))->assertForbidden();
});

it('deletes with the delete permission only, and never outside the scope', function () {
    $mine    = Office::factory()->create();
    $other   = Office::factory()->create();
    $visit   = fvVisit($mine);
    $foreign = fvVisit($other);

    Livewire::actingAs(fvUser($mine->governorate))->test(FieldVisits::class)
        ->call('confirmDelete', $visit->id)->assertForbidden();

    $deleter = fvUser($mine->governorate, ['offices.field-visits.view', 'offices.field-visits.delete']);
    Livewire::actingAs($deleter)->test(FieldVisits::class)
        ->set('showDelete', true)->set('deletingId', $foreign->id)->call('deleteRow');
    expect(FieldVisit::find($foreign->id))->not->toBeNull();

    Livewire::actingAs($deleter)->test(FieldVisits::class)
        ->call('confirmDelete', $visit->id)->call('deleteRow');
    expect(FieldVisit::find($visit->id))->toBeNull();
});

it('filters by governorate and date range, including the end day', function () {
    $a = Office::factory()->create();
    $b = Office::factory()->create();
    fvVisit($a, ['visited_on' => '2026-11-10']);
    fvVisit($a, ['visited_on' => '2026-11-20']);
    fvVisit($b, ['visited_on' => '2026-11-20']);

    $q = FieldVisitsQuery::fromInput(['gov' => (string) $a->governorate_id, 'from' => '2026-11-15', 'to' => '2026-11-20']);
    expect($q->query(fvAdmin())->count())->toBe(1);

    // التالف يُهمَل لا يُمرَّر
    expect(FieldVisitsQuery::fromInput(['gov' => '1 or 1=1', 'from' => 'x'])->query(fvAdmin())->count())->toBe(3);
});

// ── الطباعة والتصدير ──

it('prints the PDF from the same scoped query, and forbids it without the permission', function () {
    $mine  = Office::factory()->create();
    $other = Office::factory()->create();
    fvVisit($mine);
    fvVisit($other);

    $captured = null;
    View::composer('print.field-visits-pdf', function ($view) use (&$captured) {
        $captured = $view->getData();
    });

    $response = $this->actingAs(fvUser($mine->governorate))->get(route('offices.field-visits.pdf'));
    $response->assertOk();
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF')
        ->and($captured['total'])->toBe(1)
        ->and($captured['visits']->first()->office_id)->toBe($mine->id)
        ->and($captured['summary']['choices']['cleanliness'])->toBe(['good' => 1])
        // البند ١٥ في الملخّص: مجموع كل مسمّى على زيارات النطاق وحده
        ->and($captured['summary']['staff']['staff_clerk'])->toBe(0)
        // صفحة الزيارة تطبع النصوص الخمسة كلها — المتروك بعنوانه فارغاً
        ->and(view('print.field-visits-pdf', $captured)->render())->toContain(FieldVisit::TEXTS['citizen_harm']);

    $this->actingAs(fvUser($mine->governorate, ['offices.index']))
        ->get(route('offices.field-visits.pdf'))->assertForbidden();
});

it('exports the visitor by name only, and a zero count as zero', function () {
    $office = Office::factory()->create();
    fvVisit($office, ['daily_transactions' => 0]);

    $file = tempnam(sys_get_temp_dir(), 'fv').'.xlsx';
    file_put_contents($file, Excel::raw(new FieldVisitsExport(new FieldVisitsQuery, fvAdmin()), ExcelFormat::XLSX));
    $sheet = IOFactory::load($file)->getSheet(0);
    @unlink($file);

    $headings = $sheet->rangeToArray('A1:'.$sheet->getHighestColumn().'1')[0];
    $dailyCol = array_search(FieldVisit::DAILY_TRANSACTIONS[1], $headings, true);

    // لا رقم قومي ولا هاتف (طلب المستخدمة)، والصفر صفرٌ لا خانةٌ فارغة
    expect($sheet->getCell('E2')->getValue())->toBe('زائر')
        ->and($headings)->not->toContain('الرقم القومي')
        ->and($sheet->getCell([$dailyCol + 1, 2])->getValue())->toBe(0);
});
