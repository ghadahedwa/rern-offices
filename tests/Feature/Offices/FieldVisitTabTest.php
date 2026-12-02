<?php

use App\Livewire\FieldVisit\Form;
use App\Livewire\Offices\Create;
use App\Livewire\Offices\Show;
use App\Models\FieldVisit;
use App\Models\Governorate;
use App\Models\Office;
use App\Support\FieldVisitLink;
use Livewire\Livewire;

/*
 * «الزيارة الميدانية» في صفحة المقر (2026-12-02): تابٌ رابع للقراءة في العرض، وخطوةٌ رابعة في فورم المقر
 * لمن يعدّله في نطاقه — تعمل والرابط موقوف، والزيارة واحدة للمقر، والخطوة التي لم تتغيّر لا تُحفظ.
 * الدوال المساعدة (fvAdmin · fvUser · fvFill · fvVisit · fvToken) في FieldVisitsTest.
 */

function fvStepUrl(Office $office): string
{
    return route('offices.edit', ['office' => $office->id, 'step' => Create::STEP_FIELD_VISIT]);
}

/** الفورم على خطوة الزيارة */
function fvWizard($user, Office $office)
{
    return Livewire::actingAs($user)->withQueryParams(['step' => Create::STEP_FIELD_VISIT])
        ->test(Create::class, ['office' => $office]);
}

function fvStepFill($component)
{
    $component->set('visit.daily_transactions', '40');
    foreach (FieldVisit::CHOICES as $column => [, , $options]) {
        $component->set("visit.choices.$column", array_key_last($options));
    }
    foreach (array_keys(FieldVisit::STAFF) as $column) {
        $component->set("visit.staff.$column", '1');
    }

    return $component;
}

it('shows the visit in the office tab with who last edited it and from where', function () {
    $office = Office::factory()->create();
    fvVisit($office, ['visitor_name' => 'أحمد محمود', 'actions_taken' => 'نص الإجراء']);

    Livewire::actingAs(fvAdmin())->test(Show::class, ['office' => $office])
        ->set('activeTab', 'field-visit')
        ->assertSee('أحمد محمود')
        ->assertSee('نص الإجراء')
        ->assertSee(__('home.fv_via_link'))
        ->assertSee(fvStepUrl($office));
});

it('says the office was not visited, and links the step for its editor only', function () {
    $office = Office::factory()->create();

    Livewire::actingAs(fvAdmin())->test(Show::class, ['office' => $office])
        ->set('activeTab', 'field-visit')
        ->assertSee(__('home.fv_not_visited'))
        ->assertSee(fvStepUrl($office));

    // يرى المقر ولا يعدّله — لا رابط
    Livewire::actingAs(fvUser($office->governorate, ['offices.view']))->test(Show::class, ['office' => $office])
        ->set('activeTab', 'field-visit')
        ->assertSee(__('home.fv_not_visited'))
        ->assertDontSee(fvStepUrl($office));
});

it('adds the step to the office form for its editor in scope only', function () {
    $office = Office::factory()->create();

    $editor = fvWizard(fvUser($office->governorate, ['offices.edit']), $office)
        ->assertSet('step', Create::STEP_FIELD_VISIT);
    // الخانات مربوطة بحالة الزيارة — كل بندٍ منسدلة، والقوة والنصوص
    foreach (array_keys(FieldVisit::CHOICES) as $column) {
        $editor->assertSeeHtml('wire:model="visit.choices.'.$column.'"');
    }
    $editor->assertSeeHtml('wire:model="visit.staff.staff_notary"')
        ->assertSeeHtml('wire:model="visit.texts.development_proposals"')
        ->assertSeeHtml('wire:model="visit.daily_transactions"');
    expect($editor->instance()->steps())->toHaveKey(Create::STEP_FIELD_VISIT);

    // مقرٌّ جديد لم يُحفظ بعد: لا خطوة
    $creator = Livewire::actingAs(fvUser($office->governorate, ['offices.create', 'offices.edit']))->test(Create::class);
    expect($creator->instance()->steps())->not->toHaveKey(Create::STEP_FIELD_VISIT);

    // خارج النطاق: الفورم نفسه ٤٠٣
    $this->actingAs(fvUser(Governorate::factory()->create(), ['offices.edit']))->get(fvStepUrl($office))->assertForbidden();
});

it('saves the visit on leaving the step — even with the link stopped', function () {
    FieldVisitLink::setActive(false, fvAdmin());
    $office = Office::factory()->create();
    $user   = fvUser($office->governorate, ['offices.edit']);

    fvStepFill(fvWizard($user, $office))
        ->assertSet('visit.name', $user->name)
        ->call('prevStep')
        ->assertHasNoErrors()
        ->assertSet('step', Create::STEP_MEDIA);

    $visit = FieldVisit::sole();
    expect($visit->office_id)->toBe($office->id)
        ->and($visit->governorate_id)->toBe($office->governorate_id)
        ->and($visit->visitor_name)->toBe($user->name)
        ->and($visit->updated_via)->toBe('app')
        ->and($visit->updated_by)->toBe($user->id);
});

it('saves with the final save button too', function () {
    $office = Office::factory()->create();

    fvStepFill(fvWizard(fvAdmin(), $office))->call('save')->assertHasNoErrors();

    expect(FieldVisit::count())->toBe(1);
});

it('leaves an untouched step without saving or errors', function () {
    $office = Office::factory()->create();
    $user   = fvUser($office->governorate, ['offices.edit']);

    // بلا زيارة: لا زيارة تُنشأ ولا خطأ يحبس في الخطوة
    fvWizard($user, $office)->call('prevStep')->assertHasNoErrors()->assertSet('step', Create::STEP_MEDIA);
    expect(FieldVisit::count())->toBe(0);

    // بزيارةٍ من الرابط: لا يُكتب «آخر تعديل» باسم مَن فتحها ولم يغيّر
    fvVisit($office);
    fvWizard($user, $office)->call('save')->assertHasNoErrors();
    expect(FieldVisit::sole()->updated_via)->toBe('link');
});

it('requires completing the items once filling starts', function () {
    $office = Office::factory()->create();

    fvWizard(fvAdmin(), $office)
        ->set('visit.choices.structural', 'suitable')
        ->call('prevStep')
        ->assertHasErrors(['visit.choices.cleanliness', 'visit.daily_transactions', 'visit.staff.staff_notary'])
        ->assertSet('step', Create::STEP_FIELD_VISIT);

    expect(FieldVisit::count())->toBe(0);
});

it('edits the single visit loaded with its values, and the link edits it back', function () {
    $office = Office::factory()->create();
    fvVisit($office, ['visited_on' => '2026-11-20', 'visitor_name' => 'أحمد محمود', 'development_proposals' => 'نص قديم', 'daily_transactions' => 70]);

    // القائم بالزيارة كما حُفظ لا اسم مَن فتح الفورم، وسطر الزيارة المحفوظة فوق الخطوة
    $component = fvWizard(fvUser($office->governorate, ['offices.edit']), $office)
        ->assertSet('visit.name', 'أحمد محمود')
        ->assertSee(__('home.fv_last_update'))
        ->assertSee(__('home.fv_via_link'))
        ->assertSet('visit.visited_on', '2026-11-20')
        ->assertSet('visit.texts.development_proposals', 'نص قديم')
        ->assertSet('visit.daily_transactions', '70');

    fvStepFill($component)->set('visit.texts.development_proposals', 'نص جديد')->call('save')->assertHasNoErrors();

    expect(FieldVisit::count())->toBe(1)
        ->and(FieldVisit::sole()->development_proposals)->toBe('نص جديد')
        ->and(FieldVisit::sole()->updated_via)->toBe('app');

    // ومن الرابط بعده: يعدّل الزيارة نفسها ويصير «من الرابط»
    fvFill(Livewire::test(Form::class, ['token' => fvToken()]), $office)->call('submit')->assertHasNoErrors();

    expect(FieldVisit::count())->toBe(1)
        ->and(FieldVisit::sole()->updated_via)->toBe('link')
        ->and(FieldVisit::sole()->updated_by)->toBeNull();
});

it('re-checks the scope on save — governorate removed while the form is open', function () {
    $office = Office::factory()->create();
    $user   = fvUser($office->governorate, ['offices.edit']);

    $component = fvStepFill(fvWizard($user, $office));
    $user->governorates()->sync([]);
    $user->refresh();

    $component->call('save')->assertForbidden();
    expect(FieldVisit::count())->toBe(0);
});

it('filters the offices list to the field-visited ones', function () {
    $visited = Office::factory()->create(['name' => 'مقر تمت زيارته']);
    $other   = Office::factory()->create(['name' => 'مقر لم يزر', 'governorate_id' => $visited->governorate_id]);
    fvVisit($visited);

    Livewire::actingAs(fvAdmin())->withQueryParams(['fv' => 1])->test(\App\Livewire\Offices\Index::class)
        ->assertSet('field_visited', true)
        ->assertSee('مقر تمت زيارته')
        ->assertDontSee('مقر لم يزر')
        ->set('field_visited', false)
        ->assertSee('مقر لم يزر');
});
