<?php

use App\Exports\SurveyResponsesExport;
use App\Livewire\Surveys\Index;
use App\Livewire\Surveys\Responses;
use App\Models\Office;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Support\PermissionGroups;
use App\Support\Surveys\SurveyResponsesQuery;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * منشئ الاستبيانات — المرحلة ب (الردود): الدخول (الصلاحية + دور الاستبيان) · نطاق المحافظات ·
 * الفلاتر (الفترة بتوقيت القاهرة · البحث المطبَّع) · التفاصيل · Excel بورقتيه ومحتواه · PDF · القائمة للمطالِع.
 */

/** مطالِع ردود: صلاحية الردود + دورٌ يُسند للاستبيان + محافظة */
function srViewer(?Survey $survey, array $governorateIds = [], bool $withPermission = true): User
{
    Permission::findOrCreate(Survey::RESPONSES_PERMISSION, 'web');
    $role = Role::findOrCreate('sr-viewer-'.uniqid(), 'web');
    if ($withPermission) {
        $role->givePermissionTo(Survey::RESPONSES_PERMISSION);
    }
    $survey?->roles()->attach($role->id);
    $user = tap(User::factory()->create())->assignRole($role);
    $user->governorates()->sync($governorateIds);

    return $user->fresh();
}

function srAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

/** استبيان منشور يسأل عن المقر: اختيار واحد · متعدد · نجوم · نص */
function srSurvey(array $attrs = []): Survey
{
    return svSurvey($attrs + ['title' => 'جاهزية المقرات', 'status' => Survey::STATUS_PUBLISHED, 'asks_office' => true], [
        svChoice(),
        svChoice('المتوفر', 'multi'),
        ['type' => 'stars', 'label' => 'سهولة الحركة'],
        ['type' => 'textarea', 'label' => 'ملاحظات'],
    ]);
}

/** ردٌّ مباشرةً في الجدول بإجاباتٍ بنصوص الأسئلة */
function srResponse(Survey $survey, ?Office $office, array $answers = [], array $attrs = []): SurveyResponse
{
    $response = SurveyResponse::create($attrs + [
        'survey_id'      => $survey->id,
        'office_id'      => $office?->id,
        'governorate_id' => $office?->governorate_id,
    ]);
    foreach ($answers as $label => $values) {
        $question = $survey->questions()->where('label', $label)->firstOrFail();
        foreach ((array) $values as $value) {
            $column = \App\Support\Surveys\QuestionTypes::column($question->type);
            $response->answers()->create(['question_id' => $question->id, $column => $value]);
        }
    }

    return $response;
}

// ── الدخول ──

it('opens the responses only with the permission AND a role attached to the survey', function () {
    $survey = srSurvey();

    $this->actingAs(srAdmin())->get(route('surveys.responses', $survey))->assertOk();
    $this->actingAs(srViewer($survey))->get(route('surveys.responses', $survey))->assertOk();
    $this->actingAs(srViewer(null))->get(route('surveys.responses', $survey))->assertForbidden();               // صلاحية بلا دور الاستبيان
    $this->actingAs(srViewer($survey, [], withPermission: false))->get(route('surveys.responses', $survey))->assertForbidden(); // دور بلا صلاحية
});

it('has no responses page for a draft', function () {
    $survey = srSurvey(['status' => Survey::STATUS_DRAFT]);
    $this->actingAs(srAdmin())->get(route('surveys.responses', $survey))->assertNotFound();
});

// ── النطاق ──

it('shows a viewer the responses of their governorates only — a foreign ?gov returns nothing', function () {
    $mine = Office::factory()->create(['name' => 'مقري']);
    $foreign = Office::factory()->create(['name' => 'مقر غيري']);
    $survey = srSurvey();
    srResponse($survey, $mine);
    srResponse($survey, $foreign);
    $viewer = srViewer($survey, [$mine->governorate_id]);

    expect(SurveyResponsesQuery::fromInput($survey, [])->query($viewer)->pluck('office_id')->all())->toBe([$mine->id])
        ->and(SurveyResponsesQuery::fromInput($survey, ['gov' => (string) $foreign->governorate_id])->query($viewer)->count())->toBe(0)
        ->and(SurveyResponsesQuery::fromInput($survey, [])->query(srAdmin())->count())->toBe(2);

    $this->actingAs($viewer)->get(route('surveys.responses', $survey))->assertSee('مقري')->assertDontSee('مقر غيري');
});

it('hides a response whose office was deleted from everyone but the super admin', function () {
    $office = Office::factory()->create();
    $survey = srSurvey();
    srResponse($survey, null, [], ['governorate_id' => $office->governorate_id]);
    $viewer = srViewer($survey, [$office->governorate_id]);

    expect(SurveyResponsesQuery::fromInput($survey, [])->query($viewer)->count())->toBe(0)
        ->and(SurveyResponsesQuery::fromInput($survey, [])->query(srAdmin())->count())->toBe(1);
});

it('shows every response of a survey without an office question to a permitted viewer', function () {
    $survey = srSurvey(['asks_office' => false]);
    srResponse($survey, null);
    srResponse($survey, null);

    expect(SurveyResponsesQuery::fromInput($survey, ['gov' => '5'])->query(srViewer($survey))->count())->toBe(2);
});

// ── الفلاتر ──

it('filters the period by the Cairo day — a response at 01:30 Cairo belongs to that day', function () {
    $survey = srSurvey(['asks_office' => false]);
    $late = srResponse($survey, null);
    $late->forceFill(['created_at' => '2026-12-01 23:30:00'])->save();   // = 2026-12-02 01:30 القاهرة
    $early = srResponse($survey, null);
    $early->forceFill(['created_at' => '2026-12-01 10:00:00'])->save();
    $next = srResponse($survey, null);
    $next->forceFill(['created_at' => '2026-12-02 23:00:00'])->save();   // = 2026-12-03 01:00 القاهرة — خارج اليوم

    $ids = SurveyResponsesQuery::fromInput($survey, ['from' => '2026-12-02', 'to' => '2026-12-02'])->query(srAdmin())->pluck('id')->all();
    expect($ids)->toBe([$late->id]);
});

it('searches inside text answers with Arabic normalization', function () {
    $survey = srSurvey(['asks_office' => false]);
    $hit = srResponse($survey, null, ['ملاحظات' => 'المنحدر بلا درابزين في المدخل']);
    srResponse($survey, null, ['ملاحظات' => 'كل شيء جيد']);

    // «فى» بالألف المقصورة وبمسافة — التطبيع يوحّد الياء ويزيل المسافات
    expect(SurveyResponsesQuery::fromInput($survey, ['q' => 'درابزين فى'])->query(srAdmin())->pluck('id')->all())->toBe([$hit->id]);
});

// ── التفاصيل ──

it('shows the answers in the details row by option label, not key', function () {
    $office = Office::factory()->create();
    $survey = srSurvey();
    $response = srResponse($survey, $office, ['هل يوجد منحدر؟' => 'o2', 'المتوفر' => ['o1', 'o2'], 'سهولة الحركة' => 4]);
    $this->actingAs(srAdmin());

    Livewire::test(Responses::class, ['survey' => $survey])
        ->call('toggle', $response->id)
        ->assertSee('لا يوجد')
        ->assertSee('يوجد، لا يوجد')
        ->assertSee('4 من 5');
});

// ── التصدير ──

it('exports two sheets — one row per response with labels and numbers, and the long data — within scope', function () {
    $mine = Office::factory()->create(['name' => 'مقري']);
    $foreign = Office::factory()->create(['name' => 'مقر غيري']);
    $survey = srSurvey();
    srResponse($survey, $mine, ['هل يوجد منحدر؟' => 'o1', 'المتوفر' => ['o1', 'o2'], 'سهولة الحركة' => 4]);
    srResponse($survey, $foreign, ['هل يوجد منحدر؟' => 'o2']);
    $viewer = srViewer($survey, [$mine->governorate_id]);

    $path = tempnam(sys_get_temp_dir(), 'sv').'.xlsx';
    file_put_contents($path, Excel::raw(new SurveyResponsesExport(SurveyResponsesQuery::fromInput($survey, []), $viewer), ExcelFormat::XLSX));
    $book = IOFactory::load($path);

    $wide = $book->getSheet(0)->toArray();
    $long = $book->getSheet(1)->toArray();
    expect($book->getSheetCount())->toBe(2)
        ->and(count($wide))->toBe(2)                                  // الرأس + ردّ مقري وحده
        ->and($wide[0])->toContain('هل يوجد منحدر؟')
        ->and($wide[1])->toContain('مقري')->toContain('يوجد')->toContain('يوجد، لا يوجد')
        ->and(in_array(4, $wide[1], false))->toBeTrue()
        ->and(collect($long)->flatten()->contains('مقر غيري'))->toBeFalse()
        ->and(collect($long)->filter(fn ($row) => $row[4] === 'المتوفر')->count())->toBe(2);   // سطرٌ لكل خيار
});

it('refuses the Excel export when access was revoked while the page was open', function () {
    $survey = srSurvey(['asks_office' => false]);
    $viewer = srViewer($survey);
    $this->actingAs($viewer);
    $component = Livewire::test(Responses::class, ['survey' => $survey]);

    $survey->roles()->detach();
    $component->call('exportExcel')->assertForbidden();
});

it('guards the PDF route and prints only responses in scope', function () {
    $mine = Office::factory()->create(['name' => 'مقري']);
    $foreign = Office::factory()->create(['name' => 'مقر غيري']);
    $survey = srSurvey();
    srResponse($survey, $mine, ['ملاحظات' => 'نص ردّي']);
    srResponse($survey, $foreign, ['ملاحظات' => 'نص غيري']);

    $this->actingAs(srViewer(null))->get(route('surveys.responses.pdf', $survey))->assertForbidden();

    $captured = null;
    View::composer('print.survey-responses-pdf', function ($view) use (&$captured) { $captured = $view->getData(); });

    $response = $this->actingAs(srViewer($survey, [$mine->governorate_id]))->get(route('surveys.responses.pdf', $survey));
    $response->assertOk();
    expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue()
        ->and($captured['total'])->toBe(1)
        ->and($captured['responses']->pluck('office_id')->all())->toBe([$mine->id]);
});

// ── القائمة للمطالِع ──

it('lists for a viewer only the surveys of their roles, without build actions, with scoped counts', function () {
    $mine = Office::factory()->create();
    $foreign = Office::factory()->create();
    $assigned = srSurvey(['title' => 'استبيان أدواري']);
    srSurvey(['title' => 'استبيان آخر']);
    srResponse($assigned, $mine);
    srResponse($assigned, $foreign);
    $viewer = srViewer($assigned, [$mine->governorate_id]);
    $this->actingAs($viewer);

    $this->get(route('surveys.index'))->assertOk()
        ->assertSee('استبيان أدواري')->assertDontSee('استبيان آخر')
        ->assertDontSee(__('home.sv_add'));

    $listed = Livewire::test(Index::class)->viewData('surveys')->getCollection()->sole();
    expect($listed->responses_count)->toBe(1);

    Livewire::test(Index::class)->call('duplicate', $assigned->id)->assertForbidden();
});

it('asks for governorates in the user form when a role has the responses permission', function () {
    expect(PermissionGroups::needsGovernorates([Survey::RESPONSES_PERMISSION]))->toBeTrue()
        ->and(PermissionGroups::needsGovernorates([Survey::MANAGE_PERMISSION]))->toBeFalse();
});
