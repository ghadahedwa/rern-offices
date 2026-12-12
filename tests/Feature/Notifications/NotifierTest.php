<?php

use App\Models\AppNotification;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** مركز التنبيهات — المرحلة ١: الإرسال · المقروء لكل مستخدم · الإغلاق بالموضوع · الكتم. */
it('ينشئ تنبيهاً للمستخدم ويحفظ نوعه وبياناته ورابطه', function () {
    $user = User::factory()->create();

    $n = Notifier::send($user, 'opinion_new', ['tab' => 'rating'], '/x?type=rating', 'new:rating:1');

    expect($n)->not->toBeNull()
        ->and($n->user_id)->toBe($user->id)
        ->and($n->type)->toBe('opinion_new')
        ->and($n->data)->toBe(['tab' => 'rating'])
        ->and($n->url)->toBe('/x?type=rating')
        ->and(Notifier::unreadCount($user))->toBe(1);
});

it('المكتوم لا يُنشأ له تنبيه، وعند رجوعه لا يرى ما فاته', function () {
    $user = User::factory()->create();

    Notifier::setMuted($user, true);
    expect(Notifier::send($user->fresh(), 'opinion_new', [], null, 'k1'))->toBeNull()
        ->and(AppNotification::count())->toBe(0);

    Notifier::setMuted($user, false);
    expect(Notifier::unreadCount($user))->toBe(0);
    Notifier::send($user->fresh(), 'opinion_new', [], null, 'k2');
    expect(Notifier::unreadCount($user))->toBe(1);
});

it('لا يتكرر تنبيهٌ غير مقروء لنفس المستخدم والموضوع، ويتكرر بعد قراءته', function () {
    $user = User::factory()->create();

    $first = Notifier::send($user, 'opinion_new', [], null, 'k');
    $again = Notifier::send($user, 'opinion_new', [], null, 'k');
    expect($again->id)->toBe($first->id)->and(AppNotification::count())->toBe(1);

    Notifier::markRead($user, $first->id);
    Notifier::send($user, 'opinion_new', [], null, 'k');
    expect(AppNotification::count())->toBe(2);
});

it('المقروء خاص بالمستخدم: قراءته عندي لا تمسّ زميلي، ومعرّف غيري لا يُعلَّم', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $na = Notifier::send($a, 'opinion_new', [], null, 'k');
    $nb = Notifier::send($b, 'opinion_new', [], null, 'k');

    Notifier::markRead($a, $na->id);
    expect(Notifier::unreadCount($a))->toBe(0)->and(Notifier::unreadCount($b))->toBe(1);

    Notifier::markRead($a, $nb->id);                  // معرّف تنبيه زميلي
    expect(Notifier::unreadCount($b))->toBe(1);
});

it('الإغلاق بالموضوع يعلّم تنبيهاته مقروءة عند الجميع ولا يمسّ غيره', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    Notifier::send($a, 'opinion_new', [], null, 'new:rating:1');
    Notifier::send($b, 'opinion_new', [], null, 'new:rating:1');
    Notifier::send($b, 'opinion_new', [], null, 'new:rating:2');

    Notifier::resolve('new:rating:1');

    expect(Notifier::unreadCount($a))->toBe(0)->and(Notifier::unreadCount($b))->toBe(1);
});

it('تعليم الكل يخصّ صاحبه، والأحدث يأتي أولاً ويُحصر بالحدّ', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    foreach (range(1, 4) as $i) {
        Notifier::send($a, 'opinion_new', ['i' => $i], null, "k$i");
    }
    Notifier::send($b, 'opinion_new', [], null, 'kb');

    expect(Notifier::recent($a, limit: 2)->pluck('data.i')->all())->toBe([4, 3]);

    Notifier::markAllRead($a);
    expect(Notifier::unreadCount($a))->toBe(0)->and(Notifier::unreadCount($b))->toBe(1)
        ->and(Notifier::recent($a, unreadOnly: true))->toHaveCount(0);
});

it('صلاحية الاستلام مزروعة للسوبر أدمن والأدمن وتُرى في فورم الأدوار', function () {
    $this->artisan('migrate:status')->assertSuccessful();

    expect(\Spatie\Permission\Models\Permission::where('name', FeedbackAccess::NOTIFICATIONS)->exists())->toBeTrue()
        ->and(FeedbackAccess::ALL)->toContain(FeedbackAccess::NOTIFICATIONS)
        ->and(file_get_contents(resource_path('views/livewire/roles/partials/permissions-grid.blade.php')))
        ->toContain('feedback.notifications');
});
