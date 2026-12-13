<?php

use App\Livewire\FeedbackResults\Opinions;
use App\Models\AppNotification;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use App\Support\Branch;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\FeedbackFilterSet;
use App\Support\FeedbackResults\OpinionActions;
use App\Support\FeedbackResults\OpinionsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** مركز التنبيهات — المرحلة ٤: فلترا «أُعيد فتحه» و«متأخر» في «آراء المواطنين» وروابط الجرس إليهما. */
function osfUser(Governorate $gov): User
{
    $user = User::factory()->create();
    $user->givePermissionTo([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::NOTIFICATIONS]);
    $user->governorates()->sync([$gov->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function osfRating(Governorate $gov, int $daysAgo = 0): FeedbackRating
{
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);

    return FeedbackRating::factory()->create([
        'office_id' => $office->id, 'notes' => 'ملاحظة', 'created_at' => now()->subDays($daysAgo),
    ]);
}

function osfIds(User $user, string $status): array
{
    return OpinionsQuery::build(new FeedbackFilterSet, $user, '', 'rating', 'desc', $status)
        ->pluck('o.id')->map(fn ($i) => (int) $i)->sort()->values()->all();
}

it('«أُعيد فتحه»: قيد الإجراء بعد «منتهٍ» باقٍ — لا ما لم يُنهَ قط ولا المنتهي ولا ما حُذف إنهاؤه', function () {
    $gov  = Governorate::factory()->create();
    $user = osfUser($gov);

    $reopened  = osfRating($gov);
    $never     = osfRating($gov);
    $done      = osfRating($gov);
    $deletedDn = osfRating($gov);

    OpinionActions::record($user, 'rating', $reopened->id, 'تم', OpinionActions::DONE);
    OpinionActions::record($user, 'rating', $reopened->id, 'عاد', OpinionActions::IN_PROGRESS);
    OpinionActions::record($user, 'rating', $never->id, 'جارٍ', OpinionActions::IN_PROGRESS);
    OpinionActions::record($user, 'rating', $done->id, 'تم', OpinionActions::DONE);
    OpinionActions::record($user, 'rating', $deletedDn->id, 'تم', OpinionActions::DONE);
    OpinionActions::record($user, 'rating', $deletedDn->id, 'عاد', OpinionActions::IN_PROGRESS);
    DB::table('opinion_actions')->where('source_id', $deletedDn->id)->where('status_after', OpinionActions::DONE)
        ->update(['deleted_at' => now()]);

    expect(osfIds($user, OpinionsQuery::REOPENED))->toBe([$reopened->id]);
});

it('«متأخر»: جديد منذ أكثر من مدة التأخير — لا الحديث ولا ما عليه إجراء', function () {
    config(['feedback.late_after_days' => 7]);
    $gov  = Governorate::factory()->create();
    $user = osfUser($gov);

    $late   = osfRating($gov, 8);
    $recent = osfRating($gov, 3);
    $acted  = osfRating($gov, 10);
    OpinionActions::record($user, 'rating', $acted->id, 'جارٍ', OpinionActions::IN_PROGRESS);

    expect(osfIds($user, OpinionsQuery::LATE))->toBe([$late->id])
        ->and(osfIds($user, OpinionActions::NEW))->toBe([$late->id, $recent->id]);
});

it('الشاشة: الفلتران من الرابط يعملان والقيمة المجهولة تُهمَل', function () {
    $gov  = Governorate::factory()->create();
    $user = osfUser($gov);

    $reopened = osfRating($gov);
    OpinionActions::record($user, 'rating', $reopened->id, 'تم', OpinionActions::DONE);
    OpinionActions::record($user, 'rating', $reopened->id, 'عاد', OpinionActions::IN_PROGRESS);

    expect(OpinionsQuery::status('reopened'))->toBe('reopened')
        ->and(OpinionsQuery::status('late'))->toBe('late')
        ->and(OpinionsQuery::status('xyz'))->toBe('');

    $this->actingAs($user);

    Livewire::withQueryParams(['type' => 'rating', 'st' => 'reopened'])->test(Opinions::class)
        ->assertSee(__('home.fr_status_reopened'))
        ->assertSee(__('home.fr_status_late'))
        ->set('status', 'xyz')->assertSet('status', '');
});

it('رابط التنبيه يفتح فلتر نوعه: أُعيد فتحه ← reopened · متأخر ← late · جديد ← new', function () {
    config(['feedback.late_after_days' => 7, 'feedback.late_window_days' => 30]);
    $gov   = Governorate::factory()->create();
    $a     = osfUser($gov);
    $b     = osfUser($gov);

    $rating = osfRating($gov);
    OpinionActions::record($a, 'rating', $rating->id, 'تم', OpinionActions::DONE);
    OpinionActions::record($a, 'rating', $rating->id, 'عاد', OpinionActions::IN_PROGRESS);

    osfRating($gov, 9);
    \App\Support\Notifications\OpinionNotifications::notifyLate();

    $url = fn (string $type) => AppNotification::where('user_id', $b->id)->where('type', $type)->value('url');

    expect($url('opinion_reopened'))->toContain('st=reopened')
        ->and($url('opinion_late'))->toContain('st=late')
        ->and($url('opinion_new'))->toContain('st=new');
});

it('الهجرة تُوجّه تنبيهات «أُعيد فتحه» و«متأخر» القديمة لفلتريهما ولا تمسّ «جديد»', function () {
    $user = User::factory()->create();
    $make = fn (string $type) => AppNotification::create([
        'user_id' => $user->id, 'type' => $type, 'data' => [], 'subject_key' => $type,
        'url' => 'https://x.test/feedback-results/opinions?type=rating&st=new',
    ]);
    $re = $make('opinion_reopened');
    $la = $make('opinion_late');
    $nw = $make('opinion_new');

    (require database_path('migrations/2026_12_13_000001_point_opinion_notifications_to_their_filter.php'))->up();

    expect($re->fresh()->url)->toEndWith('st=reopened')
        ->and($la->fresh()->url)->toEndWith('st=late')
        ->and($nw->fresh()->url)->toEndWith('st=new');
});

it('صفحة «كل التنبيهات» تفتح في فرع رأي المواطن لا آخر فرعٍ زاره المستخدم', function () {
    $user = User::factory()->create();
    $user->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));

    $this->actingAs($user)->withSession([Branch::SESSION_KEY => 'offices'])
        ->get(route('notifications.index'))->assertOk()
        ->assertSessionHas(Branch::SESSION_KEY, 'feedback');
});
