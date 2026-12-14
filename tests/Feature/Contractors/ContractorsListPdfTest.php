<?php

use App\Livewire\Contractors\Index;
use App\Models\Contractor;
use App\Models\ContractorAssignment;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\Profession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * بيان العاملين بالتعاقد المطبوع (طلب م. محمد عبده 2026-12-14): المحافظة والاسم
 * بمسلسلٍ لكل محافظة وإجماليها، من فلاتر الشاشة نفسها.
 * بيانات القالب تُلتقط بـ`View::composer` — نصّ الـPDF العربي مرسومٌ لا يُبحث فيه.
 */

uses(RefreshDatabase::class);

function clUser(array $governorates = [], array $abilities = ['contractors.index', 'contractors.export']): User
{
    foreach ($abilities as $ability) {
        Permission::findOrCreate($ability, 'web');
    }
    $role = Role::findOrCreate('cl-'.uniqid(), 'web');
    $role->givePermissionTo($abilities);

    $user = tap(User::factory()->create())->assignRole($role);
    $user->governorates()->sync(collect($governorates)->pluck('id')->all());

    return $user->fresh();
}

function clWorker(Governorate $gov, string $name, ?Profession $profession = null, ?string $endedOn = null): Contractor
{
    $contractor = Contractor::factory()->create([
        'name' => $name,
        'profession_id' => ($profession ?? Profession::where('is_system', true)->first())->id,
    ]);

    ContractorAssignment::create([
        'contractor_id' => $contractor->id,
        'office_id'     => Office::factory()->create(['governorate_id' => $gov->id])->id,
        'started_on'    => '2026-09-01',
        'ended_on'      => $endedOn,
        'end_reason'    => $endedOn ? 'انتهاء' : null,
    ]);

    return $contractor;
}

/** يطلب البيان ويُرجع بيانات قالبه. */
function clCapture($test, array $params = []): array
{
    $captured = [];
    View::composer('print.contractors-list-pdf', function ($view) use (&$captured) {
        $captured = $view->getData();
    });

    $response = $test->get(route('contractors.list.pdf', $params));
    $response->assertOk();
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');

    return $captured;
}

it('يمنع البيان بلا contractors.export', function () {
    $this->actingAs(clUser([], ['contractors.index']));

    $this->get(route('contractors.list.pdf'))->assertForbidden();
});

it('يجمّع بالمحافظة بترتيب المصلحة ويرقّم كل محافظة من ١', function () {
    $second = Governorate::factory()->create(['name' => 'أسوان', 'order' => 2]);
    $first  = Governorate::factory()->create(['name' => 'سوهاج', 'order' => 1]);

    clWorker($second, 'ياسر');
    clWorker($first, 'محمود');
    clWorker($first, 'أحمد');

    $this->actingAs(clUser([$first, $second]));
    $data = clCapture($this);

    expect($data['total'])->toBe(3)
        ->and($data['groups']->pluck('governorate.name')->all())->toBe(['سوهاج', 'أسوان'])
        ->and($data['groups'][0]['rows']->pluck('name')->all())->toBe(['أحمد', 'محمود'])
        ->and($data['groups'][1]['rows']->count())->toBe(1);
});

it('لا يُخرج عاملي محافظةٍ خارج النطاق', function () {
    $mine  = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    clWorker($mine, 'عندي');
    clWorker($other, 'ليس عندي');

    $this->actingAs(clUser([$mine]));
    $data = clCapture($this);

    expect($data['total'])->toBe(1)
        ->and($data['groups'][0]['rows'][0]->name)->toBe('عندي');
});

it('يتبع فلتري الصفة والحالة كالشاشة', function () {
    $gov = Governorate::factory()->create();
    $driver = Profession::where('is_system', false)->first();

    clWorker($gov, 'مدخل حالي');
    clWorker($gov, 'سائق حالي', $driver);
    clWorker($gov, 'مدخل منتهٍ', endedOn: '2026-10-01');

    $this->actingAs(clUser([$gov]));
    $dataEntry = Profession::where('is_system', true)->first();

    $data = clCapture($this, ['prof' => $dataEntry->id]);
    expect($data['total'])->toBe(1)
        ->and($data['title'])->toContain($dataEntry->name);

    // المنتهية خدمتهم يُجمَّعون بمحافظة آخر تسكين لا «بلا تسكين»
    $ended = clCapture($this, ['prof' => $dataEntry->id, 'status' => 'ended']);
    expect($ended['total'])->toBe(1)
        ->and($ended['groups'][0]['governorate']->id)->toBe($gov->id);

    $all = clCapture($this, ['status' => 'all']);
    expect($all['total'])->toBe(3);
});

it('يُهمل قيم الرابط التالفة', function () {
    $gov = Governorate::factory()->create();
    clWorker($gov, 'عامل');

    $this->actingAs(clUser([$gov]));
    $data = clCapture($this, ['prof' => '1x', 'status' => 'غريب']);

    expect($data['total'])->toBe(1);
});

it('يحمل زرّ الشاشة فلاترها في رابط البيان', function () {
    $gov = Governorate::factory()->create();
    $this->actingAs(clUser([$gov]));
    $dataEntry = Profession::where('is_system', true)->first();

    Livewire::test(Index::class)
        ->set('profession', (string) $dataEntry->id)
        ->assertSee(route('contractors.list.pdf', ['prof' => $dataEntry->id]), false);
});

it('يُخفي الزرّ عمّن لا يصدّر', function () {
    $this->actingAs(clUser([], ['contractors.index']));

    Livewire::test(Index::class)->assertDontSee(route('contractors.list.pdf'), false);
});

it('يجعل المحافظة كتلةً بعرض الصفحة وأسماءها نصفين متقابلين، والمكمَّلة «تابع»', function () {
    $rows = fn ($n) => array_map(fn ($i) => ['name' => "اسم $i"], range(1, $n));

    // سعة الصفحة ٦ أسطر: «أ» بخمسة أسماء = عنوان + ٣ أسطر + إجمالي
    $pages = App\Support\Contractors\ColumnPages::build([
        ['title' => 'أ', 'rows' => $rows(5), 'total' => 'إجمالي أ: 5'],
        ['title' => 'ب', 'rows' => $rows(9), 'total' => 'إجمالي ب: 9'],
    ], 6, 6);

    $types = fn ($page) => array_column($page, 'type');

    // النصف الأيمن أول الأسماء: ١·٢·٣ يمين و٤·٥ قصادها، والسطر الأخير بلا يسار
    expect($types($pages[0]))->toBe(['head', 'pair', 'pair', 'pair', 'total'])
        ->and($pages[0][1]['right'][0])->toBe(1)->and($pages[0][1]['left'][0])->toBe(4)
        ->and($pages[0][3]['right'][0])->toBe(3)->and($pages[0][3]['left'])->toBeNull()
        // «ب» لا تبدأ بعنوانٍ وحيد آخر الصفحة: تبدأ صفحةً جديدة؛ أسماؤها التسعة تسعها والإجمالي لا،
        // فتأخذ سبعةً (١–٤ يمين · ٥–٧ قصادها)
        ->and($pages[1][0])->toMatchArray(['type' => 'head', 'title' => 'ب', 'continued' => false])
        ->and($types($pages[1]))->toBe(['head', 'pair', 'pair', 'pair', 'pair'])
        ->and($pages[1][1]['right'][0])->toBe(1)->and($pages[1][1]['left'][0])->toBe(5)
        // الإجمالي لم يسع فتُرك اسمان: يكملان «تابع» بترقيمٍ متصل قصاد بعض ثم الإجمالي
        ->and($pages[2][0])->toMatchArray(['type' => 'head', 'continued' => true])
        ->and($pages[2][1]['right'][0])->toBe(8)->and($pages[2][1]['left'][0])->toBe(9)
        ->and($types($pages[2]))->toBe(['head', 'pair', 'total']);
});

it('لا يترك عنوان محافظةٍ وحيداً آخر الصفحة ولا يتجاوز الفاصلُ سعتها', function () {
    $rows = fn ($n) => array_map(fn ($i) => ['name' => "اسم $i"], range(1, $n));

    // «أ» تملأ ٤ أسطر من ٦: الفاصل + عنوان «ب» يتركان العنوان بلا اسم → صفحةٌ جديدة
    $pages = App\Support\Contractors\ColumnPages::build([
        ['title' => 'أ', 'rows' => $rows(3), 'total' => 'إجمالي أ: 3'],
        ['title' => 'ب', 'rows' => $rows(2), 'total' => 'إجمالي ب: 2'],
    ], 6, 6);

    expect(array_column($pages[0], 'type'))->toBe(['head', 'pair', 'pair', 'total'])
        ->and($pages[1][0]['title'])->toBe('ب');

    // «أ» تملأ الصفحة كلها (٦): الفاصل لا يُضاف سطراً سابعاً
    $full = App\Support\Contractors\ColumnPages::build([
        ['title' => 'أ', 'rows' => $rows(8), 'total' => 'إجمالي أ: 8'],
        ['title' => 'ب', 'rows' => $rows(2), 'total' => 'إجمالي ب: 2'],
    ], 6, 6);

    foreach ($full as $page) {
        expect(count($page))->toBeLessThanOrEqual(6);
    }
});
it('لا يفيض عمودٌ إلى صفحةٍ زائدة (الصفحات المبنية = المخطَّطة)', function () {
    $gov = Governorate::factory()->create(['name' => 'محافظة كبيرة']);
    $office = Office::factory()->create(['governorate_id' => $gov->id]);
    $profession = Profession::where('is_system', true)->first();

    foreach (range(1, 260) as $i) {
        $c = Contractor::factory()->create(['name' => "عبد الرحمن محمد عبد العزيز السيد $i", 'profession_id' => $profession->id]);
        ContractorAssignment::create(['contractor_id' => $c->id, 'office_id' => $office->id, 'started_on' => '2026-09-01']);
    }

    $this->actingAs(clUser([$gov]));

    $captured = [];
    View::composer('print.contractors-list-pdf', function ($view) use (&$captured) {
        $captured = $view->getData();
    });

    $pdf = $this->get(route('contractors.list.pdf', ['prof' => $profession->id]))->assertOk()->getContent();
    $built = preg_match_all('#/Type\s*/Page[^s]#', $pdf);

    expect(count($captured['pages']))->toBeGreaterThan(1)
        ->and($built)->toBe(count($captured['pages']));
});

it('يقبل أكثر من صفة في الشاشة والبيان معاً', function () {
    $gov = Governorate::factory()->create();
    $dataEntry = Profession::where('is_system', true)->first();
    [$second, $third] = Profession::where('is_system', false)->ordered()->take(2)->get()->all();

    clWorker($gov, 'مدخل البيانات');
    clWorker($gov, 'صاحب الصفة الثانية', $second);
    clWorker($gov, 'صاحب الصفة الثالثة', $third);

    $this->actingAs(clUser([$gov]));

    Livewire::test(Index::class)
        ->set('profession', [(string) $dataEntry->id, (string) $second->id])
        ->assertSee('مدخل البيانات')
        ->assertSee('صاحب الصفة الثانية')
        ->assertDontSee('صاحب الصفة الثالثة')
        ->assertSee(route('contractors.list.pdf', ['prof' => $dataEntry->id.','.$second->id]), false);

    $data = clCapture($this, ['prof' => $dataEntry->id.','.$second->id]);
    expect($data['total'])->toBe(2)
        ->and($data['title'])->toContain($dataEntry->name)->toContain($second->name);
});

it('يعرض «تحديد الكل» في منسدلة الصفة بكل الصفات الظاهرة', function () {
    $gov = Governorate::factory()->create();
    $this->actingAs(clUser([$gov]));

    $all = Profession::ordered()->pluck('id')->map(fn ($id) => (string) $id)->all();

    Livewire::test(Index::class)
        ->assertSee(__('home.ct_rep_select_all'))
        ->assertSeeHtml("\$set('profession', ".\Illuminate\Support\Js::from($all).')');
});

it('يجد بالبحث اسماً منسوخاً من البيان بأشكال حروف العرض', function () {
    $gov = Governorate::factory()->create();
    clWorker($gov, 'روان بدر عبد السيد مصطفى');
    clWorker($gov, 'عامل آخر');
    $this->actingAs(clUser([$gov]));

    // كما يخرج من نسخ نصّ الـPDF: «ﺭﻭﺍﻥ» (U+FExx) لا «روان»
    Livewire::test(Index::class)
        ->set('search', 'ﺭﻭﺍﻥ ﺑﺪﺭ ﻋﺒﺪ ﺍﻟﺴﻴﺪ ﻣﺼﻄﻔﻰ')
        ->assertSee('روان بدر عبد السيد مصطفى')
        ->assertDontSee('عامل آخر');
});

it('يحوّل كل أشكال العرض العربية إلى حروفها كما يفعل NFKC', function () {
    foreach (\App\Support\ArabicText::presentationMap() as $form => $letter) {
        expect(\Normalizer::normalize($form, \Normalizer::FORM_KC))->toBe($letter);
    }
    expect(\App\Support\ArabicText::presentationMap())->toHaveCount(0xFEFC - 0xFE80 + 1);
})->skip(! class_exists(\Normalizer::class), 'intl غير متاح');

it('يفتح الرابط القديم بصفةٍ واحدة نصاً ويُهمل التالف', function () {
    $gov = Governorate::factory()->create();
    $driver = Profession::where('is_system', false)->first();
    clWorker($gov, 'مدخل البيانات');
    clWorker($gov, 'صاحب الصفة الأخرى', $driver);

    $this->actingAs(clUser([$gov]));

    Livewire::withQueryParams(['prof' => (string) $driver->id])->test(Index::class)
        ->assertSet('profession', [(string) $driver->id])
        ->assertSee('صاحب الصفة الأخرى')
        ->assertDontSee('مدخل البيانات');

    expect(App\Support\Contractors\ContractorsListQuery::ids(['3', '12x', '', '3', 4]))->toBe([3, 4])
        ->and(App\Support\Contractors\ContractorsListQuery::ids('1,2x, 5'))->toBe([1, 5]);
});

it('يقسم المحافظة بالصفة: عنوانٌ فرعي ومسلسلٌ وإجماليٌّ لكل صفة ثم إجمالي المحافظة', function () {
    $gov = Governorate::factory()->create();
    $dataEntry = Profession::where('is_system', true)->first();
    $other = Profession::where('is_system', false)->ordered()->first();

    clWorker($gov, 'مدخل أول');
    clWorker($gov, 'مدخل ثان');
    clWorker($gov, 'صاحب صفة أخرى', $other);

    $this->actingAs(clUser([$gov]));

    $lines = clCapture($this)['pages'][0];
    $types = array_column($lines, 'type');

    expect($types)->toBe(['head', 'sub', 'pair', 'subtotal', 'sub', 'pair', 'subtotal', 'total'])
        ->and($lines[1]['title'])->toBe($dataEntry->name)
        ->and($lines[2]['right'][0])->toBe(1)->and($lines[2]['left'][0])->toBe(2)
        ->and($lines[3]['text'])->toContain($dataEntry->name)->toContain('2')
        // الصفة التالية تبدأ مسلسلها من ١
        ->and($lines[4]['title'])->toBe($other->name)
        ->and($lines[5]['right'][0])->toBe(1)
        ->and($lines[7]['text'])->toContain('3');

    // صفةٌ واحدة: بلا أقسام
    $single = clCapture($this, ['prof' => $dataEntry->id])['pages'][0];
    expect(array_column($single, 'type'))->toBe(['head', 'pair', 'total']);
});

it('يكمل القسم في الصفحة التالية بعنوانَي المحافظة والصفة «تابع» ولا تفيض الإجماليات', function () {
    $rows = fn ($n) => array_map(fn ($i) => ['name' => "اسم $i"], range(1, $n));

    $pages = App\Support\Contractors\ColumnPages::build([[
        'title' => 'أ', 'total' => 'إجمالي أ',
        'sections' => [
            ['title' => 'ص١', 'rows' => $rows(10), 'total' => 'إجمالي ص١'],
            ['title' => 'ص٢', 'rows' => $rows(3), 'total' => 'إجمالي ص٢'],
        ],
    ]], 6, 6);

    foreach ($pages as $page) {
        expect(count($page))->toBeLessThanOrEqual(6);
    }

    $all = array_merge(...$pages);
    $continued = array_values(array_filter($all, fn ($l) => $l['type'] === 'sub' && $l['continued']));

    expect($continued)->not->toBeEmpty()
        ->and(array_column(array_filter($all, fn ($l) => $l['type'] === 'pair'), 'right'))->not->toBeEmpty()
        ->and(end($all)['type'])->toBe('total')
        // كل الأسماء الثلاثة عشر وُزِّعت مرةً واحدة
        ->and(collect($all)->where('type', 'pair')->sum(fn ($l) => 1 + ($l['left'] ? 1 : 0)))->toBe(13);
});

it('لا يفيض بيانٌ بأقسام الصفات إلى صفحةٍ زائدة', function () {
    $gov = Governorate::factory()->create();
    $office = Office::factory()->create(['governorate_id' => $gov->id]);
    $professions = Profession::ordered()->take(3)->get();

    foreach (range(1, 180) as $i) {
        $c = Contractor::factory()->create(['name' => "عبد الرحمن محمد عبد العزيز السيد $i", 'profession_id' => $professions[$i % 3]->id]);
        ContractorAssignment::create(['contractor_id' => $c->id, 'office_id' => $office->id, 'started_on' => '2026-09-01']);
    }

    $this->actingAs(clUser([$gov]));

    $captured = [];
    View::composer('print.contractors-list-pdf', function ($view) use (&$captured) {
        $captured = $view->getData();
    });

    $pdf = $this->get(route('contractors.list.pdf'))->assertOk()->getContent();

    expect(count($captured['pages']))->toBeGreaterThan(1)
        ->and(preg_match_all('#/Type\s*/Page[^s]#', $pdf))->toBe(count($captured['pages']));
});
