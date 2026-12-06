<?php

use App\Livewire\Surveys\Builder;
use App\Livewire\Surveys\Fill;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/*
 * «مَن يملأ الاستبيان؟» و«استبيانات مطلوبة منك»: الاستبيان الداخلي يُوجَّه لأدوار (أو للكل) · يظهر لمن وُجِّه إليه
 * في صفحته وأيقونة الشريط بعدد ما لم يُملأ · ولا يملؤه غيره (والمدير غير الموجَّه إليه يعاينه فقط).
 */

function sfrUser(?Role $role = null): User
{
    $user = User::factory()->create();
    if ($role) {
        $user->assignRole($role);
    }

    return $user->fresh();
}

/** استبيانٌ داخلي منشور بسؤالٍ نصّي، موجَّهٌ لأدوارٍ (أو للكل) */
function sfrSurvey(array $fillerRoles = [], array $attrs = []): Survey
{
    $survey = svSurvey($attrs + ['title' => 'استبيان داخلي', 'status' => Survey::STATUS_PUBLISHED, 'audience' => 'internal'], [
        ['type' => 'text', 'label' => 'رأيك', 'required' => true],
    ]);
    $survey->fillerRoles()->sync(collect($fillerRoles)->pluck('id'));

    return $survey;
}

function sfrSubmit(Survey $survey)
{
    return Livewire::test(Fill::class, ['survey' => $survey])
        ->set('answers.q'.$survey->questions()->value('id'), 'جيد')
        ->call('submit');
}

it('targets every user when no filler role is chosen, and only the chosen roles otherwise', function () {
    $inspectors = Role::findOrCreate('مفتش', 'web');
    $forAll = sfrSurvey([], ['title' => 'للكل']);
    $forInspectors = sfrSurvey([$inspectors], ['title' => 'للمفتشين']);
    svSurvey(['title' => 'عام', 'status' => 'published', 'audience' => 'public', 'token' => Survey::newToken()]);
    svSurvey(['title' => 'مسودّة', 'audience' => 'internal']);
    svSurvey(['title' => 'مغلق', 'status' => 'closed', 'audience' => 'internal']);

    expect(Survey::fillableBy(sfrUser($inspectors))->pluck('title')->sort()->values()->all())->toBe(['للكل', 'للمفتشين'])
        ->and(Survey::fillableBy(sfrUser())->pluck('title')->all())->toBe(['للكل'])
        ->and($forInspectors->canFill(sfrUser()))->toBeFalse()
        ->and($forAll->canFill(sfrUser()))->toBeTrue();
});

it('refuses the form to a user the survey is not for', function () {
    $survey = sfrSurvey([Role::findOrCreate('مفتش', 'web')]);

    $this->actingAs(sfrUser())->get(route('surveys.fill', $survey))->assertForbidden();
});

it('lets a manager the survey is not for preview it without saving', function () {
    $survey = sfrSurvey([Role::findOrCreate('مفتش', 'web')]);
    $this->actingAs(svManager());

    sfrSubmit($survey)->assertHasNoErrors()->assertSet('preview', true)->assertSet('submitted', true);
    expect(SurveyResponse::count())->toBe(0);
});

it('refuses a submission when the user was removed from the filler roles while the form was open', function () {
    $inspectors = Role::findOrCreate('مفتش', 'web');
    $survey = sfrSurvey([$inspectors]);
    $this->actingAs(sfrUser($inspectors));

    $component = Livewire::test(Fill::class, ['survey' => $survey])->set('answers.q'.$survey->questions()->value('id'), 'جيد');
    $survey->fillerRoles()->sync([Role::findOrCreate('آخر', 'web')->id]);
    $component->call('submit')->assertHasErrors('form');

    expect(SurveyResponse::count())->toBe(0);
});

it('lists the targeted surveys with their state — pending, done, and a once-per-device survey locked after sending', function () {
    $user = sfrUser();
    $pending = sfrSurvey([], ['title' => 'ينتظرك']);
    $once = sfrSurvey([], ['title' => 'مرة واحدة', 'dedupe' => 'device']);
    $this->actingAs($user);
    sfrSubmit($once)->assertHasNoErrors();

    // ما لم يُملأ أولاً ولو نُشر قبل المُرسَل
    $this->get(route('my-surveys'))->assertOk()
        ->assertSeeInOrder(['ينتظرك', __('home.sv_mine_pending'), __('home.sv_mine_fill'), 'مرة واحدة'])
        ->assertSee('مرة واحدة')->assertSee(__('home.sv_mine_sent'))
        ->assertSee(route('surveys.fill', $pending))
        ->assertDontSee(route('surveys.fill', $once));
});

it('shows the top-bar icon with the count still to fill — and hides it from a user with none', function () {
    $inspectors = Role::findOrCreate('مفتش', 'web');
    $inspector = sfrUser($inspectors);
    sfrSurvey([$inspectors], ['title' => 'أ']);
    $done = sfrSurvey([$inspectors], ['title' => 'ب']);
    $this->actingAs($inspector);
    sfrSubmit($done)->assertHasNoErrors();

    $html = $this->get(route('my-surveys'))->getContent();
    expect($html)->toContain('data-surveys-icon')
        ->and($html)->toContain(__('home.sv_icon_pending', ['count' => 1]));

    $this->actingAs(sfrUser())->get(route('my-surveys'))->assertDontSee('data-surveys-icon', false);
});

// بلاغ المستخدمة: الشعار بـwire:navigate إلى صفحةٍ بقالب النظام أظهرها بلا تنسيق
it('leads the internal form back to «my surveys» with a full page load — never wire:navigate', function () {
    $survey = sfrSurvey();
    $html = $this->actingAs(sfrUser())->get(route('surveys.fill', $survey))->getContent();

    preg_match_all('/<a[^>]*href="'.preg_quote(route('my-surveys'), '/').'"[^>]*>/', $html, $links);
    expect($links[0])->toHaveCount(2)                                     // الشعار + زرّ الرجوع
        ->and(collect($links[0])->contains(fn ($a) => str_contains($a, 'wire:navigate')))->toBeFalse();

    // والعام يبقى شعاره بـwire:navigate (وجهته بقالب البوابة نفسه)
    $public = svSurvey(['status' => 'published', 'audience' => 'public', 'token' => Survey::newToken()], [['type' => 'text', 'label' => 'س']]);
    expect($this->get(route('surveys.public', $public->token))->getContent())->toMatch('/class="brand"[^>]*wire:navigate/');
});

it('saves the filler roles for an internal survey and clears them for a public one', function () {
    $role = Role::findOrCreate('مفتش', 'web');
    $this->actingAs(svManager());

    Livewire::test(Builder::class)
        ->set('title', 'داخلي')->set('fillerRoleIds', [(string) $role->id])
        ->call('saveDraft')->assertHasNoErrors();
    expect(Survey::where('title', 'داخلي')->sole()->fillerRoles()->pluck('roles.id')->all())->toBe([$role->id]);

    Livewire::test(Builder::class)
        ->set('title', 'عام')->set('audience', 'public')->set('fillerRoleIds', [(string) $role->id])
        ->call('saveDraft')->assertHasNoErrors();
    expect(Survey::where('title', 'عام')->sole()->fillerRoles()->count())->toBe(0);
});
