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
 * «مدى رضائك بشكل عام» — عشر نجوم + المحافظة والمقر والهاتف (إلزامية)، وتقرير «مدى رضا المواطن».
 * ورقة المواصفات: ١–٤ سلبي · ٥ محايد · ٦–١٠ إيجابي، والمؤشر = (المتوسط − ١) ÷ ٩ × ١٠٠.
 */
const SAT_PHONE = '01012345678';

/** الفورم من جهاز بعينه وقد اختير المقر وكُتب الهاتف. */
function satForm(?\App\Models\Office $office = null, string $device = 'dddddddddddddddddddddddddddddddd', string $phone = SAT_PHONE)
{
    $office ??= \App\Models\Office::factory()->public()->create();

    return Livewire::withCookies([FeedbackDevice::COOKIE => $device])->test(Satisfaction::class)
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id)
        ->set('phone', $phone);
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

it('الصفحة فيها المحافظة والهاتف بلا اسم ولا رقم قومي، وتُصدر رمز الجهاز', function () {
    $this->get(route('feedback.satisfaction'))->assertOk()
        ->assertSee('مدى رضائك')->assertSee('المحافظة')->assertSee('رقم الهاتف المحمول')
        ->assertSeeHtml('wire:model.live="governorate_id"')
        ->assertSeeHtml('wire:model.live.debounce.600ms="phone"')
        ->assertDontSeeHtml('wire:model="name"')
        ->assertDontSeeHtml('wire:model.live.debounce.600ms="national_id"')
        ->assertCookie(FeedbackDevice::COOKIE);
});

it('النجوم ظاهرة من أول الصفحة مع المقر والهاتف، وتختفي عند الحجب', function () {
    Livewire::test(Satisfaction::class)->assertSee('غير راضٍ تماماً');

    $office = \App\Models\Office::factory()->public()->create();
    satForm($office)->set('score', 9)->call('submit');
    satForm($office)->assertSet('gateBlocked', true)->assertDontSee('غير راضٍ تماماً');
});

it('الإرسال يحفظ الدرجة والمقر والهاتف ورمز الجهاز، والمحافظة من المقر', function () {
    $office = \App\Models\Office::factory()->public()->create();

    satForm($office)->set('score', 7)->call('submit')->assertSet('submitted', true);

    $row = FeedbackSatisfaction::sole();
    expect($row->score)->toBe(7)->and($row->office_id)->toBe($office->id)
        ->and($row->governorate_id)->toBe($office->governorate_id)
        ->and($row->phone)->toBe(SAT_PHONE)
        ->and($row->device_token)->toBe('dddddddddddddddddddddddddddddddd');
});

it('الهاتف إلزامي وبصيغة مصرية صحيحة', function (string $phone) {
    satForm(null, 'dddddddddddddddddddddddddddddddd', $phone)->set('score', 7)->call('submit')->assertHasErrors('phone');

    expect(FeedbackSatisfaction::count())->toBe(0);
})->with(['', '123', '01312345678', '0101234567a']);

it('المقر إلزامي ولا يُقبل مقر غير ظاهر للمواطن', function () {
    Livewire::test(Satisfaction::class)->set('phone', SAT_PHONE)->set('score', 7)->call('submit')
        ->assertHasErrors(['governorate_id', 'office_id']);

    $hidden = \App\Models\Office::factory()->create();   // نوعه غير عام
    satForm($hidden)->set('score', 7)->call('submit')->assertHasErrors('office_id');
    expect(FeedbackSatisfaction::count())->toBe(0);
});

it('بلا درجة أو بدرجة خارج السلّم لا يُحفظ شيء', function (mixed $score) {
    satForm()->set('score', $score)->call('submit')->assertHasErrors('score');

    expect(FeedbackSatisfaction::count())->toBe(0);
})->with([null, 0, 11, -3]);

it('تقييمٌ واحد لكل مقر خلال المدة بالجهاز أو الهاتف، وبعدها يُسمح', function () {
    $office = \App\Models\Office::factory()->public()->create();
    satForm($office)->set('score', 9)->call('submit');

    satForm($office, 'dddddddddddddddddddddddddddddddd', '01112345678')->assertSet('gateBlocked', true);   // الجهاز نفسه وهاتف آخر
    satForm($office, str_repeat('b', 32))->assertSet('gateBlocked', true);                                  // الهاتف نفسه وجهاز آخر
    satForm($office)->set('score', 2)->call('submit')->assertSet('submitted', false);
    expect(FeedbackSatisfaction::count())->toBe(1);

    $this->travel((int) config('feedback.window_days') + 1)->days();
    satForm($office)->set('score', 2)->call('submit')->assertSet('submitted', true);
    expect(FeedbackSatisfaction::count())->toBe(2);
});

it('جهاز وهاتف آخران، أو مقرٌّ آخر، لا يُحجبان بتقييم غيرهما', function () {
    $office = \App\Models\Office::factory()->public()->create();
    satForm($office, str_repeat('a', 32))->set('score', 9)->call('submit');

    satForm($office, str_repeat('b', 32), '01112345678')->set('score', 4)->call('submit')->assertSet('submitted', true);
    satForm(null, str_repeat('a', 32))->set('score', 4)->call('submit')->assertSet('submitted', true);   // مقر آخر بالجهاز والهاتف نفسيهما
    expect(FeedbackSatisfaction::count())->toBe(3);
});

it('الحجب يُسجَّل عند دخوله من اختيار المقر، وكل رفض بالمقر والهاتف', function () {
    $office = \App\Models\Office::factory()->public()->create();
    $stale = satForm($office);   // صفحة فُتحت قبل أن يُرسل الجهاز نفسه من تبويبٍ آخر
    satForm($office)->set('score', 9)->call('submit');
    expect(FeedbackRejectedAttempt::count())->toBe(0);

    satForm($office)->assertSet('gateBlocked', true);   // الفحص التفاعلي كباقي الفورمات: يُسجَّل دخول الحجب مرة
    $stale->set('score', 5)->call('submit');

    $rejected = FeedbackRejectedAttempt::all();
    expect($rejected)->toHaveCount(2)
        ->and($rejected->pluck('type')->unique()->all())->toBe(['satisfaction'])
        ->and($rejected->pluck('reason')->unique()->all())->toBe(['duplicate_window'])
        ->and($rejected->pluck('office_id')->unique()->all())->toBe([$office->id])
        ->and($rejected->pluck('phone')->filter()->unique()->values()->all())->toBe([SAT_PHONE]);   // الفحص التفاعلي يسبق كتابة الهاتف فيُسجَّل بلا هاتف
});

it('المصيدة تُظهر «شكراً» بلا حفظ', function () {
    satForm()->set('score', 8)->set('website', 'spam.example')->call('submit')->assertSet('submitted', true);

    expect(FeedbackSatisfaction::count())->toBe(0)
        ->and(FeedbackRejectedAttempt::sole()->reason)->toBe('honeypot');
});

it('سقف الـIP اليومي لكل مقر يوقف السيل ولو تغيّر الجهاز والهاتف', function () {
    config(['feedback.ip_max_per_day_per_office' => 2, 'feedback.ip_max_per_minute' => 100]);
    $office = \App\Models\Office::factory()->public()->create();
    RateLimiter::clear('feedback:office:127.0.0.1:'.$office->id);

    foreach (['a' => '01012345671', 'b' => '01012345672'] as $c => $phone) {
        satForm($office, str_repeat($c, 32), $phone)->set('score', 6)->call('submit')->assertSet('submitted', true);
    }

    satForm($office, str_repeat('c', 32), '01012345673')->set('score', 6)->call('submit')->assertHasErrors('gate')->assertSet('submitted', false);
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
    $office = \App\Models\Office::factory()->public()->create();
    $stale = satForm($office);
    satForm($office)->set('score', 9)->call('submit');
    $stale->set('score', 9)->call('submit');

    expect((new SatisfactionReport)->all()['duplicates'])->toBe(1);
});

/* ===== الشاشة الإدارية ===== */

it('الشاشة بـfeedback.view ونطاق المحافظات، وبلا الصلاحية ٤٠٣', function () {
    $this->get(route('feedback-results.satisfaction'))->assertRedirect();   // بلا دخول

    $limited = User::factory()->create();
    $this->actingAs($limited)->get(route('feedback-results.satisfaction'))->assertForbidden();
    Livewire::actingAs($limited)->test(SatisfactionSummary::class)->assertForbidden();   // حارس mount

    // صاحب «آراء المواطنين» وحدها لا يفتحها (الأرقام بصلاحية العرض)
    $opinions = User::factory()->create();
    $opinions->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('feedback.opinions', 'web'));
    $this->actingAs($opinions->fresh())->get(route('feedback-results.satisfaction'))->assertForbidden();

    $viewer = User::factory()->create();
    $viewer->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('feedback.view', 'web'));
    $this->actingAs($viewer->fresh())->get(route('feedback-results.satisfaction'))->assertOk();
});

/** مشرف بـfeedback.view مربوط بمحافظات بعينها. */
function satViewer(array $governorates): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('feedback.view', 'web'));
    $user->governorates()->sync(collect($governorates)->pluck('id')->all());
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

/** تقييمات بمقر بعينه: [الدرجة ← العدد]. */
function satSeedAt(\App\Models\Office $office, array $counts): void
{
    foreach ($counts as $score => $count) {
        FeedbackSatisfaction::factory()->count($count)->create(['score' => $score, 'office_id' => $office->id, 'governorate_id' => $office->governorate_id]);
    }
}

it('المشرف يرى أرقام محافظاته وحدها، والسوبر أدمن الكل', function () {
    $mine = \App\Models\Governorate::factory()->create();
    $other = \App\Models\Governorate::factory()->create();
    satSeedAt(\App\Models\Office::factory()->public()->create(['governorate_id' => $mine->id]), [10 => 3]);
    satSeedAt(\App\Models\Office::factory()->public()->create(['governorate_id' => $other->id]), [1 => 7]);

    expect((new SatisfactionReport(user: satViewer([$mine])))->all()['n'])->toBe(3)
        ->and((new SatisfactionReport(user: satViewer([])))->all()['n'])->toBe(0)         // بلا محافظات = لا شيء
        ->and((new SatisfactionReport(user: satAdmin()))->all()['n'])->toBe(10)
        ->and((new SatisfactionReport)->all()['n'])->toBe(10);                             // بلا مستخدم بلا نطاق
});

it('فلتر المحافظة والمقر يضيّق، وقيمة غير رقمية تُهمَل', function () {
    $gov = \App\Models\Governorate::factory()->create();
    $officeA = \App\Models\Office::factory()->public()->create(['governorate_id' => $gov->id]);
    $officeB = \App\Models\Office::factory()->public()->create(['governorate_id' => $gov->id]);
    satSeedAt($officeA, [10 => 2]);
    satSeedAt($officeB, [1 => 5]);

    expect((new SatisfactionReport(governorateId: (string) $gov->id))->all()['n'])->toBe(7)
        ->and((new SatisfactionReport(officeId: (string) $officeA->id))->all()['n'])->toBe(2)
        ->and((new SatisfactionReport(governorateId: '1 OR 1=1'))->all()['n'])->toBe(7);   // تالف = بلا فلتر لا حقن
});

it('التفصيل بالمحافظة والمقر: العيّنة الكافية مرتّبة بالمؤشر والصغيرة بعدها', function () {
    $gov = \App\Models\Governorate::factory()->create(['name' => 'المنيا']);
    $best = \App\Models\Office::factory()->public()->create(['governorate_id' => $gov->id, 'name' => 'مقر ممتاز']);
    $worst = \App\Models\Office::factory()->public()->create(['governorate_id' => $gov->id, 'name' => 'مقر ضعيف']);
    $tiny = \App\Models\Office::factory()->public()->create(['governorate_id' => $gov->id, 'name' => 'مقر صغير']);
    satSeedAt($best, [10 => 30]);
    satSeedAt($worst, [2 => 30]);
    satSeedAt($tiny, [10 => 3]);   // أعلى مؤشراً لكن أقل من ٣٠ — لا يتصدّر

    $all = (new SatisfactionReport)->all();

    expect(collect($all['offices']['all'])->pluck('name')->all())->toBe(['مقر ممتاز', 'مقر ضعيف', 'مقر صغير'])
        ->and($all['offices']['top'][0]['name'])->toBe('مقر ممتاز')
        ->and($all['offices']['bottom'][0]['name'])->toBe('مقر ضعيف')
        ->and($all['offices']['insufficient'])->toBe(1)
        ->and($all['governorates'])->toHaveCount(1)
        ->and($all['governorates'][0]['name'])->toBe('المنيا')->and($all['governorates'][0]['n'])->toBe(63);
});

it('الصفوف القديمة بلا مقر تدخل الأرقام العامة لا جدولي التفصيل، ولا يراها إلا السوبر أدمن', function () {
    FeedbackSatisfaction::factory()->count(4)->create(['score' => 8, 'office_id' => null, 'governorate_id' => null]);

    $all = (new SatisfactionReport(user: satAdmin()))->all();
    expect($all['n'])->toBe(4)->and($all['offices']['total'])->toBe(0)->and($all['governorates'])->toBe([]);

    expect((new SatisfactionReport(user: satViewer([\App\Models\Governorate::factory()->create()])))->all()['n'])->toBe(0);
});

it('الشاشة تعرض جدولَي المحافظة والمقر وفلاتر المحافظة والمقر', function () {
    $gov = \App\Models\Governorate::factory()->create(['name' => 'سوهاج']);
    satSeedAt(\App\Models\Office::factory()->public()->create(['governorate_id' => $gov->id, 'name' => 'مقر سوهاج الرئيسي']), [9 => 40]);

    Livewire::actingAs(satAdmin())->test(SatisfactionSummary::class)
        ->assertSee(__('home.fr_sat_sec_gov'))->assertSee(__('home.fr_sat_sec_office'))
        ->assertSee('سوهاج')->assertSee('مقر سوهاج الرئيسي')
        ->assertSee(__('home.fr_governorate'))->assertSee(__('home.fr_office'));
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
        ->set('from', '2026-11-30')->set('to', '2026-11-01')->assertSee('ن = 2');
});

it('مقرٌّ لا يظهر في «الأعلى» و«الأدنى» معاً حين تقلّ المقرات', function () {
    foreach ([10, 8, 5] as $score) {
        satSeedAt(\App\Models\Office::factory()->public()->create(), [$score => 30]);
    }

    $offices = (new SatisfactionReport)->all()['offices'];
    $topIds = collect($offices['top'])->pluck('id');
    $bottomIds = collect($offices['bottom'])->pluck('id');

    expect($offices['top'])->toHaveCount(2)->and($offices['bottom'])->toHaveCount(1)
        ->and($topIds->intersect($bottomIds)->all())->toBe([]);
});

/* ===================== القائمة والحذف والتصدير والتدقيق (2026-12-09) ===================== */

/** مشرف بـfeedback.view وما يُضاف من صلاحيات، مربوط بمحافظات. */
function satUserWith(array $abilities, array $governorates): User
{
    $user = User::factory()->create();
    foreach (array_merge(['feedback.view'], $abilities) as $ability) {
        $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($ability, 'web'));
    }
    $user->governorates()->sync(collect($governorates)->pluck('id')->all());
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function satSheet(object $export): array
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
    $rows = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($path)->getSheet(0)->toArray();
    unlink($path);

    return $rows;
}

it('القائمة تعرض التقييمات بالمقر والهاتف والدرجة، بنطاق المحافظات، وتبحث بالهاتف واسم المقر', function () {
    $mine = \App\Models\Governorate::factory()->create();
    $other = \App\Models\Governorate::factory()->create();
    $officeA = \App\Models\Office::factory()->public()->create(['governorate_id' => $mine->id, 'name' => 'مقر الشرقية']);
    $officeB = \App\Models\Office::factory()->public()->create(['governorate_id' => $other->id, 'name' => 'مقر خارج النطاق']);
    FeedbackSatisfaction::factory()->create(['score' => 9, 'office_id' => $officeA->id, 'governorate_id' => $mine->id, 'phone' => '01011112222']);
    FeedbackSatisfaction::factory()->create(['score' => 2, 'office_id' => $officeB->id, 'governorate_id' => $other->id, 'phone' => '01099998888']);

    $test = Livewire::actingAs(satUserWith([], [$mine]))->test(SatisfactionSummary::class)
        ->assertSee('مقر الشرقية')->assertSee('01011112222')
        ->assertDontSee('مقر خارج النطاق')->assertDontSee('01099998888')
        ->assertViewHas('rows', fn ($rows) => $rows->total() === 1);

    $test->set('search', '01011112222')->assertSee('مقر الشرقية');
    $test->set('search', 'الشرقيه')->assertSee('مقر الشرقية');   // بحث عربي مطبَّع
    $test->set('search', '0109999')->assertDontSee('مقر الشرقية');
});

it('الحذف الجماعي إلى سلة بـfeedback.delete فيخرج من الأرقام، ويُسترجع، وبلا الصلاحية ٤٠٣', function () {
    $gov = \App\Models\Governorate::factory()->create();
    $office = \App\Models\Office::factory()->public()->create(['governorate_id' => $gov->id]);
    satSeedAt($office, [8 => 3]);
    $ids = FeedbackSatisfaction::pluck('id')->all();

    // بلا feedback.delete
    Livewire::actingAs(satUserWith([], [$gov]))->test(SatisfactionSummary::class)
        ->set('selected', [(string) $ids[0]])->call('deleteSelected')->assertForbidden();
    expect(FeedbackSatisfaction::count())->toBe(3);

    $component = Livewire::actingAs(satUserWith(['feedback.delete'], [$gov]))->test(SatisfactionSummary::class)
        ->set('selected', [(string) $ids[0], (string) $ids[1]])->call('deleteSelected');

    expect(FeedbackSatisfaction::count())->toBe(1)                                   // الملخص يتجاهل المحذوف
        ->and(FeedbackSatisfaction::onlyTrashed()->count())->toBe(2)
        ->and((new SatisfactionReport(user: satAdmin()))->all()['n'])->toBe(1);

    $component->set('showTrashed', true)->assertViewHas('rows', fn ($rows) => $rows->total() === 2)
        ->set('selected', [(string) $ids[0]])->call('restoreSelected');
    expect(FeedbackSatisfaction::count())->toBe(2);
});

it('معرّف مدسوس من محافظة أخرى لا يُحذف', function () {
    $mine = \App\Models\Governorate::factory()->create();
    $other = \App\Models\Governorate::factory()->create();
    satSeedAt(\App\Models\Office::factory()->public()->create(['governorate_id' => $mine->id]), [8 => 1]);
    satSeedAt(\App\Models\Office::factory()->public()->create(['governorate_id' => $other->id]), [8 => 1]);
    $theirs = FeedbackSatisfaction::where('governorate_id', $other->id)->value('id');

    Livewire::actingAs(satUserWith(['feedback.delete'], [$mine]))->test(SatisfactionSummary::class)
        ->set('selected', [(string) $theirs])->call('deleteSelected');

    expect(FeedbackSatisfaction::count())->toBe(2);
});

it('ملف Excel: صف لكل تقييم بالمحافظة والمقر والدرجة، والهاتف بخانة التصدير وحدها', function () {
    $gov = \App\Models\Governorate::factory()->create(['name' => 'البحيرة']);
    $office = \App\Models\Office::factory()->public()->create(['governorate_id' => $gov->id, 'name' => 'مقر دمنهور']);
    FeedbackSatisfaction::factory()->create(['score' => 7, 'office_id' => $office->id, 'governorate_id' => $gov->id, 'phone' => '01055556666']);

    $component = Livewire::actingAs(satUserWith(['feedback.export'], [$gov]))->test(SatisfactionSummary::class);

    $closed = collect(satSheet($component->instance()->excelExport()))->flatten()->implode('|');
    expect($closed)->toContain('البحيرة')->toContain('مقر دمنهور')->toContain('7')->not->toContain('01055556666');

    $component->set('exportPersonal', true);
    $open = collect(satSheet($component->instance()->excelExport()))->flatten()->implode('|');
    expect($open)->toContain('01055556666');
});

it('تقرير PDF بـfeedback.export وfeedback.view معاً، بنطاق المحافظات', function () {
    $gov = \App\Models\Governorate::factory()->create(['name' => 'الغربية']);
    satSeedAt(\App\Models\Office::factory()->public()->create(['governorate_id' => $gov->id, 'name' => 'مقر طنطا']), [9 => 31]);

    $this->actingAs(satUserWith([], [$gov]))->get(route('feedback-results.satisfaction.pdf'))->assertForbidden();   // بلا تصدير

    $response = $this->actingAs(satUserWith(['feedback.export'], [$gov]))->get(route('feedback-results.satisfaction.pdf'));
    $response->assertOk();
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('الإرسال يحفظ الـIP والمتصفح، وتظهر تقييمات مدى الرضا في مؤشرات التدقيق عند تجاوز الحدّ', function () {
    config(['feedback.ip_cluster_alert' => 3, 'feedback.ip_max_per_day_per_office' => 100, 'feedback.ip_max_per_minute' => 100]);
    $office = \App\Models\Office::factory()->public()->create();

    foreach (['a', 'b', 'c'] as $i => $c) {
        satForm($office, str_repeat($c, 32), '0101234567'.$i)->set('score', 6)->call('submit')->assertSet('submitted', true);
    }

    expect(FeedbackSatisfaction::first()->ip_address)->toBe('127.0.0.1');

    $clusters = (new \App\Support\FeedbackResults\DashboardReport(new \App\Support\FeedbackResults\FeedbackFilterSet, satAdmin()))->ipClusters();
    expect($clusters->pluck('type')->all())->toContain('satisfaction')
        ->and($clusters->firstWhere('type', 'satisfaction')['total'])->toBe(3)
        ->and($clusters->firstWhere('type', 'satisfaction')['devices'])->toBe(3);
});

it('نسبة مجهول الرسائل في اللوحة تدخل الأنواع المفتوحة', function () {
    $office = \App\Models\Office::factory()->public()->create();
    \App\Models\FeedbackMessage::factory()->count(2)->create(['type' => 'thanks', 'office_id' => $office->id]);
    \App\Models\FeedbackMessage::factory()->create(['type' => 'behavior', 'office_id' => $office->id, 'national_id' => null, 'phone' => null, 'name' => null]);

    $share = (new \App\Support\FeedbackResults\DashboardReport(new \App\Support\FeedbackResults\FeedbackFilterSet, satAdmin()))->identityShare();

    expect($share['messages'])->toBe(['total' => 3, 'anonymous' => 1, 'percent' => 33.3]);
});
