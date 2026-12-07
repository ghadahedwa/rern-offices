<?php

use App\Livewire\Surveys\Builder;
use App\Livewire\Surveys\Index;
use App\Models\Survey;
use App\Models\SurveyQuestion;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * منشئ الاستبيانات — البناء والنشر: الصلاحية · الحفظ بالترتيب · شروط النشر · قفل المنشور ·
 * المعرّف المدسوس · الحذف للمسودّة وحدها · النسخة الجديدة.
 */

function svManager(): User
{
    Permission::findOrCreate(Survey::MANAGE_PERMISSION, 'web');
    $role = Role::findOrCreate('sv-manager-'.uniqid(), 'web')->givePermissionTo(Survey::MANAGE_PERMISSION);

    return tap(User::factory()->create())->assignRole($role)->fresh();
}

/** استبيانٌ بأسئلته مباشرةً في الجدول */
function svSurvey(array $attrs = [], array $questions = []): Survey
{
    $survey = Survey::create($attrs + ['title' => 'استبيان', 'status' => Survey::STATUS_DRAFT]);
    foreach ($questions as $i => $question) {
        $survey->questions()->create($question + ['position' => $i + 1, 'required' => false]);
    }

    return $survey->fresh();
}

function svChoice(string $label = 'هل يوجد منحدر؟', string $type = 'single'): array
{
    return ['type' => $type, 'label' => $label, 'options' => [['key' => 'o1', 'label' => 'يوجد'], ['key' => 'o2', 'label' => 'لا يوجد']]];
}

it('opens the screens only for surveys.manage', function () {
    $this->actingAs(User::factory()->create())->get(route('surveys.index'))->assertForbidden();
    $this->get(route('surveys.create'))->assertForbidden();

    $this->actingAs(svManager())->get(route('surveys.index'))->assertOk()->assertSee(__('home.sv_title'));
    $this->get(route('surveys.create'))->assertOk();
});

it('saves a draft with its questions in screen order and stable option keys', function () {
    $this->actingAs(svManager());

    $component = Livewire::test(Builder::class)
        ->set('title', 'جاهزية المقرات')
        ->call('addQuestion', 'single')
        ->set('questions.0.label', 'هل يوجد منحدر؟')
        ->set('questions.0.options.0.label', 'يوجد')
        ->set('questions.0.options.1.label', 'لا يوجد')
        ->call('addQuestion', 'stars')
        ->set('questions.1.label', 'سهولة الحركة')
        ->call('move', 'q2', -1)
        ->call('saveDraft')
        ->assertHasNoErrors();

    $survey = Survey::sole();
    expect($survey->isDraft())->toBeTrue()
        ->and($survey->questions->pluck('label')->all())->toBe(['سهولة الحركة', 'هل يوجد منحدر؟'])
        ->and($survey->questions->pluck('position')->all())->toBe([1, 2])
        ->and($survey->questions[1]->options)->toBe([['key' => 'o1', 'label' => 'يوجد'], ['key' => 'o2', 'label' => 'لا يوجد']]);

    $component->assertRedirect(route('surveys.edit', $survey));
});

it('does not reuse a removed option key for a new option', function () {
    $this->actingAs(svManager());

    $component = Livewire::test(Builder::class)
        ->call('addQuestion', 'multi')
        ->call('addOption', 'q1')            // o1 · o2 · o3
        ->call('removeOption', 'q1', 2)      // o1 · o2
        ->call('removeOption', 'q1', 0)      // o2
        ->call('addOption', 'q1');           // o2 · o3

    expect(array_column($component->get('questions')[0]['options'], 'key'))->toBe(['o2', 'o3']);
});

it('refuses to publish with no answerable question or a choice question with fewer than two options', function () {
    $this->actingAs(svManager());

    Livewire::test(Builder::class)
        ->set('title', 'فارغ')
        ->call('addQuestion', 'section')->set('questions.0.label', 'قسم')
        ->call('publish')
        ->assertHasErrors('questions');

    Livewire::test(Builder::class)
        ->set('title', 'خيار واحد')
        ->call('addQuestion', 'single')->set('questions.0.label', 'سؤال')
        ->set('questions.0.options.0.label', 'نعم')
        ->call('removeOption', 'q1', 1)
        ->call('publish')
        ->assertHasErrors('questions.0.options');

    expect(Survey::published()->count())->toBe(0);
});

it('publishes: a public survey gets a link token, an internal one does not', function () {
    $this->actingAs(svManager());

    foreach (['public' => true, 'internal' => false] as $audience => $hasToken) {
        Livewire::test(Builder::class)
            ->set('title', 'استبيان '.$audience)
            ->set('audience', $audience)
            ->call('addQuestion', 'text')->set('questions.0.label', 'اسمك')
            ->call('publish')
            ->assertHasNoErrors();

        $survey = Survey::where('title', 'استبيان '.$audience)->sole();
        expect($survey->isPublished())->toBeTrue()
            ->and($survey->published_at)->not->toBeNull()
            ->and((bool) $survey->token)->toBe($hasToken);
    }
});

it('locks the SETTINGS of a published survey: saveDraft · publish (additions are allowed: SurveyAdditiveEditTest)', function () {
    $this->actingAs(svManager());
    $survey = svSurvey(['status' => Survey::STATUS_PUBLISHED], [['type' => 'text', 'label' => 'الأصل']]);

    // ⚠️ مكوّنٌ جديد لكل نداء — الـ٤٠٣ يُتلف حالة المكوّن فلا يصلح لنداءٍ بعده
    Livewire::test(Builder::class, ['survey' => $survey])->call('toggleOffice')->assertForbidden();
    Livewire::test(Builder::class, ['survey' => $survey])->set('questions.0.label', 'مُعدَّل')->call('saveDraft')->assertForbidden();
    Livewire::test(Builder::class, ['survey' => $survey])->call('publish')->assertForbidden();

    expect($survey->questions()->sole()->label)->toBe('الأصل');
});

// الحارس هنا `guardEditable()` (يقرأ الحالة من الجدول في كل طلب)، والفحص تحت القفل في `persist()`
// طبقة احتياطٍ للتزامن خلفه — مُثبَت بالكسر أن حذفها وحدها لا يُسقط هذا الاختبار.
it('re-checks the draft status — a survey published from another tab is not overwritten', function () {
    $this->actingAs(svManager());
    $survey = svSurvey([], [['type' => 'text', 'label' => 'الأصل']]);

    $component = Livewire::test(Builder::class, ['survey' => $survey]);
    $survey->update(['status' => Survey::STATUS_PUBLISHED]);

    $component->set('questions.0.label', 'مُعدَّل')->call('saveDraft')->assertForbidden();
    expect($survey->questions()->sole()->label)->toBe('الأصل');
});

it('ignores a question id from another survey sent by the browser', function () {
    $this->actingAs(svManager());
    $other = svSurvey(['title' => 'آخر'], [['type' => 'text', 'label' => 'سؤال غيري']]);
    $foreignId = $other->questions()->sole()->id;
    $mine = svSurvey(['title' => 'استبياني']);

    Livewire::test(Builder::class, ['survey' => $mine])
        ->call('addQuestion', 'text')
        ->set('questions.0.id', $foreignId)
        ->set('questions.0.label', 'مدسوس')
        ->call('saveDraft')
        ->assertHasNoErrors();

    expect(SurveyQuestion::find($foreignId)->label)->toBe('سؤال غيري')
        ->and($mine->questions()->sole()->label)->toBe('مدسوس');
});

it('deletes a draft only — a published survey is refused even without the button', function () {
    $this->actingAs(svManager());
    $draft = svSurvey(['title' => 'مسودّة']);
    $published = svSurvey(['title' => 'منشور', 'status' => Survey::STATUS_PUBLISHED]);

    Livewire::test(Index::class)->call('askDelete', $draft->id)->call('deleteRow');
    expect(Survey::find($draft->id))->toBeNull();

    Livewire::test(Index::class)
        ->set('showDelete', true)->set('deletingId', $published->id)
        ->call('deleteRow')
        ->assertForbidden();
    expect(Survey::find($published->id))->not->toBeNull();
});

it('makes a new draft copy of a published survey with its questions and conditions re-linked', function () {
    $manager = svManager();
    $this->actingAs($manager);
    $survey = svSurvey(['status' => Survey::STATUS_PUBLISHED, 'audience' => 'public', 'token' => Survey::newToken()], [
        svChoice(),
        ['type' => 'text', 'label' => 'الحالة'],
    ]);
    [$first, $second] = $survey->questions;
    $second->update(['show_if_question_id' => $first->id, 'show_if_value' => 'o1']);

    Livewire::test(Index::class)->call('duplicate', $survey->id);

    $copy = Survey::where('copied_from_id', $survey->id)->sole();
    [$copyFirst, $copySecond] = $copy->questions;
    expect($copy->isDraft())->toBeTrue()
        ->and($copy->token)->toBeNull()
        ->and($copy->created_by)->toBe($manager->id)
        ->and($copy->questions->pluck('label')->all())->toBe(['هل يوجد منحدر؟', 'الحالة'])
        ->and($copySecond->show_if_question_id)->toBe($copyFirst->id);
});
