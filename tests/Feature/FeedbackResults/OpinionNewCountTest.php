<?php

use App\Livewire\FeedbackResults\Opinions;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\OpinionActions;
use App\Support\FeedbackResults\OpinionsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** «الإجراء المتخذ» — المرحلة ٣: عدّاد «جديد» على التابات وبند القائمة. */
function ncUser(array $abilities, Governorate $gov): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($abilities);
    $user->governorates()->sync([$gov->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function ncRating(Governorate $gov): FeedbackRating
{
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);

    return FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'ملاحظة']);
}

it('يعدّ الجديد وحده في تابه، وينقص بالإجراء ويزيد بحذفه', function () {
    $gov  = Governorate::factory()->create();
    $user = ncUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::ACTIONS_DELETE], $gov);
    $a    = ncRating($gov);
    ncRating($gov);
    ncRating($gov);

    expect(OpinionsQuery::newCounts($user)['rating'])->toBe(3);

    $action = OpinionActions::record($user, 'rating', $a->id, 'تم', 'done');
    expect(OpinionsQuery::newCounts($user)['rating'])->toBe(2);

    OpinionActions::delete($user, 'rating', $a->id, $action->id, 'خطأ');
    expect(OpinionsQuery::newCounts($user)['rating'])->toBe(3);
});

it('العدّاد بنطاق محافظات المستخدم لا بكل الآراء', function () {
    $gov   = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    $user  = ncUser([FeedbackAccess::OPINIONS], $gov);
    ncRating($gov);
    ncRating($other);
    ncRating($other);

    expect(OpinionsQuery::newCounts($user)['rating'])->toBe(1);
});

it('يظهر العدد على التاب ولا تظهر الشارة عند الصفر', function () {
    $gov  = Governorate::factory()->create();
    $user = ncUser([FeedbackAccess::OPINIONS], $gov);
    ncRating($gov);
    ncRating($gov);

    Livewire::actingAs($user)->test(Opinions::class)
        ->assertSeeHtml('title="'.__('home.fr_new_count_title').'"')
        ->assertSeeHtml('>2</span>');

    $empty = ncUser([FeedbackAccess::OPINIONS], Governorate::factory()->create());
    Livewire::actingAs($empty)->test(Opinions::class)
        ->assertDontSeeHtml('title="'.__('home.fr_new_count_title').'"');
});

it('بند القائمة الجانبية يحمل مجموع الجديد ولا شارة عند الصفر', function () {
    $gov  = Governorate::factory()->create();
    $user = ncUser([FeedbackAccess::OPINIONS], $gov);
    ncRating($gov);
    ncRating($gov);

    $badge = fn (User $u) => preg_match(
        '/data-flux-sidebar-item[^>]*>.*?<\/a>/s',
        substr($h = $this->actingAs($u)->get(route('feedback-results.opinions'))->getContent(), (int) strpos($h, 'feedback-results/opinions"')),
        $m,
    ) ? $m[0] : '';

    expect($badge($user))->toContain('data-flux-navlist-badge');

    $empty = ncUser([FeedbackAccess::OPINIONS], Governorate::factory()->create());
    expect($badge($empty))->not->toContain('data-flux-navlist-badge');
});
