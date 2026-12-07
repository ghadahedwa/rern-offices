<?php

use App\Livewire\Surveys\Fill;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\Survey;
use App\Models\SurveyAnswer;
use App\Models\SurveyResponse;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * منشئ الاستبيانات — التعبئة: فتح الرابط بحالته · حفظ الإجابات بأعمدة أنواعها · القائمة البيضاء للخيارات ·
 * «مرة لكل مقر» يعدّل · «مرة لكل جهاز» يحجب · الإغلاق أثناء التعبئة · المعاينة لا تحفظ · نطاق المقرات الداخلي.
 */

/** استبيانٌ منشور عام بأسئلة الأنواع كلها تقريباً */
function sfSurvey(array $attrs = []): Survey
{
    $survey = svSurvey($attrs + ['status' => Survey::STATUS_PUBLISHED, 'audience' => 'public', 'token' => Survey::newToken()], [
        ['type' => 'section', 'label' => 'البيانات'],
        ['type' => 'text', 'label' => 'الاسم', 'required' => true],
        svChoice() + ['required' => true],
        svChoice('المتوفر', 'multi'),
        ['type' => 'stars', 'label' => 'سهولة الحركة'],
        ['type' => 'scale', 'label' => 'الرضا'],
        ['type' => 'number', 'label' => 'عدد الموظفين', 'settings' => ['min' => 0, 'max' => 500]],
    ]);

    return $survey;
}

/** معرّف السؤال بنصّه */
function sfQ(Survey $survey, string $label): string
{
    return 'q'.$survey->questions()->where('label', $label)->value('id');
}

function sfFill(Survey $survey)
{
    return Livewire::test(Fill::class, ['token' => $survey->token])
        ->set('answers.'.sfQ($survey, 'الاسم'), 'منى')
        ->set('answers.'.sfQ($survey, 'هل يوجد منحدر؟'), 'o1');
}

it('opens the public link only for a published or closed public survey', function () {
    $survey = sfSurvey();
    $this->get(route('surveys.public', $survey->token))->assertOk()->assertSee('هل يوجد منحدر؟');

    $survey->update(['status' => Survey::STATUS_CLOSED]);
    $this->get(route('surveys.public', $survey->token))->assertOk()->assertSee(__('home.sv_fill_closed_title'));

    $survey->update(['status' => Survey::STATUS_DRAFT]);
    $this->get(route('surveys.public', $survey->token))->assertNotFound();

    $this->get('/s/'.str_repeat('a', Survey::TOKEN_LENGTH))->assertNotFound();
});

it('saves the answers in the column of their type — a multi choice is one row per option, and zero counts', function () {
    $survey = sfSurvey();

    sfFill($survey)
        ->set('answers.'.sfQ($survey, 'المتوفر'), ['o1', 'o2'])
        ->set('answers.'.sfQ($survey, 'سهولة الحركة'), 4)
        ->set('answers.'.sfQ($survey, 'الرضا'), '0')
        ->set('answers.'.sfQ($survey, 'عدد الموظفين'), '١٢')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('submitted', true);

    $response = SurveyResponse::sole();
    $value = fn (string $label, string $column) => SurveyAnswer::where('response_id', $response->id)
        ->where('question_id', (int) substr(sfQ($survey, $label), 1))->pluck($column)->all();
    // الأرقام تُقارن قيماً لا نصّاً — sqlite يكتب «4» وMySQL «4.00»
    $number = fn (string $label) => array_map('floatval', $value($label, 'value_number'));

    expect($value('الاسم', 'value_text'))->toBe(['منى'])
        ->and($value('هل يوجد منحدر؟', 'value_text'))->toBe(['o1'])
        ->and($value('المتوفر', 'value_text'))->toBe(['o1', 'o2'])
        ->and($number('سهولة الحركة'))->toBe([4.0])
        ->and($number('الرضا'))->toBe([0.0])
        ->and($number('عدد الموظفين'))->toBe([12.0])
        ->and($response->device_token)->not->toBeNull()
        ->and($response->user_id)->toBeNull();
});

it('requires the required questions and does not save', function () {
    $survey = sfSurvey();

    Livewire::test(Fill::class, ['token' => $survey->token])
        ->call('submit')
        ->assertHasErrors(['answers.'.sfQ($survey, 'الاسم'), 'answers.'.sfQ($survey, 'هل يوجد منحدر؟')]);

    expect(SurveyResponse::count())->toBe(0);
});

it('rejects an option key that is not in the question — single and multi', function () {
    $survey = sfSurvey();

    sfFill($survey)->set('answers.'.sfQ($survey, 'هل يوجد منحدر؟'), 'o9')->call('submit')
        ->assertHasErrors('answers.'.sfQ($survey, 'هل يوجد منحدر؟'));
    sfFill($survey)->set('answers.'.sfQ($survey, 'المتوفر'), ['o1', 'x'])->call('submit')
        ->assertHasErrors('answers.'.sfQ($survey, 'المتوفر').'.1');
    sfFill($survey)->set('answers.'.sfQ($survey, 'عدد الموظفين'), '900')->call('submit')
        ->assertHasErrors('answers.'.sfQ($survey, 'عدد الموظفين'));

    expect(SurveyResponse::count())->toBe(0);
});

it('refuses a submission when the survey was closed while the form was open', function () {
    $survey = sfSurvey();
    $component = sfFill($survey);

    $survey->update(['status' => Survey::STATUS_CLOSED]);
    $component->call('submit')->assertHasErrors('form')->assertSet('submitted', false);

    expect(SurveyResponse::count())->toBe(0);
});

it('ignores a bot that fills the honeypot', function () {
    $survey = sfSurvey();
    sfFill($survey)->set('website', 'spam')->call('submit')->assertSet('submitted', true);

    expect(SurveyResponse::count())->toBe(0);
});

it('blocks a second response from the same device when the survey is once per device', function () {
    $survey = sfSurvey(['dedupe' => Survey::DEDUPE_DEVICE]);
    $token = str_repeat('ab', 16);
    $this->withCookie(\App\Support\FeedbackDevice::COOKIE, $token);
    request()->cookies->set(\App\Support\FeedbackDevice::COOKIE, $token);

    sfFill($survey)->call('submit')->assertHasNoErrors();
    sfFill($survey)->call('submit')->assertHasErrors('form');

    expect(SurveyResponse::count())->toBe(1);
});

it('keeps one response per office: choosing the office loads it and the submission edits it', function () {
    $office = Office::factory()->create();
    $survey = sfSurvey(['dedupe' => Survey::DEDUPE_OFFICE]);

    sfFill($survey)
        ->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)
        ->set('answers.'.sfQ($survey, 'المتوفر'), ['o1'])
        ->call('submit')->assertHasNoErrors();

    $again = Livewire::test(Fill::class, ['token' => $survey->token])
        ->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)
        ->assertSet('answers.'.sfQ($survey, 'الاسم'), 'منى')
        ->assertSet('answers.'.sfQ($survey, 'المتوفر'), ['o1'])
        ->assertNotSet('prefilledOn', null);

    $again->set('answers.'.sfQ($survey, 'الاسم'), 'سارة')->set('answers.'.sfQ($survey, 'المتوفر'), [])->call('submit')->assertHasNoErrors();

    $response = SurveyResponse::sole();
    expect($response->office_key)->toBe($office->id)
        ->and($response->governorate_id)->toBe($office->governorate_id)
        ->and($response->answers()->where('question_id', (int) substr(sfQ($survey, 'الاسم'), 1))->value('value_text'))->toBe('سارة')
        ->and($response->answers()->where('question_id', (int) substr(sfQ($survey, 'المتوفر'), 1))->count())->toBe(0);
});

it('lets the same office answer many times when the survey is not once per office', function () {
    $office = Office::factory()->create();
    $survey = sfSurvey(['asks_office' => true]);

    foreach ([1, 2] as $_) {
        sfFill($survey)->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)->call('submit')->assertHasNoErrors();
    }

    expect(SurveyResponse::where('office_id', $office->id)->count())->toBe(2)
        ->and(SurveyResponse::whereNotNull('office_key')->count())->toBe(0);
});

it('rejects an office outside the chosen governorate', function () {
    $office = Office::factory()->create();
    $other = Governorate::factory()->create();
    $survey = sfSurvey(['dedupe' => Survey::DEDUPE_OFFICE]);

    sfFill($survey)->set('governorate_id', $other->id)->set('office_id', $office->id)->call('submit')
        ->assertHasErrors('office_id');

    expect(SurveyResponse::count())->toBe(0);
});

// ── الداخلي والمعاينة ──

it('internal survey: any logged-in user fills it, offices limited to their governorates', function () {
    $mine = Office::factory()->create();
    $foreign = Office::factory()->create();
    $user = User::factory()->create();
    $user->governorates()->sync([$mine->governorate_id]);
    $survey = sfSurvey(['audience' => 'internal', 'token' => null, 'dedupe' => Survey::DEDUPE_OFFICE]);
    $this->actingAs($user);

    $this->get(route('surveys.fill', $survey))->assertOk();

    Livewire::test(Fill::class, ['survey' => $survey])
        ->set('answers.'.sfQ($survey, 'الاسم'), 'منى')->set('answers.'.sfQ($survey, 'هل يوجد منحدر؟'), 'o1')
        ->set('governorate_id', $foreign->governorate_id)->set('office_id', $foreign->id)
        ->call('submit')->assertHasErrors('office_id');

    Livewire::test(Fill::class, ['survey' => $survey])
        ->set('answers.'.sfQ($survey, 'الاسم'), 'منى')->set('answers.'.sfQ($survey, 'هل يوجد منحدر؟'), 'o1')
        ->set('governorate_id', $mine->governorate_id)->set('office_id', $mine->id)
        ->call('submit')->assertHasNoErrors();

    expect(SurveyResponse::sole()->user_id)->toBe($user->id);
});

it('previews a draft for the manager without saving — and hides it from others', function () {
    $survey = sfSurvey(['status' => Survey::STATUS_DRAFT]);

    $this->actingAs(User::factory()->create())->get(route('surveys.fill', $survey))->assertNotFound();

    $this->actingAs(svManager());
    $this->get(route('surveys.fill', $survey))->assertOk()->assertSee(__('home.sv_fill_preview_note'));

    Livewire::test(Fill::class, ['survey' => $survey])
        ->set('answers.'.sfQ($survey, 'الاسم'), 'منى')->set('answers.'.sfQ($survey, 'هل يوجد منحدر؟'), 'o1')
        ->call('submit')->assertHasNoErrors()->assertSet('submitted', true);

    expect(SurveyResponse::count())->toBe(0);
});

it('does not open a public survey through the internal route for a non-manager', function () {
    $survey = sfSurvey();
    $this->actingAs(User::factory()->create())->get(route('surveys.fill', $survey))->assertNotFound();
});

// ── الرقم المتروك فارغاً = صفر (قرار المستخدمة 2026-12-07) ──

it('saves an empty number as zero — even a legacy question marked required — while text stays required', function () {
    $survey = sfSurvey();
    $survey->questions()->where('label', 'عدد الموظفين')->update(['required' => true]);   // قديمٌ معلَّم إجبارياً

    sfFill($survey)->set('answers.'.sfQ($survey, 'عدد الموظفين'), '')->call('submit')
        ->assertHasNoErrors()->assertSet('submitted', true);

    $row = SurveyAnswer::where('question_id', (int) substr(sfQ($survey, 'عدد الموظفين'), 1))->sole();
    expect((float) $row->value_number)->toBe(0.0);

    // الإلزام باقٍ لغير الرقم
    Livewire::test(Fill::class, ['token' => $survey->token])->call('submit')
        ->assertHasErrors('answers.'.sfQ($survey, 'الاسم'));
});

it('does not let the builder mark a number question required, and forces it off when saving', function () {
    $this->actingAs(svManager());

    \Livewire\Livewire::test(\App\Livewire\Surveys\Builder::class)
        ->set('title', 'أعداد')
        ->call('addQuestion', 'number')->set('questions.0.label', 'عدد الأجهزة')->set('questions.0.required', true)
        ->call('saveDraft')->assertHasNoErrors();

    expect(Survey::where('title', 'أعداد')->sole()->questions()->sole()->required)->toBeFalse();
});
