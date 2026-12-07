<?php

use App\Livewire\OfficesPortal\Landing;
use App\Livewire\Surveys\Builder;
use App\Livewire\Surveys\Fill;
use App\Models\Survey;
use App\Support\FieldVisitLink;
use App\Support\OfficeNeedsLink;
use App\Support\OfficesPortal;
use App\Support\OfficesPortalLink;
use Livewire\Livewire;

/*
 * الاستبيان العام المعلَّم «يظهر في بوابة المقرات» (طلب المستخدمة 2026-12-07): كارتٌ بعد الكارتين الثابتين، يتبع حالة
 * استبيانه (منشور عام) · رابط الرجوع للبوابة في فورمه وصفحة شكره · مفتاح الظهور في الباني للعام وحده وبعد النشر.
 */

function ptSurvey(array $attrs = []): Survey
{
    return svSurvey($attrs + [
        'title' => 'جاهزية المقرات', 'intro' => 'يُملأ أثناء الزيارة', 'status' => Survey::STATUS_PUBLISHED,
        'audience' => 'public', 'token' => Survey::newToken(), 'in_portal' => true, 'published_at' => now(),
    ], [['type' => 'text', 'label' => 'س']]);
}

function ptEnter()
{
    return Livewire::test(Landing::class, ['token' => OfficesPortalLink::token()]);
}

it('shows a card with the title, the intro and the survey link — after the two fixed cards', function () {
    $survey = ptSurvey();

    $html = ptEnter()->assertSee('جاهزية المقرات')->assertSee('يُملأ أثناء الزيارة')
        ->assertSee(route('surveys.public', $survey->token), false)->html();

    expect(strpos($html, __('home.op_card_needs')))->toBeLessThan(strpos($html, 'جاهزية المقرات'));   // بعد الكارتين
});

it('shows only a published public flagged survey with a token — never a draft, a closed, an internal or an unflagged one', function () {
    ptSurvey(['title' => 'مسودّة', 'status' => Survey::STATUS_DRAFT]);
    ptSurvey(['title' => 'مغلق', 'status' => Survey::STATUS_CLOSED]);
    ptSurvey(['title' => 'داخلي', 'audience' => 'internal']);   // بـرمزٍ عمداً: فلتر الجمهور يمنعه وحده
    ptSurvey(['title' => 'غير معلَّم', 'in_portal' => false]);
    ptSurvey(['title' => 'الظاهر']);

    expect(Survey::inPortal()->pluck('title')->all())->toBe(['الظاهر']);
    ptEnter()->assertSee('الظاهر')->assertDontSee('مسودّة')->assertDontSee('مغلق')->assertDontSee('داخلي')->assertDontSee('غير معلَّم');
});

it('orders the cards newest published first', function () {
    ptSurvey(['title' => 'الأقدم', 'published_at' => now()->subDays(3)]);
    ptSurvey(['title' => 'الأحدث', 'published_at' => now()]);

    $html = ptEnter()->html();
    expect(strpos($html, 'الأحدث'))->toBeLessThan(strpos($html, 'الأقدم'));
});

it('keeps the «no surveys» message only when neither a fixed nor a built survey is open', function () {
    $admin = \App\Models\User::factory()->create();
    OfficeNeedsLink::setActive(false, $admin);
    FieldVisitLink::setActive(false, $admin);

    ptEnter()->assertSee(__('home.op_none_title'));

    ptSurvey();
    ptEnter()->assertDontSee(__('home.op_none_title'))->assertSee('جاهزية المقرات');
});

it('hides the built cards when the portal itself is stopped — and the survey keeps working by its own link', function () {
    $survey = ptSurvey();
    OfficesPortalLink::setActive(false, \App\Models\User::factory()->create());

    ptEnter()->assertSee(__('home.op_closed_title'))->assertDontSee('جاهزية المقرات');
    Livewire::test(Fill::class, ['token' => $survey->token])->assertSee('جاهزية المقرات')->assertDontSee(__('home.op_back_to_portal'));
});

it('shows the back-to-portal link on the form and on the thanks page only for a flagged survey while the portal is open', function () {
    $flagged = ptSurvey();
    $plain = ptSurvey(['title' => 'عادي', 'in_portal' => false]);

    $form = Livewire::test(Fill::class, ['token' => $flagged->token])->assertSee(__('home.op_back_to_portal'));
    expect($form->html())->toContain(OfficesPortalLink::url());

    $question = 'answers.q'.$flagged->questions()->value('id');
    $form->set($question, 'ج')->call('submit')->assertSet('submitted', true)->assertSee(__('home.op_back_to_portal'));

    Livewire::test(Fill::class, ['token' => $plain->token])->assertDontSee(__('home.op_back_to_portal'));
});

it('toggles the portal switch in the builder for a public draft, saves it with the draft, and clears it for an internal survey', function () {
    $this->actingAs(svManager());

    Livewire::test(Builder::class)
        ->set('title', 'عام')->set('audience', 'public')->call('togglePortal')->assertSet('in_portal', true)
        ->call('addQuestion', 'text')->set('questions.0.label', 'س')->call('saveDraft')->assertHasNoErrors();
    expect(Survey::where('title', 'عام')->sole()->in_portal)->toBeTrue();

    // الداخلي: المفتاح لا يعمل، وما بقي من حالةٍ يُصفَّر عند الحفظ
    Livewire::test(Builder::class)
        ->set('title', 'داخلي')->set('audience', 'internal')->call('togglePortal')->assertSet('in_portal', false)
        ->set('in_portal', true)->call('addQuestion', 'text')->set('questions.0.label', 'س')->call('saveDraft')->assertHasNoErrors();
    expect(Survey::where('title', 'داخلي')->sole()->in_portal)->toBeFalse();
});

it('toggles the portal switch on a PUBLISHED survey immediately — read from the table, so a forged audience cannot switch an internal one on', function () {
    $this->actingAs(svManager());

    $public = ptSurvey(['in_portal' => false]);
    Livewire::test(Builder::class, ['survey' => $public])->call('togglePortal')->assertSet('in_portal', true);
    expect($public->fresh()->in_portal)->toBeTrue();
    Livewire::test(Builder::class, ['survey' => $public->fresh()])->call('togglePortal');
    expect($public->fresh()->in_portal)->toBeFalse();

    $internal = ptSurvey(['title' => 'داخلي منشور', 'audience' => 'internal', 'token' => null, 'in_portal' => false]);
    Livewire::test(Builder::class, ['survey' => $internal])->set('audience', 'public')->call('togglePortal');
    expect($internal->fresh()->in_portal)->toBeFalse();
});

it('shows the switch only for a public survey, and requires survey management', function () {
    $this->actingAs(svManager());
    expect(Livewire::test(Builder::class)->set('audience', 'public')->html())->toContain(__('home.sv_portal_title'))
        ->and(Livewire::test(Builder::class)->set('audience', 'internal')->html())->not->toContain(__('home.sv_portal_title'));

    $this->actingAs(\App\Models\User::factory()->create());
    Livewire::test(Builder::class)->assertForbidden();
});

// طلب المستخدمة: «مَن يجيب؟» و«يظهر في بوابة المقرات» تحت بعض
it('places the portal switch right under «who answers» and before «who sees the responses» — and keeps it enabled on a published survey', function () {
    $this->actingAs(svManager());

    foreach ([Livewire::test(Builder::class)->set('audience', 'public')->html(), Livewire::test(Builder::class, ['survey' => ptSurvey(['in_portal' => false])])->html()] as $html) {
        expect(strpos($html, __('home.sv_f_audience')))->toBeLessThan(strpos($html, __('home.sv_portal_title')))
            ->and(strpos($html, __('home.sv_portal_title')))->toBeLessThan(strpos($html, __('home.sv_f_roles')));
    }

    // المنشور: المجموعتان المقفولتان معطَّلتان ومفتاح البوابة حرّ (خارجهما)
    $html = Livewire::test(Builder::class, ['survey' => ptSurvey(['in_portal' => false])])->html();
    preg_match('/<button[^>]*togglePortal[^>]*>/', $html, $switch);
    $firstOpen = strpos($html, '<fieldset disabled');
    $secondOpen = strpos($html, '<fieldset disabled', $firstOpen + 1);
    $portal = strpos($html, 'togglePortal');
    expect($switch[0] ?? '')->not->toContain('disabled')
        ->and(substr_count($html, '<fieldset disabled'))->toBe(2)
        // «disabled» تُورَّث من الـfieldset لا تُكتب على الزرّ — فيُفحص أن المفتاح **بين** المجموعتين لا داخل إحداهما
        ->and(strpos($html, '</fieldset>', $firstOpen))->toBeLessThan($portal)
        ->and($portal)->toBeLessThan($secondOpen);
});
