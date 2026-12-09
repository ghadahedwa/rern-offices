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

it('lets an answered question change label, help and option names — but not type, required or saved option keys', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();
    $original = aeQ($survey, 'هل يوجد منحدر؟');

    Livewire::test(Builder::class, ['survey' => $survey])
        ->set('questions.0.label', 'نصٌّ آخر')->set('questions.0.help', 'شرح')->set('questions.0.required', true)
        ->set('questions.0.type', 'text')
        ->set('questions.0.options', [['key' => 'o1', 'label' => 'غُيّر'], ['key' => 'o9', 'label' => 'جديد']])   // حُذف o2 وغُيّر o1
        ->call('saveChanges')->assertHasNoErrors();

    $fresh = $original->fresh();
    expect($fresh->label)->toBe('نصٌّ آخر')->and($fresh->help)->toBe('شرح')                  // العنوان والشرح يتغيّران
        ->and($fresh->required)->toBeFalse()->and($fresh->type)->toBe('single')               // النوع والإجبارية لا
        ->and($fresh->options)->toBe([['key' => 'o1', 'label' => 'غُيّر'], ['key' => 'o2', 'label' => 'لا يوجد'], ['key' => 'o9', 'label' => 'جديد']]);
    // الإجابة تحفظ المفتاح فتبقى على الخيار نفسه بمسمّاه الجديد
    expect(SurveyAnswer::where('question_id', $original->id)->value('value_text'))->toBe('o1');
});

it('duplicates a question with type and options but an empty label and help, opened for editing', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();
    aeQ($survey, 'هل يوجد منحدر؟')->update(['help' => 'شرح السؤال']);

    $component = Livewire::test(Builder::class, ['survey' => $survey->fresh()])
        ->call('duplicateQuestion', 'q1')->assertCount('questions', 4);

    $copy = $component->get('questions')[1];
    expect($copy['label'])->toBe('')->and($copy['help'])->toBe('')->and($copy['id'])->toBeNull()
        ->and($copy['type'])->toBe('single')->and($copy['options'])->toHaveCount(2);
    $component->assertSet('editing', $copy['uid']);
});

it('refuses to save when a copied question is left without a label — blank or spaces only', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();

    foreach (['', '   '] as $blank) {
        Livewire::test(Builder::class, ['survey' => $survey->fresh()])
            ->call('duplicateQuestion', 'q1')
            ->set('questions.1.label', $blank)
            ->call('saveChanges')
            ->assertHasErrors(['questions.1.label'])
            ->assertSet('editing', fn ($uid) => $uid !== null);             // يفتح السؤال الناقص
        expect($survey->questions()->count())->toBe(3);                      // لم يُحفظ شيء
    }
});

it('refuses saving a draft and publishing while any question has no label', function () {
    $this->actingAs(svManager());

    $component = Livewire::test(Builder::class)
        ->set('title', 'استبيان')
        ->call('addQuestion', 'text')->set('questions.0.label', 'سؤال مكتوب')
        ->call('addQuestion', 'text');                                        // بلا عنوان

    $component->call('saveDraft')->assertHasErrors(['questions.1.label']);
    expect(Survey::count())->toBe(0);

    $component->call('publish')->assertHasErrors(['questions.1.label']);
    expect(Survey::count())->toBe(0);

    // عدة أسئلة بلا عنوان: الخطأ على كلٍّ منها، والتنبيه يسمّيها كلها
    $component->call('addQuestion', 'text')->call('addQuestion', 'text')
        ->call('saveDraft')->assertHasErrors(['questions.1.label', 'questions.2.label', 'questions.3.label'])
        ->assertDispatched('toast-show', fn ($name, $params) => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), '2، 3، 4'));
    $component->call('removeQuestion', $component->get('questions')[3]['uid'])->call('removeQuestion', $component->get('questions')[2]['uid']);

    $component->set('questions.1.label', 'سؤال ثانٍ')->call('saveDraft')->assertHasNoErrors();
    expect(Survey::sole()->questions()->count())->toBe(2);
});

it('refuses «done» on an open question without a label or with a blank option, and closes it once complete', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();

    $component = Livewire::test(Builder::class, ['survey' => $survey->fresh()])
        ->call('duplicateQuestion', 'q1');                                   // النسخة بلا عنوان، مفتوحة
    $uid = $component->get('editing');

    $component->call('doneEditing')->assertHasErrors(['questions.1.label'])->assertSet('editing', $uid);

    $component->set('questions.1.label', 'عنوان')->set('questions.1.options.1.label', '')
        ->call('doneEditing')->assertHasErrors(['questions.1.options.1.label'])->assertSet('editing', $uid);

    $component->set('questions.1.options.1.label', 'خيار آخر')
        ->call('doneEditing')->assertHasNoErrors()->assertSet('editing', null);
});

it('cancel reverts an edited question to how it was, and removes a question just added or copied', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();

    $component = Livewire::test(Builder::class, ['survey' => $survey->fresh()])
        ->call('edit', 'q3')
        ->set('questions.2.label', 'تغيّر')->set('questions.2.help', 'شرح')
        ->call('cancelEditing')
        ->assertSet('questions.2.label', 'بلا إجابة')->assertSet('questions.2.help', '')->assertSet('editing', null);

    // سؤال أُضيف لتوّه: يُحذف
    $component->call('addQuestion', 'text')->assertCount('questions', 4)
        ->call('cancelEditing')->assertCount('questions', 3)->assertSet('editing', null);

    // نسخة: تُحذف، والأصل سليم
    $component->call('duplicateQuestion', 'q1')->assertCount('questions', 4)
        ->call('cancelEditing')->assertCount('questions', 3)->assertSet('questions.0.label', 'هل يوجد منحدر؟');

    // سؤال أُضيف ثم أُغلق بـ«تم»: صار موجوداً، فإلغاء فتحه التالي يرجّعه ولا يحذفه
    $component->call('addQuestion', 'text')->set('questions.3.label', 'جديد');
    $uid = $component->get('editing');
    $component->call('doneEditing')
        ->call('edit', $uid)->assertSet('editing', $uid)->set('questions.3.label', 'غُيّر')->call('cancelEditing')
        ->assertCount('questions', 4)->assertSet('questions.3.label', 'جديد');
});

it('opening another question without «done» cancels the open one — but adding a question keeps what was typed', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();

    Livewire::test(Builder::class, ['survey' => $survey->fresh()])
        ->call('edit', 'q1')->set('questions.0.label', 'تغيّر دون تأكيد')
        ->call('edit', 'q2')                                                  // سؤالٌ آخر: الأول يُلغى
        ->assertSet('questions.0.label', 'هل يوجد منحدر؟')->assertSet('editing', 'q2')
        ->call('addQuestion', 'text')->set('questions.3.label', 'سؤال كتبته')   // الإضافة لا تُلغي المفتوح
        ->call('addQuestion', 'text')
        ->assertCount('questions', 5)->assertSet('questions.3.label', 'سؤال كتبته');
});

it('lets only a super-admin delete an answered question — with its answers — after confirming', function () {
    $this->actingAs(svManager());
    $survey = aeSurvey();
    $q = aeQ($survey, 'هل يوجد منحدر؟');

    // المدير العادي: يُرفض ولا يظهر تأكيد
    Livewire::test(Builder::class, ['survey' => $survey])
        ->call('removeQuestion', 'q1')->assertSet('deletingUid', null)
        ->call('confirmRemoveAnswered')->assertForbidden();
    expect(SurveyQuestion::find($q->id))->not->toBeNull();

    $this->actingAs(srAdmin());
    Livewire::test(Builder::class, ['survey' => $survey])
        ->call('removeQuestion', 'q1')->assertSet('deletingUid', 'q1')
        ->assertSee('1')                                                    // عدد الإجابات في النافذة
        ->call('confirmRemoveAnswered')->assertCount('questions', 2);

    expect(SurveyQuestion::find($q->id))->toBeNull()
        ->and(SurveyAnswer::where('question_id', $q->id)->count())->toBe(0)
        ->and(SurveyAnswer::count())->toBe(1);                              // إجابة السؤال الآخر باقية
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
