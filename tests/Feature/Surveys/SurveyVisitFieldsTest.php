<?php

use App\Exports\SurveyResponsesExport;
use App\Livewire\Surveys\Builder;
use App\Livewire\Surveys\Fill;
use App\Livewire\Surveys\Index;
use App\Livewire\Surveys\Responses;
use App\Models\Office;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Surveys\SurveyResponsesQuery;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * «اسم القائم بالزيارة» و«تاريخ الزيارة» كإعدادٍ جاهز (طلب المستخدمة 2026-12-07، نمط البحث الميداني):
 * يُفعَّلان لكل استبيان · يُخزَّنان على الرد · الداخلي يبدأ باسم المستخدم والعام فارغاً · التاريخ اليوم بتوقيت القاهرة
 * ولا يكون مستقبلاً · الإرسال لمقرٍّ له رد يكتب الاسم والتاريخ الجديدين · الشاشة والتصدير تقرآنهما.
 */

function vfSurvey(array $attrs = []): Survey
{
    return svSurvey($attrs + ['title' => 'زيارة', 'status' => Survey::STATUS_PUBLISHED, 'audience' => 'public',
        'token' => Survey::newToken(), 'asks_name' => true, 'asks_visit_date' => true], [
        ['type' => 'text', 'label' => 'ملاحظة'],
    ]);
}

function vfFill(Survey $survey)
{
    return Livewire::test(Fill::class, ['token' => $survey->token]);
}

it('saves both settings from the builder and copies them with a new copy', function () {
    $this->actingAs(svManager());

    Livewire::test(Builder::class)
        ->set('title', 'ميداني')->set('asks_name', true)->set('asks_visit_date', true)
        ->call('addQuestion', 'text')->set('questions.0.label', 'س')
        ->call('saveDraft')->assertHasNoErrors();

    $survey = Survey::where('title', 'ميداني')->sole();
    expect($survey->asks_name)->toBeTrue()->and($survey->asks_visit_date)->toBeTrue();

    $survey->update(['status' => Survey::STATUS_PUBLISHED]);
    Livewire::test(Index::class)->call('duplicate', $survey->id);
    $copy = Survey::where('copied_from_id', $survey->id)->sole();
    expect($copy->asks_name)->toBeTrue()->and($copy->asks_visit_date)->toBeTrue();
});

it('asks nothing extra when the settings are off — and stores NULL', function () {
    $survey = vfSurvey(['asks_name' => false, 'asks_visit_date' => false]);

    $this->get(route('surveys.public', $survey->token))->assertDontSee(__('home.sv_name_question'))->assertDontSee(__('home.sv_visit_date_question'));
    vfFill($survey)->call('submit')->assertHasNoErrors()->assertSet('submitted', true);

    $response = SurveyResponse::sole();
    expect($response->respondent_name)->toBeNull()->and($response->visited_on)->toBeNull();
});

it('requires the name on a public link, and the date, and saves them on the response', function () {
    $survey = vfSurvey();

    vfFill($survey)->call('submit')->assertHasErrors('respondent_name');

    vfFill($survey)->set('respondent_name', 'منى علي')->set('visited_on', '2026-12-01')
        ->call('submit')->assertHasNoErrors();

    $response = SurveyResponse::sole();
    expect($response->respondent_name)->toBe('منى علي')
        ->and($response->visited_on->format('Y-m-d'))->toBe('2026-12-01');
});

it('starts the internal form with the user name, and today in Cairo as the date', function () {
    $survey = vfSurvey(['audience' => 'internal', 'token' => null]);
    $user = User::factory()->create(['name' => 'أحمد المفتش']);
    $this->actingAs($user);

    // ١:٣٠ فجراً بالقاهرة = ٢٢:٣٠ UTC من اليوم السابق — `now()` الخام يعطي الأمس
    $this->travelTo('2026-12-04 22:30:00');
    Livewire::test(Fill::class, ['survey' => $survey])
        ->assertSet('respondent_name', 'أحمد المفتش')
        ->assertSet('visited_on', '2026-12-05');
    $this->travelBack();

    // العام يبدأ بلا اسم
    vfFill(vfSurvey())->assertSet('respondent_name', '');
});

it('rejects a future visit date, a malformed one, and a too-old one', function () {
    $survey = vfSurvey();
    $tomorrow = LocalTime::at(now())->addDay()->format('Y-m-d');

    foreach ([$tomorrow, '2026-13-45', 'أمس', '2019-12-31'] as $bad) {
        vfFill($survey)->set('respondent_name', 'منى')->set('visited_on', $bad)->call('submit')->assertHasErrors('visited_on');
    }
    expect(SurveyResponse::count())->toBe(0);
});

it('lets the next sender overwrite the name and date of a once-per-office response — and does not carry them when choosing the office', function () {
    $office = Office::factory()->create();
    $survey = vfSurvey(['dedupe' => Survey::DEDUPE_OFFICE]);

    vfFill($survey)->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)
        ->set('respondent_name', 'الأول')->set('visited_on', '2026-11-20')->call('submit')->assertHasNoErrors();

    // اختيار المقر يحمّل الإجابات لا الاسم ولا التاريخ (الاسم يبقى ما كتبه، والتاريخ اليوم)
    $second = vfFill($survey)->set('respondent_name', 'الثاني')
        ->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)
        ->assertSet('respondent_name', 'الثاني')
        ->assertSet('visited_on', LocalTime::at(now())->format('Y-m-d'));
    $second->set('visited_on', '2026-12-02')->call('submit')->assertHasNoErrors();

    $response = SurveyResponse::sole();
    expect($response->respondent_name)->toBe('الثاني')->and($response->visited_on->format('Y-m-d'))->toBe('2026-12-02');
});

it('filters the period by the visit date when the survey asks for it — not by the sending moment', function () {
    $survey = vfSurvey(['asks_name' => false]);
    $inside = SurveyResponse::create(['survey_id' => $survey->id, 'visited_on' => '2026-11-10']);
    $outside = SurveyResponse::create(['survey_id' => $survey->id, 'visited_on' => '2026-12-05']);
    // أُرسلا اليوم كلاهما — لو فُلتر بلحظة الإرسال لدخلا الفترة معاً
    $ids = SurveyResponsesQuery::fromInput($survey, ['from' => '2026-11-01', 'to' => '2026-11-30'])->query(srAdmin())->pluck('id')->all();

    expect($ids)->toBe([$inside->id])
        ->and(SurveyResponsesQuery::fromInput($survey, ['from' => '2026-12-05', 'to' => '2026-12-05'])->query(srAdmin())->pluck('id')->all())->toBe([$outside->id]);
});

it('orders by visit date first and searches the visitor name with Arabic normalization', function () {
    $survey = vfSurvey();
    // الأحدث زيارةً يُنشأ **أولاً** — فلا يطابق ترتيب الإرسال ترتيب الزيارة
    $new = SurveyResponse::create(['survey_id' => $survey->id, 'visited_on' => '2026-12-01', 'respondent_name' => 'منى']);
    $old = SurveyResponse::create(['survey_id' => $survey->id, 'visited_on' => '2026-11-01', 'respondent_name' => 'أحمد']);

    expect(SurveyResponsesQuery::fromInput($survey, [])->ordered(srAdmin())->pluck('id')->all())->toBe([$new->id, $old->id])
        ->and(SurveyResponsesQuery::fromInput($survey, ['q' => 'احمد'])->query(srAdmin())->pluck('id')->all())->toBe([$old->id]);
});

it('shows the name and date in the table and the details row, and exports them', function () {
    $survey = vfSurvey(['audience' => 'public']);
    $response = SurveyResponse::create(['survey_id' => $survey->id, 'visited_on' => '2026-11-10', 'respondent_name' => 'سارة محمود']);
    $this->actingAs(srAdmin());

    Livewire::test(Responses::class, ['survey' => $survey])
        ->assertSeeHtml('>سارة محمود</td>')   // خلية «القائم بالزيارة» نفسها (الاسم يظهر في أماكن أخرى كذلك)
        ->assertSee('2026-11-10')->assertSee(__('home.sv_col_visit_date'))
        ->call('toggle', $response->id)->assertSee(__('home.sv_name_question'));

    $path = tempnam(sys_get_temp_dir(), 'sv').'.xlsx';
    file_put_contents($path, Excel::raw(new SurveyResponsesExport(SurveyResponsesQuery::fromInput($survey, []), srAdmin()), ExcelFormat::XLSX));
    $wide = IOFactory::load($path)->getSheet(0)->toArray();

    expect($wide[0])->toContain(__('home.sv_col_visitor'))->toContain(__('home.sv_col_visit_date'))
        ->and($wide[1])->toContain('سارة محمود')->toContain('2026-11-10');
});

// بلاغ المستخدمة: البيانات الثلاث لم تكن ظاهرةً أعلى الباني حتى تُفعَّل (والخانتان مدفونتان في الإعدادات)
it('always shows the three top fields above the questions with a switch each — even on a brand new survey', function () {
    $this->actingAs(svManager());

    $component = Livewire::test(Builder::class)->set('dedupe', 'none')   // الافتراضي «مرة لكل مقر» يفرض المقر ويقفل مفتاحه
        ->assertSee(__('home.sv_top_fields_title'))
        ->assertSee(__('home.sv_office_question'))->assertSee(__('home.sv_name_question'))->assertSee(__('home.sv_visit_date_question'))
        ->assertSet('asks_name', false)->assertSet('asks_visit_date', false);

    // `$toggle` سحرٌ في المتصفح يتحوّل إلى تحديث خاصية — فنحاكيه بـset، ونتحقق أن المفتاح يعكس الحالة
    $html = $component->set('asks_name', true)->set('asks_visit_date', true)->set('asks_office', true)->html();
    expect(substr_count($html, 'aria-checked="true"'))->toBe(3)
        ->and(substr_count($html, 'wire:click="$toggle(') + substr_count($html, 'wire:click="toggleOffice"'))->toBe(3);
});

// بلاغ المستخدمة: مفتاح المقر المقفول «إجباري مع مرة لكل مقر» لبسٌ (لا يُفكّ إلا بتغيير التكرار) — صار الاثنان يتبادلان
it('lets the office switch and the dedupe change each other — no locked switch — and locks every switch only on a published survey', function () {
    $this->actingAs(svManager());

    // قفل المقر وهو «مرة لكل مقر» يُرجع التكرار إلى «بلا قفل»
    Livewire::test(Builder::class)->assertSet('asks_office', true)->assertSet('dedupe', 'office')
        ->call('toggleOffice')->assertSet('asks_office', false)->assertSet('dedupe', 'none')
        // واختيار «مرة لكل مقر» يفعّل المقر
        ->call('setDedupe', 'office')->assertSet('asks_office', true)->assertSet('dedupe', 'office');

    // وقفل المقر مع «مرة لكل جهاز» لا يمسّ التكرار
    Livewire::test(Builder::class)->call('setDedupe', 'device')->call('toggleOffice')
        ->assertSet('asks_office', false)->assertSet('dedupe', 'device');

    // قيمةٌ غريبة من المتصفح تُهمَل
    Livewire::test(Builder::class)->call('setDedupe', 'hack')->assertSet('dedupe', 'office');

    // مفتاح المقر حرٌّ في الواجهة: يستدعي toggleOffice وغير معطَّل
    $html = Livewire::test(Builder::class)->html();
    expect($html)->toContain('wire:click="toggleOffice"')->and($html)->not->toContain('opacity-70 cursor-not-allowed');

    $published = vfSurvey();
    Livewire::test(Builder::class, ['survey' => $published])->call('toggleOffice')->assertForbidden();
    Livewire::test(Builder::class, ['survey' => $published])->call('setDedupe', 'none')->assertForbidden();
    $html = Livewire::test(Builder::class, ['survey' => $published])->html();
    preg_match_all('/<button[^>]*role="switch"[^>]*>/', $html, $switches);
    // مفتاح «بوابة المقرات» حرٌّ عمداً بعد النشر (ظهورٌ لا بنية) — الثلاثة العليا هي المقفولة
    $top = array_values(array_filter($switches[0], fn ($b) => ! str_contains($b, 'togglePortal')));
    expect($top)->toHaveCount(3)
        ->and(collect($top)->every(fn ($b) => str_contains($b, 'disabled') && ! str_contains($b, 'wire:click')))->toBeTrue();
});

// طلب المستخدمة 2026-12-07: «منع التكرار» تحت المحافظة والمقر، والأساسي «مرة لكل مقر» بسطر شرحٍ واحد
it('defaults a new survey to once-per-office (office forced on), with the dedupe control right under the office row and one hint line', function () {
    $this->actingAs(svManager());

    $component = Livewire::test(Builder::class)->assertSet('dedupe', Survey::DEDUPE_OFFICE);
    $html = $component->html();

    expect(strpos($html, __('home.sv_office_question')))->toBeLessThan(strpos($html, __('home.sv_f_dedupe')))          // تحت صفّ المقر
        ->and(strpos($html, __('home.sv_f_dedupe')))->toBeLessThan(strpos($html, __('home.sv_name_question')))        // وقبل صفّ الاسم
        ->and($html)->toContain(__('home.sv_dedupe_hint_office'))
        ->and($html)->not->toContain(__('home.sv_dedupe_hint_none'))                                                   // سطرٌ واحد للمختار وحده
        ->and(substr_count($html, 'aria-checked="true"'))->toBe(1);                                                    // المقر مفروضٌ وحده

    // وتبديله يحرّر مفتاح المقر ويغيّر السطر
    $html = $component->set('dedupe', 'device')->html();
    expect($html)->toContain(__('home.sv_dedupe_hint_device'))->not->toContain(__('home.sv_dedupe_hint_office'))
        ->and(substr_count($html, 'wire:click="$toggle(') + substr_count($html, 'wire:click="toggleOffice"'))->toBe(3);

    // ويُحفظ مع المسودّة: مرة لكل مقر ← سؤال المقر مفعَّل
    $component->set('dedupe', 'office')->set('title', 'افتراضي')->call('addQuestion', 'text')->set('questions.0.label', 'س')->call('saveDraft')->assertHasNoErrors();
    $survey = Survey::where('title', 'افتراضي')->sole();
    expect($survey->dedupe)->toBe('office')->and($survey->asksOffice())->toBeTrue();
});
