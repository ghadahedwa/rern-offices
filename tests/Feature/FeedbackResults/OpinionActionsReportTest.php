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

    $plain = new \App\Exports\FeedbackOpinionActionsExport($summary, $rows);
    expect(json_encode($plain->actionRows(), JSON_UNESCAPED_UNICODE))->not->toContain('01012345678')->not->toContain('مواطن اختباري');

    $withPersonal = new \App\Exports\FeedbackOpinionActionsExport($summary, $rows, true);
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

it('منتقي المقرات: بحث من السيرفر بلا تحميل قبل الكتابة وضمن نطاق المحافظات', function () {
    $gov   = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    $user  = arUser([FeedbackAccess::OPINIONS], $gov);
    Office::factory()->public()->create(['governorate_id' => $gov->id, 'name' => 'مقر النيل']);
    Office::factory()->public()->create(['governorate_id' => $other->id, 'name' => 'مقر النيل الآخر']);

    $c = Livewire::actingAs($user)->test(ReportPage::class);
    expect($c->instance()->pickerResults())->toHaveCount(0);   // لا تحميل قبل الكتابة

    $c->set('pickerSearch', 'النيل');
    expect($c->instance()->pickerResults()->pluck('name')->all())->toBe(['مقر النيل']);   // خارج النطاق لا يظهر
});

it('الفلتر بمقرٍّ أو أكثر بلا محافظة، والمعرّف خارج النطاق يسقط', function () {
    $gov   = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    $user  = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $a = arRating($gov);
    $b = arRating($gov);
    $c = arRating($gov);
    $foreign = Office::factory()->public()->create(['governorate_id' => $other->id]);
    foreach ([$a, $b, $c] as $r) {
        OpinionActions::record($user, 'rating', $r->id, 'إجراء', 'done');
    }

    $page = Livewire::actingAs($user)->test(ReportPage::class)
        ->call('toggleOffice', $a->office_id)
        ->call('toggleOffice', $b->office_id)
        ->call('toggleOffice', $foreign->id);

    expect($page->get('offices'))->toEqualCanonicalizing([$a->office_id, $b->office_id]);
    expect(OpinionActionsReport::summary($page->instance()->filterSet(), $user)['rating']['total'])->toBe(2);
});

it('رابط التصدير يحمل المقرات المختارة', function () {
    $gov  = Governorate::factory()->create();
    $user = arUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $a = arRating($gov);

    $page = Livewire::actingAs($user)->test(ReportPage::class)->call('toggleOffice', $a->office_id);

    expect($page->instance()->filterSet()->toQuery()['offices'])->toBe((string) $a->office_id);
    expect(FeedbackFilterSet::fromRequest(\Illuminate\Http\Request::create('/x', 'GET', ['offices' => $a->office_id.',x,0,-3']))->officeIds)->toBe([$a->office_id]);
});
