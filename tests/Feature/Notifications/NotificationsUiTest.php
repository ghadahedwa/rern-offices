<?php

use App\Livewire\Notifications\Bell;
use App\Livewire\Notifications\Index;
use App\Models\AppNotification;
use App\Models\FeedbackSuggestion;
use App\Models\Governorate;
use App\Models\User;
use App\Support\Notifications\NotificationPresenter;
use App\Support\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/** مركز التنبيهات — المرحلة ٣: الجرس وصفحة «كل التنبيهات». (دوال المساعدة ntf* في OpinionNotificationsTest.) */
require_once __DIR__.'/OpinionNotificationsTest.php';

function ntfSend(User $u, string $type, array $data, string $key, ?string $url = '/x'): AppNotification
{
    return Notifier::send($u, $type, $data, $url, $key);
}

it('الجرس يجمّع «الجديد» بسطرٍ لكل تاب ويُبقي «أُعيد فتحه» و«متأخر» أسطراً مستقلة', function () {
    $gov  = Governorate::factory()->create();
    $user = ntfUser($gov);
    $off  = ntfOffice($gov);

    ntfRating($off); ntfRating($off); ntfRating($off);
    FeedbackSuggestion::factory()->create(['office_id' => $off->id]);
    ntfSend($user, 'opinion_reopened', ['kind' => 'rating', 'tab' => 'rating', 'id' => 99, 'by' => 'أحمد', 'excerpt' => 'عاد المواطن'], 'reopen:rating:99');
    ntfSend($user, 'opinion_late', ['kind' => 'rating', 'tab' => 'rating', 'id' => 98, 'opinion_at' => now()->subDays(9)->toDateTimeString()], 'late:rating:98');

    $lines = NotificationPresenter::grouped(Notifier::recent($user, limit: 60));

    expect($lines)->toHaveCount(4)                                   // ٣ تقييمات في سطر + مقترح + أُعيد فتحه + متأخر
        ->and($lines->pluck('count')->sort()->values()->all())->toBe([1, 1, 1, 3])
        ->and($lines->pluck('title')->implode('|'))->toContain('3 آراء جديدة')->toContain('أُعيد فتح')->toContain('بلا إجراء منذ 9 يوماً');

    Livewire::actingAs($user)->test(Bell::class)
        ->assertSee('3 آراء جديدة')->assertSee('أحمد')->assertSee('عاد المواطن');
});

it('الضغط على سطرٍ مجمَّع يعلّم كل ما فيه مقروءاً ويفتح رابطه، ولا يمسّ تنبيهات غيره', function () {
    $gov   = Governorate::factory()->create();
    $user  = ntfUser($gov);
    $other = ntfUser($gov);
    $off   = ntfOffice($gov);

    ntfRating($off); ntfRating($off);
    $mine   = AppNotification::where('user_id', $user->id)->pluck('id')->all();
    $theirs = AppNotification::where('user_id', $other->id)->pluck('id')->all();

    Livewire::actingAs($user)->test(Bell::class)
        ->call('open', implode(',', array_merge($mine, $theirs)))   // معرّفات زميلي مدسوسة
        ->assertRedirect();

    expect(Notifier::unreadCount($user))->toBe(0)
        ->and(Notifier::unreadCount($other))->toBe(2);
});

it('الجرس: تعليم الكل والكتم وتبويب «الكل» يُظهر المقروء', function () {
    $gov  = Governorate::factory()->create();
    $user = ntfUser($gov);
    ntfRating(ntfOffice($gov));

    $c = Livewire::actingAs($user)->test(Bell::class)->assertSee('رأي جديد');
    $c->call('markAll');
    expect(Notifier::unreadCount($user))->toBe(0);

    $c->assertSee('لا تنبيهات غير مقروءة')->call('setTab', 'all')->assertSee('رأي جديد')
        ->call('setTab', 'garbage')->assertSet('tab', 'unread');

    $c->call('toggleMute');
    expect($user->fresh()->notifications_muted)->toBeTrue();
    $c->call('toggleMute');
    expect($user->fresh()->notifications_muted)->toBeFalse();
});

it('الجرس يظهر في الشريط لصاحب الصلاحية وحده', function () {
    $gov = Governorate::factory()->create();

    $this->actingAs(ntfUser($gov))->get(route('notifications.index'))->assertOk()->assertSee('data-bell', false);

    $plain = User::factory()->create();
    $this->actingAs($plain)->get(route('profile.edit'))->assertOk()->assertDontSee('data-bell', false);
    $this->actingAs($plain)->get(route('notifications.index'))->assertForbidden();
});

it('صفحة «كل التنبيهات»: تنبيهاتي وحدها، وفلترا المقروء والنوع بقائمة بيضاء', function () {
    $gov   = Governorate::factory()->create();
    $user  = ntfUser($gov);
    $other = ntfUser($gov);

    $a = ntfSend($user, 'opinion_new', ['tab' => 'rating'], 'k1');
    ntfSend($user, 'opinion_reopened', ['tab' => 'rating', 'by' => 'س'], 'k2');
    ntfSend($other, 'opinion_late', ['tab' => 'rating'], 'k3');
    Notifier::markRead($user, $a->id);

    $c = Livewire::actingAs($user)->test(Index::class);
    expect($c->viewData('page')->total())->toBe(2);              // لا تنبيه زميلي

    $c->call('setRead', 'unread');
    expect($c->viewData('page')->total())->toBe(1);

    $c->call('setRead', 'all')->call('setType', 'opinion_new');
    expect($c->viewData('page')->total())->toBe(1);

    $c->call('setType', 'drop table')->assertSet('type', '');    // قيمة غريبة تُهمَل
    expect($c->viewData('page')->total())->toBe(2);

    $c->call('open', $a->id)->assertRedirect('/x');
});

it('Notifier::open: معرّفٌ غير رقمي أو لغيري لا يُعطي رابطاً ولا يُعلَّم', function () {
    $gov = Governorate::factory()->create();
    $me  = ntfUser($gov);
    $you = ntfUser($gov);
    $n   = ntfSend($you, 'opinion_new', [], 'k', '/secret');

    expect(Notifier::open($me, [(string) $n->id, 'x', '1; drop']))->toBeNull()
        ->and(Notifier::open($me, []))->toBeNull()
        ->and(Notifier::unreadCount($you))->toBe(1);
});
