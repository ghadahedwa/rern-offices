<?php

use App\Livewire\FeedbackResults\OpinionActionsReport as ReportPage;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\FeedbackFilterSet;
use App\Support\FeedbackResults\OpinionActions;
use App\Support\FeedbackResults\OpinionActionsReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** «الإجراء المتخذ» — المرحلة ٤: التقرير (أرقام + نصوص) بنطاق المحافظات. */
function arUser(array $abilities, Governorate $gov): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($abilities);
    $user->governorates()->sync([$gov->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function arRating(Governorate $gov): FeedbackRating
{
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);

    return FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'ملاحظة']);
}

it('يعدّ الآراء بحالاتها ونسبة المنتهي', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $a = arRating($gov);
    $b = arRating($gov);
    arRating($gov);
    arRating($gov);

    OpinionActions::record($user, 'rating', $a->id, 'تم الحل', 'done');
    OpinionActions::record($user, 'rating', $b->id, 'جارٍ', 'in_progress');

    $summary = OpinionActionsReport::summary(new FeedbackFilterSet, $user);

    expect($summary['rating'])->toMatchArray(['new' => 2, 'in_progress' => 1, 'done' => 1, 'total' => 4, 'rate' => 25.0]);
    expect(OpinionActionsReport::totals($summary)['total'])->toBe(4);
});

it('الأرقام بنطاق محافظات المستخدم وحدها', function () {
    $gov   = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    $admin = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $other);
    $user  = arUser([FeedbackAccess::OPINIONS], $gov);
    arRating($gov);
    $x = arRating($other);
    OpinionActions::record($admin, 'rating', $x->id, 'تم', 'done');

    $summary = OpinionActionsReport::summary(new FeedbackFilterSet, $user);

    expect($summary['rating']['total'])->toBe(1)->and($summary['rating']['done'])->toBe(0);
});

it('نسبة المنتهي null لا صفر حين لا آراء', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS], $gov);

    expect(OpinionActionsReport::summary(new FeedbackFilterSet, $user)['rating']['rate'])->toBeNull();
});

it('يعرض نصوص الإجراءات الباقية ويُسقط المحذوف', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::ACTIONS_DELETE], $gov);
    $a = arRating($gov);
    arRating($gov); // رأيٌ بلا إجراء لا يدخل القائمة
    OpinionActions::record($user, 'rating', $a->id, 'إجراء أول', 'in_progress');
    $second = OpinionActions::record($user, 'rating', $a->id, 'إجراء محذوف', 'in_progress');
    OpinionActions::delete($user, 'rating', $a->id, $second->id, 'خطأ');

    $acted = OpinionActionsReport::acted(new FeedbackFilterSet, $user);

    expect($acted['total'])->toBe(1);
    expect($acted['rows']->first()->actions->pluck('body')->all())->toBe(['إجراء أول']);
});

it('الشاشة تُفتح بصلاحية الآراء وتُحجب عمّن لا يملكها', function () {
    $gov = Governorate::factory()->create();
    arRating($gov);

    Livewire::actingAs(arUser([FeedbackAccess::OPINIONS], $gov))->test(ReportPage::class)->assertOk()->assertSee(__('home.fr_ar_title'));

    Livewire::actingAs(arUser([], $gov))->test(ReportPage::class)->assertForbidden();
});

it('الشاشة تعرض نص الإجراء', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $a = arRating($gov);
    OpinionActions::record($user, 'rating', $a->id, 'تم إصلاح الشباك', 'done');

    Livewire::actingAs($user)->test(ReportPage::class)->assertSee('تم إصلاح الشباك');
});

it('التصدير بصلاحية feedback.export وحدها: Excel وPDF', function () {
    $gov = Governorate::factory()->create();
    $viewer = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $a = arRating($gov);
    OpinionActions::record($viewer, 'rating', $a->id, 'تم', 'done');

    Livewire::actingAs($viewer)->test(ReportPage::class)->call('exportExcel')->assertForbidden();
    $this->actingAs($viewer)->get(route('feedback-results.opinions.actions.pdf'))->assertForbidden();

    $exporter = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::EXPORT], $gov);

    $sheets = (new \ReflectionClass(\App\Exports\FeedbackOpinionActionsExport::class))->newInstance(
        OpinionActionsReport::summary(new FeedbackFilterSet, $exporter),
        [],
        OpinionActionsReport::acted(new FeedbackFilterSet, $exporter)['rows'],
    );
    expect($sheets->actionRows())->toHaveCount(1)->and($sheets->actionRows()[0][6])->toBe('تم');

    $response = $this->actingAs($exporter)->get(route('feedback-results.opinions.actions.pdf'));
    $response->assertOk();
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('يفتح على أول تابٍ فيه إجراءات لا على أول تابٍ بالترتيب', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    arRating($gov); // التقييمات أول التابات وبلا إجراء

    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);
    $s = \App\Models\FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => 'اقتراح']);
    OpinionActions::record($user, 'suggestion', $s->id, 'تمت دراسة الاقتراح', 'done');

    Livewire::actingAs($user)->test(ReportPage::class)->assertSee('تمت دراسة الاقتراح');
});

it('الملفّان يتبعان التاب المفتوح لا كل التابات', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::EXPORT], $gov);
    $r = arRating($gov);
    OpinionActions::record($user, 'rating', $r->id, 'إجراء على تقييم', 'done');

    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);
    $s = \App\Models\FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => 'اقتراح']);
    OpinionActions::record($user, 'suggestion', $s->id, 'إجراء على مقترح', 'in_progress');

    $rows = OpinionActionsReport::acted(new FeedbackFilterSet, $user, null, ['suggestion'])['rows'];
    expect($rows)->toHaveCount(1)->and($rows->first()->actions->first()->body)->toBe('إجراء على مقترح');

    // الحالة تضيّق الملف أيضاً
    expect(OpinionActionsReport::acted(new FeedbackFilterSet, $user, null, ['suggestion'], 'done')['rows'])->toHaveCount(0);

    // وPDF بالتاب في الرابط
    $pdf = $this->actingAs($user)->get(route('feedback-results.opinions.actions.pdf', ['types' => 'suggestion']));
    $pdf->assertOk();
    expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');

    // وملف Excel من الشاشة باسم التاب
    $component = Livewire::actingAs($user)->test(ReportPage::class)->call('toggleType', 'suggestion');
    expect($component->instance()->excelExport()->actionRows())->toHaveCount(1);
});

it('بيانات المواطن مقفولة افتراضياً في الملفّين وتظهر بالخانة', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::EXPORT], $gov);
    $r = arRating($gov);
    $r->update(['name' => 'مواطن اختباري', 'national_id' => '29001010101011', 'phone' => '01012345678']);
    OpinionActions::record($user, 'rating', $r->id, 'تم', 'done');

    $rows = OpinionActionsReport::acted(new FeedbackFilterSet, $user)['rows'];
    $summary = OpinionActionsReport::summary(new FeedbackFilterSet, $user);

    $plain = new \App\Exports\FeedbackOpinionActionsExport($summary, [], $rows);
    expect(json_encode($plain->actionRows(), JSON_UNESCAPED_UNICODE))->not->toContain('01012345678')->not->toContain('مواطن اختباري');

    $withPersonal = new \App\Exports\FeedbackOpinionActionsExport($summary, [], $rows, true);
    expect($withPersonal->actionHeadings())->toContain(__('home.fr_phone'));
    expect($withPersonal->actionRows()[0])->toContain('01012345678')->toContain('مواطن اختباري');

    // الشاشة: الخانة تمرّ إلى الملف ورابط الـPDF
    $component = Livewire::actingAs($user)->test(ReportPage::class)->set('exportPersonal', true);
    expect($component->instance()->excelExport()->actionRows()[0])->toContain('01012345678');
    $params = (new \ReflectionMethod($component->instance(), 'exportParams'))->invoke($component->instance());
    expect($params)->toHaveKey('personal');

    $html = null;
    \Illuminate\Support\Facades\View::composer('print.feedback-opinion-actions-pdf', function ($view) use (&$html) {
        $html = $view->getData()['personal'];
    });
    $this->actingAs($user)->get(route('feedback-results.opinions.actions.pdf', ['personal' => 1]))->assertOk();
    expect($html)->toBeTrue();
    $this->actingAs($user)->get(route('feedback-results.opinions.actions.pdf'))->assertOk();
    expect($html)->toBeFalse();
});

it('بلا تابٍ مختار تظهر إجراءات كل الأنواع مجمَّعةً بالنوع', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::EXPORT], $gov);
    $r = arRating($gov);
    OpinionActions::record($user, 'rating', $r->id, 'إجراء على تقييم', 'done');
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);
    $s = \App\Models\FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => 'اقتراح']);
    OpinionActions::record($user, 'suggestion', $s->id, 'إجراء على مقترح', 'in_progress');

    Livewire::actingAs($user)->test(ReportPage::class)
        ->assertSee('إجراء على تقييم')->assertSee('إجراء على مقترح');

    // الملفّان بلا تاب = الأنواع كلها
    expect(OpinionActionsReport::acted(new FeedbackFilterSet, $user)['rows'])->toHaveCount(2);
    $component = Livewire::actingAs($user)->test(ReportPage::class);
    expect($component->instance()->excelExport()->actionRows())->toHaveCount(2);

    $this->actingAs($user)->get(route('feedback-results.opinions.actions.pdf'))->assertOk();

    // وبتابٍ مختار: نوعه وحده
    Livewire::actingAs($user)->test(ReportPage::class)->call('toggleType', 'suggestion')
        ->assertSee('إجراء على مقترح')->assertDontSee('إجراء على تقييم');
});

it('يُختار أكثر من نوع في الفلتر، والمجهول منها يُهمَل', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $r = arRating($gov);
    OpinionActions::record($user, 'rating', $r->id, 'إجراء تقييم', 'done');
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);
    $s = \App\Models\FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => 'اقتراح']);
    OpinionActions::record($user, 'suggestion', $s->id, 'إجراء مقترح', 'in_progress');

    expect(OpinionActionsReport::tabsFrom(['suggestion', 'rating', 'نوع-مجهول'], $user))->toBe(['rating', 'suggestion']);
    expect(OpinionActionsReport::tabsFrom('suggestion,rating', $user))->toBe(['rating', 'suggestion']);

    Livewire::actingAs($user)->test(ReportPage::class)
        ->call('toggleType', 'rating')->call('toggleType', 'suggestion')
        ->assertSet('types', ['rating', 'suggestion'])
        ->assertSee('إجراء تقييم')->assertSee('إجراء مقترح')
        ->call('toggleType', 'rating')
        ->assertDontSee('إجراء تقييم')->assertSee('إجراء مقترح')
        ->call('toggleType', 'نوع-مجهول')->assertSet('types', ['suggestion']);

    expect(OpinionActionsReport::acted(new FeedbackFilterSet, $user, null, ['rating', 'suggestion'])['rows'])->toHaveCount(2);
});

it('داخل كل نوع المنتهي أولاً ثم قيد الإجراء في الشاشة والملف', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $pending = arRating($gov);
    OpinionActions::record($user, 'rating', $pending->id, 'ما زال جارياً', 'in_progress');
    $finished = arRating($gov);
    OpinionActions::record($user, 'rating', $finished->id, 'تمّ الانتهاء', 'done');

    // الملف: المنتهي صفّه الأول ولو كان الجاري أحدث
    $rows = OpinionActionsReport::acted(new FeedbackFilterSet, $user)['rows'];
    expect($rows->pluck('action_status')->all())->toBe(['done', 'in_progress']);

    // الشاشة: عنوان «منتهٍ» قبل «قيد الإجراء»
    $html = Livewire::actingAs($user)->test(ReportPage::class)->html();
    expect(mb_strpos($html, 'تمّ الانتهاء'))->toBeLessThan(mb_strpos($html, 'ما زال جارياً'));

    // فلتر الحالة يُبقي مجموعة واحدة
    Livewire::actingAs($user)->test(ReportPage::class)->set('status', 'done')
        ->assertSee('تمّ الانتهاء')->assertDontSee('ما زال جارياً');
});

it('الملخص والإجمالي يتبعان فلتر النوع وكذلك ملخص الملفّين', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $r = arRating($gov);
    OpinionActions::record($user, 'rating', $r->id, 'تم', 'done');
    arRating($gov);
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);
    \App\Models\FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => 'اقتراح']);

    $page = Livewire::actingAs($user)->test(ReportPage::class);
    expect(array_keys($page->viewData('shown')))->toContain('rating', 'suggestion');
    $all = $page->viewData('totals')['total'];

    // الاختيار من المنسدلة (خانات types) يضيّق الملخص والإجمالي
    $page->set('types', ['rating']);
    expect(array_keys($page->viewData('shown')))->toBe(['rating']);
    expect($page->viewData('totals')['total'])->toBeLessThan($all)->toBe(2);

    // وورقة الملخص في Excel
    $sheets = $page->instance()->excelExport();
    expect($sheets->summaryRows())->toHaveCount(2); // نوعٌ واحد + سطر الإجمالي
});

it('فلتر «مَن كتب الإجراء» يُبقي إجراءاته وحدها حتى على رأيٍ شاركه فيه زميل', function () {
    $gov = Governorate::factory()->create();
    $a   = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $b   = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $shared = arRating($gov);
    OpinionActions::record($a, 'rating', $shared->id, 'إجراء أ', 'in_progress');
    OpinionActions::record($b, 'rating', $shared->id, 'إجراء ب', 'in_progress');
    $onlyB = arRating($gov);
    OpinionActions::record($b, 'rating', $onlyB->id, 'إجراء ب وحده', 'done');

    $filter = \App\Support\FeedbackResults\OpinionActionFilter::fromInput((string) $a->id, '', '');
    $rows   = OpinionActionsReport::acted(new FeedbackFilterSet, $a, null, [], '', $filter)['rows'];

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->actions->pluck('body')->all())->toBe(['إجراء أ']);

    Livewire::actingAs($a)->test(ReportPage::class)->set('actionBy', (string) $a->id)
        ->assertSee('إجراء أ')->assertDontSee('إجراء ب');
});

it('فلتر تاريخ الإجراء بيوم القاهرة ونطاقه مفتوح على الأعلى', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $old = arRating($gov);
    $new = arRating($gov);
    OpinionActions::record($user, 'rating', $old->id, 'إجراء قديم', 'done');
    OpinionActions::record($user, 'rating', $new->id, 'إجراء حديث', 'done');
    \App\Models\OpinionAction::where('body', 'إجراء قديم')->update(['created_at' => '2026-01-10 10:00:00']);
    \App\Models\OpinionAction::where('body', 'إجراء حديث')->update(['created_at' => '2026-03-15 22:30:00']); // ١٥ مارس ٢٢:٣٠ UTC = ١٦ مارس بالقاهرة

    $in = fn (string $from, string $to) => OpinionActionsReport::acted(new FeedbackFilterSet, $user, null, [], '', \App\Support\FeedbackResults\OpinionActionFilter::fromInput('', $from, $to))['rows']->pluck('actions')->flatten()->pluck('body')->all();

    expect($in('2026-01-01', '2026-01-31'))->toBe(['إجراء قديم']);
    expect($in('2026-03-16', '2026-03-16'))->toBe(['إجراء حديث']);   // بتوقيت القاهرة
    expect($in('2026-03-15', '2026-03-15'))->toBe([]);
    expect($in('تاريخ-تالف', ''))->toHaveCount(2);                   // التالف يُهمَل
});

it('فلتر الحالة يحجب بقية أعمدة الملخص ويبقى عدد الحالة المختارة', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $a = arRating($gov);
    OpinionActions::record($user, 'rating', $a->id, 'تم', 'done');
    $b = arRating($gov);
    OpinionActions::record($user, 'rating', $b->id, 'جارٍ', 'in_progress');
    arRating($gov);

    $page = Livewire::actingAs($user)->test(ReportPage::class)->set('status', 'done');
    $rating = $page->viewData('shown')['rating'];
    expect($rating)->toMatchArray(['new' => null, 'in_progress' => null, 'done' => 1, 'total' => 1, 'rate' => null]);
    expect($page->viewData('totals')['total'])->toBe(1)->and($page->viewData('totals')['rate'])->toBeNull();

    // وورقة الملخص في Excel
    $rows = $page->instance()->excelExport()->summaryRows();
    expect($rows[0][1])->toBe('—')->and($rows[0][3])->toBe(1);

    // بلا فلتر: كما كان
    $all = Livewire::actingAs($user)->test(ReportPage::class)->viewData('shown')['rating'];
    expect($all)->toMatchArray(['new' => 1, 'in_progress' => 1, 'done' => 1, 'total' => 3]);
});

it('لحظة منتصف ليل القاهرة بالضبط تنتمي لليوم التالي لا لليوم الذي قبله', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $r = arRating($gov);
    OpinionActions::record($user, 'rating', $r->id, 'إجراء منتصف الليل', 'done');
    // ٢٢:٠٠ UTC شتاءً = ٠٠:٠٠ من ١ فبراير بتوقيت القاهرة
    \App\Models\OpinionAction::query()->update(['created_at' => '2026-01-31 22:00:00']);

    $count = fn (string $from, string $to) => OpinionActionsReport::acted(new FeedbackFilterSet, $user, null, [], '', \App\Support\FeedbackResults\OpinionActionFilter::fromInput('', $from, $to))['total'];

    expect($count('2026-01-31', '2026-01-31'))->toBe(0)->and($count('2026-02-01', '2026-02-01'))->toBe(1);
});

it('سرعة الإنجاز: متوسط الأيام حتى الإنهاء والجديد المتأخر بحدّي ٧ و٣٠', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $d1 = arRating($gov);   // أُنجز بعد يومين
    $d2 = arRating($gov);   // أُنجز بعد ٤ أيام
    $old = arRating($gov);  // جديد منذ ٤٠ يوماً
    $mid = arRating($gov);  // جديد منذ ١٠ أيام
    arRating($gov);         // جديد اليوم

    $base = now()->subDays(20);
    FeedbackRating::whereKey([$d1->id, $d2->id])->update(['created_at' => $base]);
    FeedbackRating::whereKey($old->id)->update(['created_at' => now()->subDays(40)]);
    FeedbackRating::whereKey($mid->id)->update(['created_at' => now()->subDays(10)]);

    OpinionActions::record($user, 'rating', $d1->id, 'تم', 'done');
    OpinionActions::record($user, 'rating', $d2->id, 'تم', 'done');
    \DB::table('opinion_statuses')->where('source_id', $d1->id)->update(['updated_at' => $base->copy()->addDays(2)]);
    \DB::table('opinion_statuses')->where('source_id', $d2->id)->update(['updated_at' => $base->copy()->addDays(4)]);

    $speed = OpinionActionsReport::speed(new FeedbackFilterSet, $user);

    expect($speed)->toMatchArray(['avg_days' => 3.0, 'done_count' => 2, 'late_7' => 2, 'late_30' => 1]);
});

it('سرعة الإنجاز بلا منتهٍ: المتوسط null لا صفر', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS], $gov);
    arRating($gov);

    expect(OpinionActionsReport::speed(new FeedbackFilterSet, $user)['avg_days'])->toBeNull();
});

it('التفصيل بالمحافظة والمقر: حالات كل مكانٍ ونسبته والأكثر جديداً أولاً', function () {
    $g1 = Governorate::factory()->create(['name' => 'ألف']);
    $g2 = Governorate::factory()->create(['name' => 'باء']);
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $g1);
    $user->governorates()->sync([$g1->id, $g2->id]);
    $user = $user->fresh();

    $a1 = arRating($g1);
    $a2 = arRating($g1);
    arRating($g2); arRating($g2); arRating($g2);
    OpinionActions::record($user, 'rating', $a1->id, 'تم', 'done');
    OpinionActions::record($user, 'rating', $a2->id, 'جارٍ', 'in_progress');

    $b = OpinionActionsReport::breakdown(new FeedbackFilterSet, $user);

    expect(collect($b)->pluck('name')->all())->toBe(['باء', 'ألف']);   // الأكثر جديداً أولاً
    expect($b[1])->toMatchArray(['new' => 0, 'in_progress' => 1, 'done' => 1, 'total' => 2, 'rate' => 50.0]);
    expect($b[0]['total'])->toBe(3)->and($b[0]['offices'])->toHaveCount(3);
});

it('التفصيل بالمحافظة بنطاق المستخدم وحده', function () {
    $mine  = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    $user  = arUser([FeedbackAccess::OPINIONS], $mine);
    arRating($mine);
    arRating($other);

    $b = OpinionActionsReport::breakdown(new FeedbackFilterSet, $user);

    expect($b)->toHaveCount(1)->and($b[0]['id'])->toBe($mine->id);
});

it('ورقة المحافظات والمقرات في Excel: صفّ المحافظة ثم مقراتها', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::EXPORT], $gov);
    arRating($gov); arRating($gov);

    $rows = Livewire::actingAs($user)->test(ReportPage::class)->instance()->excelExport()->placeRows();

    expect($rows)->toHaveCount(3)->and($rows[0][1])->toBe('')->and($rows[0][5])->toBe(2)->and($rows[1][1])->not->toBe('');
});
