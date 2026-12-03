<?php

use App\Livewire\FieldVisit\Form as FieldVisitForm;
use App\Livewire\OfficeNeeds\Form as NeedsForm;
use App\Livewire\Offices\FieldVisits;
use App\Livewire\Offices\OfficesPortalCard;
use App\Livewire\OfficesPortal\Landing;
use App\Models\Office;
use App\Models\User;
use App\Support\FieldVisitLink;
use App\Support\OfficeNeedsLink;
use App\Support\OfficesPortal;
use App\Support\OfficesPortalLink;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/*
 * بوابة المقرات: لينكٌ واحد بكارتَي البحث الميداني واحتياجات المقرات — كل كارت يتبع لينك استبيانه،
 * وبعد الإرسال زرٌّ للاستبيان الآخر بالاسم والمحافظة والمقر لمن دخل من البوابة وحده.
 */

function portalAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

function portalEnter()
{
    return Livewire::test(Landing::class, ['token' => OfficesPortalLink::token()]);
}

it('opens only with its own token', function () {
    $this->get(route('offices-portal', FieldVisitLink::token()))->assertNotFound();
    $this->get(route('offices-portal', OfficesPortalLink::token()))->assertOk()
        ->assertSee(__('home.op_card_field_visit'))->assertSee(__('home.op_card_needs'));
});

it('shows a card for each open survey only, and a message when none is open', function () {
    $admin = portalAdmin();

    OfficeNeedsLink::setActive(false, $admin);
    portalEnter()
        ->assertSee(FieldVisitLink::url(), false)
        ->assertDontSee(OfficeNeedsLink::url(), false)
        ->assertDontSee(__('home.op_card_needs'));

    FieldVisitLink::setActive(false, $admin);
    portalEnter()->assertSee(__('home.op_none_title'))->assertDontSee(FieldVisitLink::url(), false);
});

it('shows the closed message when the portal is stopped — and the surveys keep working by their own links', function () {
    OfficesPortalLink::setActive(false, portalAdmin());

    portalEnter()->assertSee(__('home.op_closed_title'))->assertDontSee(FieldVisitLink::url(), false);
    expect(OfficesPortal::isOpen())->toBeFalse();

    Livewire::test(FieldVisitForm::class, ['token' => FieldVisitLink::token()])->assertSee(__('home.fv_form_title'));
    Livewire::test(NeedsForm::class, ['token' => OfficeNeedsLink::token()])->assertDontSee(__('home.nd_closed_title'));
});

it('carries the name, governorate and office from the field visit to the needs survey', function () {
    $office = Office::factory()->create(['address' => 'شارع البحر']);
    portalEnter();

    Livewire::test(FieldVisitForm::class, ['token' => FieldVisitLink::token()])
        ->set('name', 'سامي')
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->set('submitted', true)
        ->assertSee(__('home.op_go_needs'))
        ->assertSee(__('home.op_back_to_portal'))
        ->call('continueToOther')
        ->assertRedirect(OfficeNeedsLink::url().'?resume=1');

    Livewire::withQueryParams(['resume' => 1])->test(NeedsForm::class, ['token' => OfficeNeedsLink::token()])
        ->assertSet('name', 'سامي')
        ->assertSet('governorate_id', $office->governorate_id)
        ->assertSet('office_id', $office->id)
        ->assertSet('address', 'شارع البحر');

    // تُقرأ مرة واحدة
    Livewire::withQueryParams(['resume' => 1])->test(NeedsForm::class, ['token' => OfficeNeedsLink::token()])
        ->assertSet('name', '')->assertSet('office_id', null);
});

it('carries back from the needs survey to the field visit', function () {
    $office = Office::factory()->create();
    portalEnter();

    Livewire::test(NeedsForm::class, ['token' => OfficeNeedsLink::token()])
        ->set('name', 'منى')
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->call('continueToOther')
        ->assertRedirect(FieldVisitLink::url().'?resume=1');

    Livewire::withQueryParams(['resume' => 1])->test(FieldVisitForm::class, ['token' => FieldVisitLink::token()])
        ->assertSet('name', 'منى')
        ->assertSet('office_id', $office->id);
});

it('keeps the carry button for whoever entered from the portal — the old link gets the back link only', function () {
    $office = Office::factory()->create();

    Livewire::test(FieldVisitForm::class, ['token' => FieldVisitLink::token()])
        ->set('name', 'سامي')
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->set('submitted', true)
        ->assertDontSee(__('home.op_go_needs'))
        ->assertSee(__('home.op_back_to_portal'))
        ->assertDontSee(OfficeNeedsLink::token(), false)
        ->call('continueToOther')
        ->assertNoRedirect();

    expect(session(OfficesPortal::SESSION_CARRY))->toBeNull();
});

it('hides the carry button when the other survey is stopped or the portal is stopped after entering', function () {
    $office = Office::factory()->create();
    $admin = portalAdmin();
    portalEnter();

    $form = fn () => Livewire::test(FieldVisitForm::class, ['token' => FieldVisitLink::token()])
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->set('submitted', true);

    OfficeNeedsLink::setActive(false, $admin);
    $form()->assertDontSee(__('home.op_go_needs'))->call('continueToOther')->assertNoRedirect();

    OfficeNeedsLink::setActive(true, $admin);
    $form()->assertSee(__('home.op_go_needs'));

    OfficesPortalLink::setActive(false, $admin);
    $form()->assertDontSee(__('home.op_go_needs'))->assertDontSee(__('home.op_back_to_portal'));
});

it('fills nothing when the survey is opened by hand — only the carry button link (resume=1) does', function () {
    $office = Office::factory()->create();
    portalEnter();
    session([OfficesPortal::SESSION_CARRY => ['to' => 'office-needs', 'name' => 'سامي', 'office_id' => $office->id]]);

    Livewire::test(NeedsForm::class, ['token' => OfficeNeedsLink::token()])
        ->assertSet('name', '')->assertSet('office_id', null);
});

it('shows the back-to-portal link at the top of both surveys — even by the old links — while the portal is open', function () {
    $portal = route('offices-portal', OfficesPortalLink::token());

    // باللينك القديم بلا دخولٍ من البوابة (قرار المستخدمة)
    Livewire::test(FieldVisitForm::class, ['token' => FieldVisitLink::token()])
        ->assertSee(__('home.op_back_to_portal'))->assertSee($portal, false);
    Livewire::test(NeedsForm::class, ['token' => OfficeNeedsLink::token()])
        ->assertSee(__('home.op_back_to_portal'))->assertSee($portal, false);

    // والاستبيان موقوف: الرابط باقٍ ليرجع إلى ما بقي مفتوحاً
    $admin = portalAdmin();
    OfficeNeedsLink::setActive(false, $admin);
    Livewire::test(NeedsForm::class, ['token' => OfficeNeedsLink::token()])
        ->assertSee(__('home.nd_closed_title'))->assertSee(__('home.op_back_to_portal'));

    // والبوابة موقوفة: لا رابط
    OfficesPortalLink::setActive(false, $admin);
    Livewire::test(FieldVisitForm::class, ['token' => FieldVisitLink::token()])->assertDontSee(__('home.op_back_to_portal'));
});

it('ignores a carry meant for the other survey', function () {
    $office = Office::factory()->create();
    portalEnter();
    session([OfficesPortal::SESSION_CARRY => ['to' => 'field-visit', 'name' => 'سامي', 'office_id' => $office->id]]);

    Livewire::withQueryParams(['resume' => 1])->test(NeedsForm::class, ['token' => OfficeNeedsLink::token()])
        ->assertSet('office_id', null);
});

it('lets the super admin alone manage the portal card, toggling each survey link from it', function () {
    $user = tap(User::factory()->create())->assignRole(Role::findOrCreate('x-'.uniqid(), 'web'));
    Livewire::actingAs($user)->test(OfficesPortalCard::class)->assertForbidden();

    $admin = portalAdmin();
    Livewire::actingAs($admin)->test(OfficesPortalCard::class)
        ->assertSee(OfficesPortalLink::url(), false)
        ->call('toggleSurvey', 'office-needs')
        ->assertDispatched('survey-links-changed')
        ->assertSee(__('home.op_survey_hidden'));
    expect(OfficeNeedsLink::isActive())->toBeFalse()
        ->and(FieldVisitLink::isActive())->toBeTrue();

    Livewire::actingAs($admin)->test(OfficesPortalCard::class)->call('toggleSurvey', 'office-needs');
    expect(OfficeNeedsLink::isActive())->toBeTrue();

    Livewire::actingAs($admin)->test(OfficesPortalCard::class)->call('toggleSurvey', 'nope')->assertNotFound();

    Livewire::actingAs($admin)->test(OfficesPortalCard::class)->call('togglePortal');
    expect(OfficesPortalLink::isActive())->toBeFalse()
        ->and(FieldVisitLink::isActive())->toBeTrue()
        ->and(OfficeNeedsLink::isActive())->toBeTrue();
});

it('stops the old portal link when it is regenerated', function () {
    $old = OfficesPortalLink::token();

    Livewire::actingAs(portalAdmin())->test(OfficesPortalCard::class)
        ->set('confirmRegenerate', true)->call('regeneratePortal');

    $this->get(route('offices-portal', $old))->assertNotFound();
});

it('shows the portal card on the field visits screen for the super admin', function () {
    Livewire::actingAs(portalAdmin())->test(FieldVisits::class)
        ->assertSeeLivewire(OfficesPortalCard::class);
});
