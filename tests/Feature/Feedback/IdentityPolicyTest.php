<?php

use App\Livewire\Feedback\DigitalPlatforms;
use App\Livewire\Feedback\Message;
use App\Livewire\Feedback\Rating;
use App\Livewire\Feedback\Suggestion;
use App\Models\FeedbackDigitalRating;
use App\Models\FeedbackMessage;
use App\Models\FeedbackRating;
use App\Models\Office;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * هوية كل كارت (قرار العميل 2026-12-06) — الهاتف والرقم القومي حسب النوع، و**بلا تنويه «اختياري/إجباري»**:
 * الناقص تردّه رسالة «يرجى إدخال …» وقت الإرسال وتنزل الصفحة إليها.
 *
 *   سلوك غير لائق · مشكلة · أصحاب الهمم · شكر موظف · اقتراح   هاتف + رقم قومي
 *   تقييم الخدمة                                              هاتف
 *   الخدمات الإلكترونية                                        لا هذا ولا ذاك
 */

const POLICY_NID = '29001010101234';
const POLICY_PHONE = '01012345678';

function policyRating(Office $office)
{
    return Livewire::test(Rating::class)
        ->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)
        ->set('wait_time', 'under_15')
        ->set('rating_speed', 5)->set('rating_staff', 5)->set('rating_queue', 5)
        ->set('rating_cleanliness', 5)->set('rating_clarity', 5);
}

/* ===================== بلا تنويه ===================== */

it('لا «اختياري» ولا نجمة إلزام بجوار أي خانة في أي فورم', function (string $route, array $params) {
    $this->get(route($route, $params))->assertOk()
        ->assertDontSee('(اختياري)')
        ->assertDontSee('class="req"', false)
        ->assertDontSee('<strong>مطلوب', false)
        ->assertDontSee('<strong>اختياريان', false);
})->with([
    'التقييم'            => ['feedback.rating', []],
    'الاقتراح'           => ['feedback.suggestion', ['kind' => 'office']],
    'الخدمات الإلكترونية' => ['feedback.digital', []],
    'شكر موظف'           => ['feedback.message', ['messageType' => 'thanks']],
    'مشكلة'              => ['feedback.message', ['messageType' => 'problem']],
    'سلوك غير لائق'      => ['feedback.message', ['messageType' => 'behavior']],
    'أصحاب الهمم'        => ['feedback.message', ['messageType' => 'needs']],
    'فكرة'               => ['feedback.message', ['messageType' => 'idea']],
]);

/* ===================== الخانات الظاهرة ===================== */

it('التقييم يطلب الهاتف ولا يعرض الرقم القومي', function () {
    $this->get(route('feedback.rating'))->assertSee('رقم الهاتف المحمول')->assertDontSee('الرقم القومي');
});

it('الاقتراح يعرض الهاتف والرقم القومي', function () {
    $this->get(route('feedback.suggestion', ['kind' => 'office']))->assertSee('رقم الهاتف المحمول')->assertSee('الرقم القومي');
});

it('الخدمات الإلكترونية لا تعرض هاتفاً ولا رقماً قومياً', function () {
    $this->get(route('feedback.digital'))->assertDontSee('رقم الهاتف المحمول')->assertDontSee('الرقم القومي');
});

it('السلوك غير اللائق يعرض الهاتف والرقم القومي، ويطمئن على السرّية بلا ذكر الإلزام', function () {
    $this->get(route('feedback.message', 'behavior'))->assertSee('الرقم القومي')->assertSee('رقم الهاتف المحمول')
        ->assertSee('لا يطّلع عليها إلا مدير النظام');
});

/* ===================== رسالة وقت الإرسال ===================== */

it('التقييم بلا هاتف يُردّ بـ«يرجى إدخال رقم الهاتف» ولا يحتاج رقماً قومياً', function () {
    $office = Office::factory()->public()->create();

    policyRating($office)->call('submit')
        ->assertHasErrors(['phone' => 'required'])->assertHasNoErrors('national_id')
        ->assertSee('يرجى إدخال رقم الهاتف.')
        ->assertDispatched('feedback-first-error');

    policyRating($office)->set('phone', POLICY_PHONE)->call('submit')
        ->assertHasNoErrors()->assertSet('submitted', true);
});

it('الاقتراح بلا رقم قومي يُردّ بـ«يرجى إدخال الرقم القومي»', function () {
    $office = Office::factory()->public()->create();

    Livewire::test(Suggestion::class)
        ->set('phone', POLICY_PHONE)
        ->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)
        ->set('other_suggestion', 'زيادة الشبابيك')
        ->call('submit')
        ->assertHasErrors(['national_id' => 'required'])
        ->assertSee('يرجى إدخال الرقم القومي.')
        ->assertDispatched('feedback-first-error');
});

it('المحافظة والمقر الناقصان تردّهما رسالة «يرجى اختيار …»', function () {
    Livewire::test(Rating::class)->call('submit')
        ->assertSee('يرجى اختيار المحافظة.')->assertSee('يرجى اختيار المقر.');
});

it('الرسائل النصية الإلزامية: السلوك يحتاج الهاتف والرقم القومي والاسم اختياري، وشكر الموظف يحتاج الثلاثة', function () {
    $office = Office::factory()->public()->create();
    $base = fn (string $type) => Livewire::test(Message::class, ['messageType' => $type])
        ->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)
        ->set('body', 'نص الرسالة');

    $base('behavior')->call('submit')
        ->assertHasErrors(['national_id' => 'required', 'phone' => 'required'])->assertHasNoErrors('name');

    $base('thanks')->set('employee_name', 'موظف')->call('submit')
        ->assertHasErrors(['name' => 'required', 'national_id' => 'required', 'phone' => 'required'])
        ->assertSee('يرجى إدخال الاسم.');

    $base('behavior')->set('national_id', POLICY_NID)->set('phone', POLICY_PHONE)
        ->call('submit')->assertHasNoErrors()->assertSet('submitted', true);
    expect(FeedbackMessage::sole())->national_id->toBe(POLICY_NID)->name->toBeNull();
});

/* ===================== ما لا يظهر لا يُحفظ ولو أُرسل ===================== */

it('رقم قومي يصل من المتصفح في التقييم لا يُحفظ ولا يدخل القفل', function () {
    $office = Office::factory()->public()->create();
    FeedbackRating::factory()->create(['office_id' => $office->id, 'national_id' => POLICY_NID, 'phone' => '01099999999', 'created_at' => now()->subDay()]);

    policyRating($office)->set('national_id', POLICY_NID)->set('phone', POLICY_PHONE)
        ->assertSet('gateBlocked', false)
        ->call('submit')->assertSet('submitted', true);

    expect(FeedbackRating::latest('id')->first()->national_id)->toBeNull();
});

it('هاتف ورقم قومي يصلان من المتصفح في الخدمات الإلكترونية لا يُحفظان', function () {
    $office = Office::factory()->public()->create();

    Livewire::test(DigitalPlatforms::class)
        ->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)
        ->set('phone', POLICY_PHONE)->set('national_id', POLICY_NID)
        ->set('q201', 'booked')
        ->set('q202', 'misr_digital')->set('q203', 'yes')->set('q205', 7)
        ->set('q206', 'waited')->set('q207', '15_30')->set('q211', 'yes')
        ->set('q212', ['register_no_delay'])->set('q213', 'good')
        ->call('submit')->assertHasNoErrors()->assertSet('submitted', true);

    expect(FeedbackDigitalRating::sole())->phone->toBeNull()->national_id->toBeNull();
});

it('«التقييم العام» خرج من فورم تقييم الخدمة (صار كارتاً مستقلاً) ولا يُطلب ولا يُحفظ', function () {
    $office = Office::factory()->public()->create();

    Livewire::test(Rating::class)->assertDontSee('مدى رضائك عن الخدمة بشكل عام');

    policyRating($office)->set('phone', POLICY_PHONE)->call('submit')->assertHasNoErrors()->assertSet('submitted', true);

    expect(\App\Models\FeedbackRating::sole()->overall_rating)->toBeNull();
});
