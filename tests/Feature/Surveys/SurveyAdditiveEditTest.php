<?php

use App\Livewire\Surveys\Builder;
use App\Models\Survey;
use App\Models\SurveyAnswer;
use App\Models\SurveyQuestion;
use App\Models\SurveyResponse;
use Livewire\Livewire;

/*
 * تعديل الاستبيان المنشور بالإضافة (طلب المستخدمة 2026-12-07: «اللي عايزة أضيفه مش أشيله»):
 * القاعدة بالسؤال — ما عليه إجابات يقبل ترتيباً وخياراً جديداً فقط، وما لا إجابة عليه حرٌّ كالمسودّة،
 * والإعدادات مقفولة. وتُطبَّق في الحفظ من الجدول لا من المتصفح.
 */

/** منشورٌ بسؤالٍ مُجاب (اختيار واحد) وسؤالٍ مُجاب (نص) وسؤالٍ بلا إجابة (نص طويل) ورد واحد */
function aeSurvey(string $status = Survey::STATUS_PUBLISHED): Survey
{
    $survey = svSurvey(['title' => 'منشور', 'status' => $status, 'asks_office' => false, 'dedupe' => 'none'], [
        svChoice('هل يوجد منحدر؟'),
        ['type' => 'text', 'label' => 'ملاحظة'],
        ['type' => 'textarea', 'label' => 'بلا إجابة'],
    ]);
    $response = SurveyResponse::create(['survey_id' => $survey->id]);
    foreach (['هل يوجد منحدر؟' => 'o1', 'ملاحظة' => 'نص'] as $label => $value) {
        $response->answers()->create(['question_id' => $survey->questions()->where('label', $label)->value('id'), 'value_text' => $value]);
    }

    return $survey;
}

function aeQ(Survey $survey, string $label): SurveyQuestion
{
    return $survey->questions()->where('label', $label)->firstOrFail();
}

it('adds a new question and a new option to a published survey — old answers stay untouched', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();
    $answersBefore = SurveyAnswer::count();

    Livewire::test(Builder::class, ['survey' => $survey])
        ->call('addQuestion', 'stars')->set('questions.3.label', 'تقييم جديد')
        ->call('addOption', 'q1')->set('questions.0.options.2.label', 'يوجد جزئياً')
        ->call('saveChanges')->assertHasNoErrors();

    $survey->refresh();
    expect($survey->questions()->count())->toBe(4)
        ->and(aeQ($survey, 'تقييم جديد')->type)->toBe('stars')
        ->and(aeQ($survey, 'هل يوجد منحدر؟')->options)->toBe([
            ['key' => 'o1', 'label' => 'يوجد'], ['key' => 'o2', 'label' => 'لا يوجد'], ['key' => 'o3', 'label' => 'يوجد جزئياً'],
        ])
        ->and(SurveyAnswer::count())->toBe($answersBefore)
        ->and(SurveyResponse::count())->toBe(1)
        ->and($survey->isPublished())->toBeTrue();
});

it('ignores edits to an answered question — label, help, required, type, removed saved option — keeping the saved values', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();
    $original = aeQ($survey, 'هل يوجد منحدر؟');

    Livewire::test(Builder::class, ['survey' => $survey])
        ->set('questions.0.label', 'نصٌّ آخر')->set('questions.0.help', 'شرح')->set('questions.0.required', true)
        ->set('questions.0.type', 'text')
        ->set('questions.0.options', [['key' => 'o1', 'label' => 'غُيّر'], ['key' => 'o9', 'label' => 'جديد']])   // حُذف o2 وغُيّر o1
        ->call('saveChanges')->assertHasNoErrors();

    $fresh = $original->fresh();
    expect($fresh->label)->toBe('هل يوجد منحدر؟')->and($fresh->help)->toBeNull()->and($fresh->required)->toBeFalse()
        ->and($fresh->type)->toBe('single')
        ->and($fresh->options)->toBe([['key' => 'o1', 'label' => 'يوجد'], ['key' => 'o2', 'label' => 'لا يوجد'], ['key' => 'o9', 'label' => 'جديد']]);
});

it('never deletes an answered question — even when a forged call omits it — but deletes an unanswered one', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();
    $unanswered = aeQ($survey, 'بلا إجابة');

    // نداءٌ مدسوس: القائمة المرسَلة بلا السؤالين المُجابين
    Livewire::test(Builder::class, ['survey' => $survey])
        ->set('questions', [['uid' => 'q9', 'id' => null, 'type' => 'text', 'label' => 'جديد', 'help' => '', 'required' => false, 'options' => [], 'min' => '', 'max' => '']])
        ->call('saveChanges')->assertHasNoErrors();

    $labels = $survey->questions()->pluck('label')->all();
    expect($labels)->toContain('هل يوجد منحدر؟')->toContain('ملاحظة')->toContain('جديد')
        ->and(SurveyQuestion::find($unanswered->id))->toBeNull()                // غير المُجاب حُذف
        ->and(SurveyAnswer::count())->toBe(2);
});

it('lets an unanswered question be edited and removed from the screen, but refuses removing an answered one', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();

    $component = Livewire::test(Builder::class, ['survey' => $survey])
        ->call('removeQuestion', 'q1')                                         // مُجاب: يبقى
        ->assertCount('questions', 3)
        ->set('questions.2.label', 'بلا إجابة — مُعدَّل')
        ->call('saveChanges');

    expect(aeQ($survey, 'بلا إجابة — مُعدَّل')->exists)->toBeTrue();

    $component->call('removeQuestion', 'q6')->assertCount('questions', 2)->call('saveChanges');
    expect($survey->questions()->count())->toBe(2);
});

it('removes a just-added option but refuses a saved one in an answered question', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();

    Livewire::test(Builder::class, ['survey' => $survey])
        ->call('removeOption', 'q1', 1)                                        // o2 محفوظ وسؤاله مُجاب: يبقى
        ->assertCount('questions.0.options', 2)
        ->call('addOption', 'q1')->assertCount('questions.0.options', 3)
        ->call('removeOption', 'q1', 2)                                        // المضاف حديثاً: يُحذف
        ->assertCount('questions.0.options', 2);
});

it('reorders questions after publishing — answered ones included — and keeps the answers attached to the right question', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();
    $first = aeQ($survey, 'هل يوجد منحدر؟');

    Livewire::test(Builder::class, ['survey' => $survey])->call('move', 'q1', 1)->call('saveChanges')->assertHasNoErrors();

    $order = $survey->questions()->pluck('label')->all();
    expect($order[0])->toBe('ملاحظة')->and($order[1])->toBe('هل يوجد منحدر؟')
        ->and(SurveyAnswer::where('question_id', $first->id)->value('value_text'))->toBe('o1');
});

it('does not touch the settings or the status when saving changes — a forged title or dedupe is ignored', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();

    Livewire::test(Builder::class, ['survey' => $survey])
        ->set('title', 'عنوانٌ مدسوس')->set('dedupe', 'device')->set('asks_name', true)
        ->call('saveChanges')->assertOk()->assertHasNoErrors();

    $survey->refresh();
    expect($survey->title)->toBe('منشور')->and($survey->dedupe)->toBe('none')->and($survey->asks_name)->toBeFalse()
        ->and($survey->isPublished())->toBeTrue();
});

it('accepts additions on a closed survey too, and refuses saveChanges on a draft', function () {
    $this->actingAs(svManager());
    $closed = aeSurvey(Survey::STATUS_CLOSED);

    Livewire::test(Builder::class, ['survey' => $closed])
        ->call('addQuestion', 'text')->set('questions.3.label', 'بعد الإغلاق')->call('saveChanges')->assertHasNoErrors();
    expect(aeQ($closed, 'بعد الإغلاق')->exists)->toBeTrue()->and($closed->fresh()->isClosed())->toBeTrue();

    $draft = svSurvey(['title' => 'مسودّة'], [['type' => 'text', 'label' => 'س']]);
    Livewire::test(Builder::class, ['survey' => $draft])->call('saveChanges')->assertForbidden();
});

it('shows the lock only on answered questions and offers the save button on a published survey', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();

    $html = Livewire::test(Builder::class, ['survey' => $survey])->html();
    expect(substr_count($html, '🔒 '.__('home.sv_q_has_answers')))->toBe(2)     // السؤالان المُجابان فقط
        ->and($html)->toContain(__('home.sv_save_changes'))->toContain(__('home.sv_additive_note'))
        ->and($html)->not->toContain(__('home.sv_save_draft'));
});

it('shows the new question in the fill form and leaves it empty in old responses', function () {
    $survey = aeSurvey();
    $survey->update(['audience' => 'public', 'token' => Survey::newToken()]);
    $this->actingAs(svManager());
    Livewire::test(Builder::class, ['survey' => $survey])->call('addQuestion', 'text')->set('questions.3.label', 'سؤالٌ لاحق')->call('saveChanges');

    $this->get(route('surveys.public', $survey->token))->assertSee('سؤالٌ لاحق');
    $old = SurveyResponse::sole();
    expect($old->answers()->where('question_id', aeQ($survey, 'سؤالٌ لاحق')->id)->count())->toBe(0);
});
