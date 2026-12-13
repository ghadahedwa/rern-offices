<?php

use App\Http\Controllers\PushSubscriptionController;
use App\Models\AppNotification;
use App\Models\FeedbackMessage;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\OpinionActions;
use App\Support\Notifications\OpinionNotifications;
use App\Support\Notifications\Push\PushGateway;
use App\Support\Notifications\PushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** إشعارات الموبايل (Web Push) — المرحلة ١: الأساس بلا شكل. الخدمة الخارجية مستبدلة بقناةٍ تسجّل ما يُرسل. */
final class FakePushGateway implements PushGateway
{
    /** @var array<int, array{endpoints: array<int, string>, payload: array}> */
    public array $sent = [];

    /** @var array<int, string> */
    public array $expire = [];

    public function deliver(iterable $subscriptions, string $payload, array $options = []): array
    {
        $endpoints = collect($subscriptions)->pluck('endpoint')->all();
        $this->sent[] = ['endpoints' => $endpoints, 'payload' => json_decode($payload, true)];

        return array_values(array_intersect($this->expire, $endpoints));
    }
}

beforeEach(function () {
    $this->withoutDefer();
    config(['webpush.public_key' => 'pub', 'webpush.private_key' => 'priv']);
    $this->gateway = new FakePushGateway;
    app()->instance(PushGateway::class, $this->gateway);
    // ١١ صباحاً بتوقيت القاهرة (UTC+2 في ديسمبر) — خارج ساعات الهدوء
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 09:00:00', 'UTC'));
});

function pushUser(Governorate $gov): User
{
    $user = User::factory()->create();
    $user->givePermissionTo([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::NOTIFICATIONS]);
    $user->governorates()->sync([$gov->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function pushDevice(User $user, string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): PushSubscription
{
    return PushSubscription::create([
        'user_id' => $user->id, 'endpoint' => $endpoint, 'endpoint_hash' => PushSubscription::hashOf($endpoint),
        'public_key' => 'p', 'auth_token' => 'a',
    ]);
}

function pushOffice(Governorate $gov): Office
{
    return Office::factory()->public()->create(['governorate_id' => $gov->id]);
}

it('ما يرنّ: كل «جديد» بأنواعه + «أُعيد فتحه» — لا «متأخر»', function () {
    expect(OpinionNotifications::pushes(OpinionNotifications::NEW, 'problem'))->toBeTrue()
        ->and(OpinionNotifications::pushes(OpinionNotifications::NEW, 'behavior'))->toBeTrue()
        ->and(OpinionNotifications::pushes(OpinionNotifications::NEW, 'needs'))->toBeTrue()
        ->and(OpinionNotifications::pushes(OpinionNotifications::NEW, 'rating'))->toBeTrue()
        ->and(OpinionNotifications::pushes(OpinionNotifications::NEW, 'thanks'))->toBeTrue()
        ->and(OpinionNotifications::pushes(OpinionNotifications::REOPENED, 'rating'))->toBeTrue()
        ->and(OpinionNotifications::pushes(OpinionNotifications::LATE, 'problem'))->toBeFalse();
});

it('الرأي الجديد يرنّ على جهاز المستلم — التقييم والمشكلة — بعنوانه ورابطه', function () {
    $gov    = Governorate::factory()->create();
    $user   = pushUser($gov);
    $device = pushDevice($user);
    $office = pushOffice($gov);

    FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'ملاحظة']);
    expect($this->gateway->sent)->toHaveCount(1)
        ->and(AppNotification::where('user_id', $user->id)->count())->toBe(1);
    $this->gateway->sent = [];

    FeedbackMessage::factory()->create(['type' => 'problem', 'office_id' => $office->id, 'governorate_id' => $gov->id, 'body' => 'مشكلة']);

    expect($this->gateway->sent)->toHaveCount(1)
        ->and($this->gateway->sent[0]['endpoints'])->toBe([$device->endpoint])
        ->and($this->gateway->sent[0]['payload']['title'])->toContain(\App\Support\FeedbackResults\OpinionsQuery::tabLabel('problem'))
        ->and($this->gateway->sent[0]['payload']['url'])->toBe(route('notifications.open', AppNotification::where('user_id', $user->id)->latest('id')->value('id')));
});

it('الضغط على الإشعار يعلّمه مقروءاً ويفتح رابطه — وتنبيه غيره لا يُمسّ ويُردّ إلى «كل التنبيهات»', function () {
    $gov   = Governorate::factory()->create();
    $user  = pushUser($gov);
    $other = pushUser($gov);
    $mine  = AppNotification::create(['user_id' => $user->id, 'type' => 'opinion_new', 'url' => '/feedback-results/opinions?type=problem&st=new']);
    $his   = AppNotification::create(['user_id' => $other->id, 'type' => 'opinion_new', 'url' => '/secret']);

    $this->actingAs($user)->get(route('notifications.open', $mine->id))
        ->assertRedirect('/feedback-results/opinions?type=problem&st=new');
    expect($mine->fresh()->read_at)->not->toBeNull();

    $this->actingAs($user)->get(route('notifications.open', $his->id))
        ->assertRedirect(route('notifications.index'));
    expect($his->fresh()->read_at)->toBeNull();

    auth()->logout();
    $this->get(route('notifications.open', $mine->id))->assertRedirect(route('login'));
});

it('زرّ «تفعيل الإشعارات» في الجرس: بالمفتاح العام حين تعمل الميزة، ويغيب بلا مفتاحين، ويعرف جهاز الجلسة', function () {
    $gov  = Governorate::factory()->create();
    $user = pushUser($gov);

    \Livewire\Livewire::actingAs($user)->test(\App\Livewire\Notifications\Bell::class)
        ->assertSeeHtml('x-data="pushToggle"')
        ->assertSeeHtml('data-key="pub"')
        ->assertSeeHtml('data-registered="0"')
        ->assertSeeHtml('data-subscribe="'.route('push.subscribe').'"');

    session([PushSubscriptionController::SESSION_KEY => 'abc']);
    \Livewire\Livewire::actingAs($user)->test(\App\Livewire\Notifications\Bell::class)
        ->assertSeeHtml('data-registered="1"');

    config(['webpush.private_key' => '']);
    \Livewire\Livewire::actingAs($user)->test(\App\Livewire\Notifications\Bell::class)
        ->assertDontSeeHtml('pushToggle');
});

it('«أُعيد فتحه» يرنّ على غير كاتب الإجراء', function () {
    $gov = Governorate::factory()->create();
    $a   = pushUser($gov);
    $b   = pushUser($gov);
    pushDevice($a, 'https://fcm.googleapis.com/fcm/send/a');
    pushDevice($b, 'https://fcm.googleapis.com/fcm/send/b');
    $rating = FeedbackRating::factory()->create(['office_id' => pushOffice($gov)->id, 'notes' => 'ملاحظة']);
    $this->gateway->sent = [];   // رنين «جديد» للاثنين — المقصود هنا إعادة الفتح

    OpinionActions::record($a, 'rating', $rating->id, 'تم', OpinionActions::DONE);
    OpinionActions::record($a, 'rating', $rating->id, 'عاد', OpinionActions::IN_PROGRESS);

    expect($this->gateway->sent)->toHaveCount(1)
        ->and($this->gateway->sent[0]['endpoints'])->toBe(['https://fcm.googleapis.com/fcm/send/b']);
});

it('يرنّ في أي وقت افتراضياً (٣ فجراً) — ولا رنين بلا مفتاحين، والتنبيه باقٍ في الجرس', function () {
    $gov  = Governorate::factory()->create();
    $user = pushUser($gov);
    pushDevice($user);
    $office = pushOffice($gov);

    // الافتراضي كما في ملف الإعدادات نفسه (لا نسخة منه هنا)
    $file = require config_path('webpush.php');
    config(['webpush.quiet_from' => $file['quiet_from'], 'webpush.quiet_to' => $file['quiet_to']]);
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 01:00:00', 'UTC'));   // ٣ فجراً بالقاهرة
    FeedbackMessage::factory()->create(['type' => 'problem', 'office_id' => $office->id, 'governorate_id' => $gov->id, 'body' => 'ليلاً']);
    expect($this->gateway->sent)->toHaveCount(1);
    $this->gateway->sent = [];

    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 09:00:00', 'UTC'));
    config(['webpush.private_key' => null]);
    FeedbackMessage::factory()->create(['type' => 'behavior', 'office_id' => $office->id, 'governorate_id' => $gov->id, 'body' => 'بلا مفاتيح']);
    expect($this->gateway->sent)->toBe([])
        ->and(AppNotification::where('user_id', $user->id)->count())->toBe(2);
});

it('ساعات الهدوء إن شُغِّلت من .env: ٢٢:٠٠ حتى ٧:٥٩ بتوقيت القاهرة، والمطفأة لا تحجب', function () {
    expect(PushSender::isQuiet(\Carbon\CarbonImmutable::parse('2026-12-14 03:00', 'Africa/Cairo')))->toBeFalse();
    config(['webpush.quiet_from' => 22, 'webpush.quiet_to' => 8]);
    $at = fn (string $cairo) => \Carbon\CarbonImmutable::parse("2026-12-14 {$cairo}", 'Africa/Cairo');

    expect(PushSender::isQuiet($at('21:59')))->toBeFalse()
        ->and(PushSender::isQuiet($at('22:00')))->toBeTrue()
        ->and(PushSender::isQuiet($at('07:59')))->toBeTrue()
        ->and(PushSender::isQuiet($at('08:00')))->toBeFalse();
});

it('التنبيه القائم غير المقروء لا يرنّ ثانيةً', function () {
    $gov  = Governorate::factory()->create();
    $user = pushUser($gov);
    pushDevice($user);
    $msg = FeedbackMessage::factory()->create(['type' => 'problem', 'office_id' => pushOffice($gov)->id, 'governorate_id' => $gov->id, 'body' => 'مشكلة']);
    expect($this->gateway->sent)->toHaveCount(1);

    // الحدث نفسه مرة ثانية (المفتاح نفسه وغير مقروء)
    $send = new ReflectionMethod(OpinionNotifications::class, 'send');
    $send->invoke(null, $user, OpinionNotifications::NEW, 'problem', $msg->id, []);

    expect($this->gateway->sent)->toHaveCount(1);
});

it('الاشتراك المنتهي يُحذف والباقي يبقى', function () {
    $gov  = Governorate::factory()->create();
    $user = pushUser($gov);
    $dead = pushDevice($user, 'https://fcm.googleapis.com/fcm/send/dead');
    $live = pushDevice($user, 'https://web.push.apple.com/live');
    $this->gateway->expire = [$dead->endpoint];

    FeedbackMessage::factory()->create(['type' => 'needs', 'office_id' => pushOffice($gov)->id, 'governorate_id' => $gov->id, 'body' => 'احتياج']);

    expect(PushSubscription::pluck('endpoint')->all())->toBe([$live->endpoint]);
});

it('تسجيل الجهاز: لصاحب التنبيهات وحده، ولخدمات الإشعارات المعروفة وحدها، والجهاز لآخر من دخل عليه', function () {
    $gov   = Governorate::factory()->create();
    $user  = pushUser($gov);
    $other = pushUser($gov);
    $plain = User::factory()->create();
    $body  = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/xyz', 'keys' => ['p256dh' => 'P', 'auth' => 'A']];

    $this->actingAs($plain)->postJson(route('push.subscribe'), $body)->assertForbidden();

    foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://evil.com/fcm.googleapis.com', 'https://fcm.googleapis.com.evil.com/x', 'https://fcm.googleapis.com:8443/x', 'https://notfcm.googleapis.com/x'] as $bad) {
        $this->actingAs($user)->postJson(route('push.subscribe'), ['endpoint' => $bad] + $body)->assertStatus(422);
    }
    expect(PushSubscription::count())->toBe(0);

    $this->actingAs($user)->postJson(route('push.subscribe'), $body)->assertOk();
    $this->actingAs($user)->postJson(route('push.subscribe'), ['endpoint' => 'https://web.push.apple.com/abc'] + $body)->assertOk();
    expect(PushSubscription::where('user_id', $user->id)->count())->toBe(2);

    // جهازٌ مشترك: الدخول الآخر يأخذ الاشتراك لا يُكرّره
    $this->actingAs($other)->postJson(route('push.subscribe'), $body)->assertOk();
    expect(PushSubscription::where('endpoint_hash', PushSubscription::hashOf($body['endpoint']))->value('user_id'))->toBe($other->id)
        ->and(PushSubscription::count())->toBe(2);

    config(['webpush.public_key' => null]);
    $this->actingAs($user)->postJson(route('push.subscribe'), $body)->assertNotFound();
});

it('إلغاء الجهاز يمسّ اشتراك صاحبه وحده، والخروج يحذف جهاز الجلسة', function () {
    $gov   = Governorate::factory()->create();
    $user  = pushUser($gov);
    $other = pushUser($gov);
    $mine   = pushDevice($user, 'https://fcm.googleapis.com/fcm/send/mine');
    $theirs = pushDevice($other, 'https://fcm.googleapis.com/fcm/send/theirs');

    $this->actingAs($user)->deleteJson(route('push.unsubscribe'), ['endpoint' => $theirs->endpoint])->assertOk();
    expect(PushSubscription::whereKey($theirs->id)->exists())->toBeTrue();

    $this->actingAs($user)->deleteJson(route('push.unsubscribe'), ['endpoint' => $mine->endpoint])->assertOk();
    expect(PushSubscription::whereKey($mine->id)->exists())->toBeFalse();

    // الخروج: الجهاز المسجَّل في هذه الجلسة (من مسار التسجيل نفسه) يُحذف، وجهازه الآخر يبقى
    $elsewhere = pushDevice($other, 'https://web.push.apple.com/elsewhere');
    $this->actingAs($other)->postJson(route('push.subscribe'), ['endpoint' => $theirs->endpoint, 'keys' => ['p256dh' => 'P', 'auth' => 'A']])->assertOk();
    $this->post(route('logout'));
    expect(PushSubscription::where('endpoint_hash', $theirs->endpoint_hash)->exists())->toBeFalse()
        ->and(PushSubscription::whereKey($elsewhere->id)->exists())->toBeTrue();
});

it('رقم أيقونة التطبيق: الإشعار يحمل غير المقروء عند صاحبه، والجرس يحدّثه، والخروج يمسحه', function () {
    $gov   = Governorate::factory()->create();
    $user  = pushUser($gov);
    $other = pushUser($gov);
    AppNotification::create(['user_id' => $user->id, 'type' => 'opinion_new', 'read_at' => now()]);
    AppNotification::create(['user_id' => $user->id, 'type' => 'opinion_new']);
    AppNotification::create(['user_id' => $other->id, 'type' => 'opinion_new']);
    $n = AppNotification::create(['user_id' => $user->id, 'type' => 'opinion_new', 'data' => ['kind' => 'problem', 'tab' => 'problem', 'id' => 1]]);

    expect(PushSender::payload($n)['unread'])->toBe(2);

    \Livewire\Livewire::actingAs($user)->test(\App\Livewire\Notifications\Bell::class)
        ->assertSeeHtml('navigator.setAppBadge(n)');

    auth()->logout();
    $this->get(route('login'))->assertSee('navigator.clearAppBadge()', false);
});
