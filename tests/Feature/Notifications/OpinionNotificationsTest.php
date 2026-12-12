<?php

use App\Models\AppNotification;
use App\Models\FeedbackDigitalRating;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\OpinionActions;
use App\Support\Notifications\Notifier;
use App\Support\Notifications\OpinionNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** تنبيهات «الإجراء المتخذ» — المرحلة ٢: جديد · أُعيد فتحه · متأخر · الإغلاق التلقائي. */
function ntfUser(Governorate $gov, array $extra = [], bool $muted = false): User
{
    $user = User::factory()->create(['notifications_muted' => $muted]);
    $user->givePermissionTo(array_merge(
        [FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::NOTIFICATIONS],
        $extra,
    ));
    $user->governorates()->sync([$gov->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function ntfOffice(Governorate $gov): Office
{
    return Office::factory()->public()->create(['governorate_id' => $gov->id]);
}

function ntfRating(Office $office, ?DateTimeInterface $at = null): FeedbackRating
{
    return FeedbackRating::factory()->create(array_filter([
        'office_id' => $office->id, 'notes' => 'ملاحظة', 'created_at' => $at,
    ]));
}

function ntfKeys(User $user): array
{
    return AppNotification::where('user_id', $user->id)->pluck('subject_key')->all();
}

it('رأيٌ جديد ينبّه مَن يستطيع التصرّف فيه وحده: الصلاحية والنطاق والكتم', function () {
    $gov   = Governorate::factory()->create();
    $other = Governorate::factory()->create();

    $inScope   = ntfUser($gov);
    $outScope  = ntfUser($other);
    $muted     = ntfUser($gov, muted: true);
    $noNotify  = User::factory()->create();
    $noNotify->givePermissionTo([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS]);
    $noNotify->governorates()->sync([$gov->id]);
    $noWrite = User::factory()->create();
    $noWrite->givePermissionTo([FeedbackAccess::OPINIONS, FeedbackAccess::NOTIFICATIONS]);
    $noWrite->governorates()->sync([$gov->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $rating = ntfRating(ntfOffice($gov));
    $key    = "new:rating:{$rating->id}";

    expect(ntfKeys($inScope))->toBe([$key])
        ->and(AppNotification::where('user_id', $inScope->id)->first()->type)->toBe('opinion_new')
        ->and(AppNotification::where('user_id', $inScope->id)->first()->data)->toMatchArray(['kind' => 'rating', 'tab' => 'rating', 'id' => $rating->id])
        ->and(ntfKeys($outScope))->toBe([])      // محافظة غيره
        ->and(ntfKeys($muted))->toBe([])         // مكتوم
        ->and(ntfKeys($noNotify->fresh()))->toBe([])   // بلا صلاحية الاستلام
        ->and(ntfKeys($noWrite->fresh()))->toBe([]);   // لا يكتب إجراءً فلا ينفعه
});

it('السوبر أدمن يُنبَّه بلا صلاحية صريحة، ويكتمه من مفتاحه لا من الصلاحية', function () {
    $gov = Governorate::factory()->create();
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('super-admin'));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $a = ntfRating(ntfOffice($gov));
    expect(ntfKeys($admin))->toBe(["new:rating:{$a->id}"]);

    Notifier::setMuted($admin, true);
    ntfRating(ntfOffice($gov));
    expect(AppNotification::where('user_id', $admin->id)->count())->toBe(1);
});

it('الخدمات الإلكترونية تُنبّه لمن كتب نصاً وحده، وبنوعٍ لكل نص', function () {
    $gov  = Governorate::factory()->create();
    $user = ntfUser($gov);
    $office = ntfOffice($gov);

    FeedbackDigitalRating::factory()->create(['office_id' => $office->id, 'q204' => null, 'q210' => null]);
    expect(ntfKeys($user))->toBe([]);

    $withText = FeedbackDigitalRating::factory()->create(['office_id' => $office->id, 'q204' => 'مشكلة', 'q210' => null]);
    expect(ntfKeys($user))->toBe(["new:digital_problem:{$withText->id}"]);
});

it('كتابة إجراء تُغلق تنبيهات الرأي عند الجميع', function () {
    $gov = Governorate::factory()->create();
    $a   = ntfUser($gov);
    $b   = ntfUser($gov);
    $rating = ntfRating(ntfOffice($gov));
    expect(Notifier::unreadCount($a))->toBe(1)->and(Notifier::unreadCount($b))->toBe(1);

    OpinionActions::record($a, 'rating', $rating->id, 'تم التواصل', 'in_progress');

    expect(Notifier::unreadCount($a))->toBe(0)->and(Notifier::unreadCount($b))->toBe(0);
});

it('إعادة فتح رأيٍ منتهٍ تنبّه الباقين لا كاتب الإجراء، ولا تنبّه إن لم يكن منتهياً', function () {
    $gov = Governorate::factory()->create();
    $a   = ntfUser($gov);
    $b   = ntfUser($gov);
    $rating = ntfRating(ntfOffice($gov));

    OpinionActions::record($a, 'rating', $rating->id, 'قيد الإجراء', 'in_progress');
    expect(AppNotification::where('type', 'opinion_reopened')->count())->toBe(0);   // لم يكن منتهياً

    OpinionActions::record($a, 'rating', $rating->id, 'تم الحل', 'done');
    OpinionActions::record($b, 'rating', $rating->id, 'عاد المواطن', 'in_progress');

    $reopened = AppNotification::where('type', 'opinion_reopened')->get();
    expect($reopened)->toHaveCount(1)
        ->and($reopened->first()->user_id)->toBe($a->id)      // لا كاتب الإجراء (b)
        ->and($reopened->first()->subject_key)->toBe("reopen:rating:{$rating->id}")
        ->and($reopened->first()->read_at)->toBeNull();

    // إجراءٌ تالٍ يغلقه
    OpinionActions::record($a, 'rating', $rating->id, 'تمت المعالجة', 'done');
    expect(Notifier::unreadCount($a))->toBe(0);
});

it('التأخير: رأيٌ مضى عليه أسبوع بلا إجراء يُنبَّه به مرة واحدة فقط', function () {
    $gov  = Governorate::factory()->create();
    $user = ntfUser($gov);
    $off  = ntfOffice($gov);

    $late   = ntfRating($off, now()->subDays(10));
    $young  = ntfRating($off, now()->subDays(3));
    $ancient = ntfRating($off, now()->subDays(60));      // خارج النافذة (تمنع سيل أول تشغيل)
    $acted  = ntfRating($off, now()->subDays(10));
    OpinionActions::record($user, 'rating', $acted->id, 'تم', 'done');
    AppNotification::query()->delete();                  // نبدأ من تنبيهات التأخير وحدها

    expect(OpinionNotifications::notifyLate())->toBe(1)
        ->and(ntfKeys($user))->toBe(["late:rating:{$late->id}"])
        ->and(AppNotification::first()->type)->toBe('opinion_late');

    // يوم تالٍ: لا تكرار، ولو قُرئ التنبيه
    Notifier::markAllRead($user);
    expect(OpinionNotifications::notifyLate())->toBe(0)
        ->and(AppNotification::count())->toBe(1);

    $this->artisan('opinions:notify-late')->assertSuccessful();
});

it('التأخير يحترم النطاق والكتم والصلاحية', function () {
    $gov   = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    $in    = ntfUser($gov);
    $out   = ntfUser($other);
    $muted = ntfUser($gov, muted: true);

    ntfRating(ntfOffice($gov), now()->subDays(10));
    AppNotification::query()->delete();

    OpinionNotifications::notifyLate();

    expect(Notifier::unreadCount($in))->toBe(1)
        ->and(Notifier::unreadCount($out))->toBe(0)
        ->and(Notifier::unreadCount($muted))->toBe(0);
});

it('فشل التنبيه لا يُسقط المنادي', function () {
    $ran = false;
    OpinionNotifications::guarded(function () use (&$ran) {
        $ran = true;
        throw new RuntimeException('boom');
    });

    expect($ran)->toBeTrue();
});
