<?php

use App\Models\AppNotification;
use App\Models\FeedbackRating;
use App\Models\FeedbackSuggestion;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\SuggestionDomain;
use App\Models\SuggestionTopic;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\FeedbackFilterSet;
use App\Support\FeedbackResults\OpinionActions;
use App\Support\FeedbackResults\OpinionActionsReport;
use App\Support\FeedbackResults\OpinionsQuery;
use App\Support\Notifications\OpinionNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** الرأي الفارغ بلا نصّ «منتهٍ» (طلب المستخدمة 2026-12-13): لا يُعدّ جديداً ولا يُنبَّه به. */
function blankUser(Governorate $gov): User
{
    $user = User::factory()->create();
    $user->givePermissionTo([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::NOTIFICATIONS]);
    $user->governorates()->sync([$gov->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function blankStatuses(User $user, string $tab): array
{
    return OpinionsQuery::build(new FeedbackFilterSet, $user, '', $tab)->get()
        ->mapWithKeys(fn ($r) => [$r->id => $r->action_status])->all();
}

it('التقييم بلا ملاحظة «منتهٍ» وبملاحظة «جديد» — في الصفحة والعدّاد والفلاتر والتقرير', function () {
    $gov    = Governorate::factory()->create();
    $user   = blankUser($gov);
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);

    $empty  = FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => null]);
    $spaces = FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => '   ']);
    $text   = FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'الانتظار طويل']);

    expect(blankStatuses($user, 'rating'))->toEqual([$empty->id => 'done', $spaces->id => 'done', $text->id => 'new'])
        ->and(OpinionsQuery::newCounts($user)['rating'])->toBe(1)
        ->and(OpinionsQuery::build(new FeedbackFilterSet, $user, '', 'rating', 'desc', 'new')->pluck('o.id')->all())->toBe([$text->id])
        ->and(OpinionsQuery::build(new FeedbackFilterSet, $user, '', 'rating', 'desc', 'done')->count())->toBe(2)
        ->and(OpinionActionsReport::summary(new FeedbackFilterSet, $user)['rating'])->toMatchArray(['new' => 1, 'done' => 2, 'total' => 3]);
});

it('الفارغ القديم لا يُعدّ «متأخراً» ولا يُنبَّه به', function () {
    $gov    = Governorate::factory()->create();
    $user   = blankUser($gov);
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);

    $empty = FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => null, 'created_at' => now()->subDays(10)]);
    $text  = FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'ملاحظة', 'created_at' => now()->subDays(10)]);
    AppNotification::query()->delete();

    expect(OpinionsQuery::build(new FeedbackFilterSet, $user, '', 'rating', 'desc', OpinionsQuery::LATE)->pluck('o.id')->all())->toBe([$text->id])
        ->and(OpinionActionsReport::speed(new FeedbackFilterSet, $user)['late_7'])->toBe(1)
        ->and(OpinionNotifications::notifyLate())->toBe(1)
        ->and(AppNotification::pluck('subject_key')->all())->toBe(["late:rating:{$text->id}"]);
});

it('لا تنبيه «جديد» على تقييمٍ بلا ملاحظة', function () {
    $gov    = Governorate::factory()->create();
    $user   = blankUser($gov);
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);

    FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => null]);
    $text = FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'ملاحظة']);

    expect(AppNotification::where('user_id', $user->id)->pluck('subject_key')->all())->toBe(["new:rating:{$text->id}"]);
});

it('المقترح بعناوين مختارة ليس فارغاً، وبلا نصّ ولا عنوان «منتهٍ»', function () {
    $gov    = Governorate::factory()->create();
    $user   = blankUser($gov);
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);
    $domain = SuggestionDomain::firstOrCreate(['key' => 'building'], ['name' => 'المبنى', 'order' => 1]);
    $topic  = SuggestionTopic::create(['suggestion_domain_id' => $domain->id, 'key' => 'seats', 'name' => 'مقاعد', 'order' => 1]);

    $topicsOnly = FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => null]);
    $topicsOnly->topics()->sync([$topic->id]);
    $empty = FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => '']);

    expect(blankStatuses($user, 'suggestion'))->toEqual([$topicsOnly->id => 'new', $empty->id => 'done']);
});

it('إجراءٌ يُكتب على الفارغ يغلب الاشتقاق', function () {
    $gov    = Governorate::factory()->create();
    $user   = blankUser($gov);
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);
    $empty  = FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => null]);

    OpinionActions::record($user, 'rating', $empty->id, 'نتابع مع المقر', OpinionActions::IN_PROGRESS);

    expect(blankStatuses($user, 'rating'))->toEqual([$empty->id => 'in_progress']);
});

it('الهجرة تُغلق تنبيهات الفارغ القائمة وتترك ذي النصّ', function () {
    $gov    = Governorate::factory()->create();
    $user   = blankUser($gov);
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);
    $empty  = FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => null]);
    $text   = FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'ملاحظة']);

    foreach (["new:rating:{$empty->id}", "late:rating:{$empty->id}"] as $key) {
        AppNotification::create(['user_id' => $user->id, 'type' => 'opinion_new', 'subject_key' => $key, 'data' => []]);
    }

    (include database_path('migrations/2026_12_13_000003_resolve_blank_opinion_notifications.php'))->up();

    expect(AppNotification::whereNull('read_at')->pluck('subject_key')->all())->toBe(["new:rating:{$text->id}"]);
});
