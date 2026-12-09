<?php

use App\Livewire\Feedback\Satisfaction;
use App\Livewire\FeedbackResults\SatisfactionSummary;
use App\Models\FeedbackRejectedAttempt;
use App\Models\FeedbackSatisfaction;
use App\Models\User;
use App\Services\FeedbackGate;
use App\Support\FeedbackDevice;
use App\Support\FeedbackResults\SatisfactionReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * «رضاك عن الخدمة» — عشر نجوم بلا هوية ولا مقر ولا IP، وتقرير «مدى رضا المواطن».
 * ورقة المواصفات: ١–٤ سلبي · ٥ محايد · ٦–١٠ إيجابي، والمؤشر = (المتوسط − ١) ÷ ٩ × ١٠٠.
 */
function satForm(string $device = 'dddddddddddddddddddddddddddddddd')
{
    return Livewire::withCookies([FeedbackDevice::COOKIE => $device])->test(Satisfaction::class);
}

function satAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

/** يضيف تقييمات بالعدد لكل درجة: [الدرجة ← العدد]. */
function satSeed(array $counts, ?string $at = null): void
{
    foreach ($counts as $score => $count) {
        for ($i = 0; $i < $count; $i++) {
            FeedbackSatisfaction::factory()->create(['score' => $score] + ($at ? ['created_at' => $at] : []));
        }
    }
}

it('الرئيسية فيها الكارت بعد «تقييم الخدمات الإلكترونية»', function () {
    $html = $this->get(route('feedback'))->assertOk()->assertSee('مدى رضائك بشكل عام')->getContent();

    expect(strpos($html, route('feedback.digital')))->toBeLessThan(strpos($html, route('feedback.satisfaction')));
});

it('الصفحة عشر نجوم بلا خانة هوية ولا مقر، وتُصدر رمز الجهاز', function () {
    $this->get(route('feedback.satisfaction'))->assertOk()
        ->assertSee('مدى رضائك')->assertSee('غير راضٍ تماماً')->assertSee('راضٍ تماماً')
        ->assertDontSeeHtml('wire:model.live="governorate_id"')
        ->assertDontSeeHtml('wire:model.live="national_id"')
        ->assertDontSeeHtml('wire:model.live="phone"')
        ->assertCookie(FeedbackDevice::COOKIE);
});

it('الإرسال يحفظ الدرجة والرمز فقط', function () {
    satForm()->set('score', 7)->call('submit')->assertSet('submitted', true);

    $row = FeedbackSatisfaction::sole();
    expect($row->score)->toBe(7)->and($row->device_token)->toBe('dddddddddddddddddddddddddddddddd');
    expect(\Illuminate\Support\Facades\Schema::getColumnListing('feedback_satisfactions'))
        ->toBe(['id', 'score', 'device_token', 'created_at', 'updated_at']);   // لا اسم ولا هاتف ولا IP ولا مقر
});

it('بلا درجة أو بدرجة خارج السلّم لا يُحفظ شيء', function (mixed $score) {
    satForm()->set('score', $score)->call('submit')->assertHasErrors('score');

    expect(FeedbackSatisfaction::count())->toBe(0);
})->with([null, 0, 11, -3]);

it('تقييمٌ واحد لكل جهاز خلال المدة، وبعدها يُسمح', function () {
    satForm()->set('score', 9)->call('submit');

    satForm()->set('score', 2)->call('submit')->assertSet('blocked', true)->assertSet('submitted', false);
    expect(FeedbackSatisfaction::count())->toBe(1);

    $this->travel((int) config('feedback.window_days') + 1)->days();
    satForm()->set('score', 2)->call('submit')->assertSet('submitted', true);
    expect(FeedbackSatisfaction::count())->toBe(2);
});

it('جهاز آخر لا يُحجب بتقييم غيره', function () {
    satForm('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa')->set('score', 9)->call('submit');

    satForm('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb')->set('score', 4)->call('submit')->assertSet('submitted', true);
    expect(FeedbackSatisfaction::count())->toBe(2);
});

it('الحجب يظهر من فتح الصفحة بلا تسجيل رفض، وتكرار الإرسال يُسجَّل مرة بلا IP ولا متصفح', function () {
    $stale = satForm();   // صفحة فُتحت قبل أن يُرسل الجهاز نفسه من تبويبٍ آخر
    satForm()->set('score', 9)->call('submit');

    satForm()->assertSet('blocked', true);
    expect(FeedbackRejectedAttempt::count())->toBe(0);

    $stale->set('score', 5)->call('submit')->call('submit');

    $rejected = FeedbackRejectedAttempt::sole();
    expect($rejected->type)->toBe('satisfaction')->and($rejected->reason)->toBe('duplicate_window')
        ->and($rejected->ip_address)->toBeNull()->and($rejected->user_agent)->toBeNull()->and($rejected->device_token)->toBeNull();
});

it('بلا رمز جهاز لا يُحجب أحد (الشرط الفارغ يطابق كل الصفوف)', function () {
    FeedbackSatisfaction::factory()->create(['device_token' => '']);   // صفٌّ بلا رمز فعلي

    expect(app(FeedbackGate::class)->satisfactionRetryDate(null))->toBeNull()
        ->and(app(FeedbackGate::class)->satisfactionRetryDate(''))->toBeNull();
});

it('المصيدة تُظهر «شكراً» بلا حفظ', function () {
    satForm()->set('score', 8)->set('website', 'spam.example')->call('submit')->assertSet('submitted', true);

    expect(FeedbackSatisfaction::count())->toBe(0)
        ->and(FeedbackRejectedAttempt::sole()->reason)->toBe('honeypot');
});

it('سقف الـIP اليومي يوقف السيل ولو تغيّر رمز الجهاز', function () {
    config(['feedback.ip_max_per_day_per_office' => 2, 'feedback.ip_max_per_minute' => 100]);
    RateLimiter::clear('feedback:satisfaction:127.0.0.1');

    foreach (['a', 'b'] as $i => $c) {
        satForm(str_repeat($c, 32))->set('score', 6)->call('submit')->assertSet('submitted', true);
    }

    satForm(str_repeat('c', 32))->set('score', 6)->call('submit')->assertHasErrors('gate')->assertSet('submitted', false);
    expect(FeedbackSatisfaction::count())->toBe(2)
        ->and(FeedbackRejectedAttempt::sole()->reason)->toBe('ip_daily_cap');
});

/* ===== التقرير — معادلات الورقة بمثالها المحلول ===== */

it('مثال الورقة المحلول: ١٢٤٠ تقييماً ← متوسط 7.2 · رضا 80.6% · مؤشر 68.9', function () {
    $report = SatisfactionReport::summarize([1 => 40, 2 => 25, 3 => 35, 4 => 50, 5 => 90, 6 => 120, 7 => 210, 8 => 280, 9 => 250, 10 => 140]);

    expect($report['n'])->toBe(1240)
        ->and($report['mean'])->toBe(7.2)
        ->and($report['satisfiedPct'])->toBe(80.6)
        ->and($report['index'])->toBe(68.9)
        ->and($report['categories']['dissatisfied']['pct'])->toBe(12.1)
        ->and($report['categories']['neutral']['pct'])->toBe(7.3)
        ->and($report['categories']['very_satisfied']['pct'])->toBe(31.5)
        ->and($report['distribution'][8]['pct'])->toBe(22.6);
});

it('حدّا السلّم: كلهم 1 ← مؤشر 0 · كلهم 10 ← مؤشر 100 · الخمسة محايدة لا راضية', function () {
    expect(SatisfactionReport::summarize([1 => 5])['index'])->toBe(0.0)
        ->and(SatisfactionReport::summarize([10 => 5])['index'])->toBe(100.0)
        ->and(SatisfactionReport::summarize([5 => 10])['satisfiedPct'])->toBe(0.0)
        ->and(SatisfactionReport::summarize([6 => 10])['satisfiedPct'])->toBe(100.0);
});

it('بلا تقييمات لا قسمة على صفر', function () {
    $r = SatisfactionReport::summarize([]);

    expect($r['n'])->toBe(0)->and($r['mean'])->toBeNull()->and($r['index'])->toBeNull()->and($r['satisfiedPct'])->toBeNull();
});

it('الخلية بأقل من ٣٠ تقييماً تُعلَّم صغيرة، وبـ٣٠ لا', function () {
    expect(SatisfactionReport::summarize([8 => 29])['small'])->toBeTrue()
        ->and(SatisfactionReport::summarize([8 => 30])['small'])->toBeFalse();
});

it('الاتجاه الشهري يفصل الشهور، وفلتر الفترة بحدود يوم القاهرة', function () {
    satSeed([8 => 3], '2026-10-15 10:00:00');
    satSeed([4 => 2], '2026-11-15 10:00:00');

    $all = (new SatisfactionReport('2026-10-01', '2026-11-30'))->all();
    expect(collect($all['monthly'])->pluck('month')->all())->toBe(['2026-10', '2026-11'])
        ->and($all['n'])->toBe(5);

    // يوم النهاية يدخل كاملاً — ٢٣:٣٠ بالقاهرة هي ٢١:٣٠ UTC في اليوم نفسه
    FeedbackSatisfaction::factory()->create(['score' => 10, 'created_at' => '2026-11-30 21:30:00']);
    expect((new SatisfactionReport('2026-11-30', '2026-11-30'))->all()['n'])->toBe(1);
});

it('صندوق جودة البيانات يعدّ التكرارات المرفوضة', function () {
    $stale = satForm();
    satForm()->set('score', 9)->call('submit');
    $stale->set('score', 9)->call('submit');

    expect((new SatisfactionReport)->all()['duplicates'])->toBe(1);
});

/* ===== الشاشة الإدارية ===== */

it('الشاشة للسوبر أدمن وحده', function () {
    $this->get(route('feedback-results.satisfaction'))->assertRedirect();   // بلا دخول

    $limited = User::factory()->create();
    $this->actingAs($limited)->get(route('feedback-results.satisfaction'))->assertForbidden();

    Livewire::actingAs($limited)->test(SatisfactionSummary::class)->assertForbidden();   // حارس mount خلف الراوت
});

it('الشاشة تعرض الأرقام الثلاثة معاً وبجانبها ن، والتعريف والحدود', function () {
    satSeed([1 => 4, 5 => 6, 8 => 30, 10 => 60]);

    Livewire::actingAs(satAdmin())->test(SatisfactionSummary::class)
        ->assertSee('نسبة الرضا (6–10)')->assertSee('المؤشر من 100')->assertSee('المتوسط من 10')
        ->assertSee('ن = 100')->assertSee('من 1 إلى 4 سلبي')->assertSee('وليس عينة عشوائية')
        ->assertDontSee('هامش الخطأ');
});

it('بلا بيانات تُعرض رسالة لا أصفار', function () {
    Livewire::actingAs(satAdmin())->test(SatisfactionSummary::class)->assertSee(__('home.fr_no_data'));
});

it('تاريخ تالف من الرابط يُهمَل، والمقلوب يُعدَّل', function () {
    satSeed([8 => 2], '2026-11-10 10:00:00');

    Livewire::actingAs(satAdmin())->withQueryParams(['from' => 'not-a-date', 'to' => '2026-13-45'])
        ->test(SatisfactionSummary::class)->assertSee('ن = 2');

    Livewire::actingAs(satAdmin())->test(SatisfactionSummary::class)
        ->set('dateFrom', '2026-11-30')->set('dateTo', '2026-11-01')->assertSee('ن = 2');
});
