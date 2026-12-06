<?php

use App\Exports\VisitReportsExport;
use App\Exports\VisitReportsSheet;
use App\Livewire\Offices\VisitReportsIndex;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * تصدير تقرير الزيارة Excel لمقراتٍ مختارة من قائمة التقارير — مقصورٌ على النطاق،
 * ورقةٌ لكل محافظة، وبأعمدة التقرير المطلوب (المفتش أو المستشار).
 */

function vreUser(array $governorates, string $ability = 'offices.inspector-report.view'): User
{
    Permission::findOrCreate($ability, 'web');
    $role = Role::findOrCreate('vre-'.uniqid(), 'web');
    $role->givePermissionTo($ability);

    $user = tap(User::factory()->create())->assignRole($role);
    $user->governorates()->sync(collect($governorates)->pluck('id'));

    return $user->fresh();
}

/** @return array<string, array<string>> اسم الورقة => أسماء مقراتها */
function vreSheets(VisitReportsExport $export): array
{
    return collect($export->sheets())
        ->mapWithKeys(fn (VisitReportsSheet $sheet) => [$sheet->title() => $sheet->collection()->pluck('name')->all()])
        ->all();
}

beforeEach(function () {
    Excel::fake();
    $this->gharbia  = Governorate::factory()->create(['name' => 'الغربية', 'order' => 1]);
    $this->sinai    = Governorate::factory()->create(['name' => 'شمال سيناء', 'order' => 2]);
    $this->other    = Governorate::factory()->create(['name' => 'أسوان', 'order' => 3]);
    $this->tanta    = Office::factory()->create(['governorate_id' => $this->gharbia->id, 'name' => 'مكتب طنطا', 'cleanliness_rating' => 'good', 'counselor_cleanliness_rating' => 'bad']);
    $this->zefta    = Office::factory()->create(['governorate_id' => $this->gharbia->id, 'name' => 'مكتب زفتى']);
    $this->arish    = Office::factory()->create(['governorate_id' => $this->sinai->id, 'name' => 'مكتب العريش']);
    $this->aswan    = Office::factory()->create(['governorate_id' => $this->other->id, 'name' => 'مكتب أسوان']);
    $this->user     = vreUser([$this->gharbia, $this->sinai]);
});

it('exports only the picked offices, one sheet per governorate', function () {
    Livewire::actingAs($this->user)->test(VisitReportsIndex::class, ['type' => 'inspector'])
        ->set('exportGovernorateIds', [(string) $this->gharbia->id, (string) $this->sinai->id])
        ->set('exportOfficeIds', [(string) $this->tanta->id, (string) $this->arish->id])
        ->call('exportExcel');

    Excel::assertDownloaded('visit-reports-inspector-'.now()->format('Ymd').'.xlsx', function (VisitReportsExport $export) {
        return vreSheets($export) === ['الغربية' => ['مكتب طنطا'], 'شمال سيناء' => ['مكتب العريش']];
    });
});

it('exports every office of the picked governorates when no office is picked', function () {
    Livewire::actingAs($this->user)->test(VisitReportsIndex::class, ['type' => 'inspector'])
        ->set('exportGovernorateIds', [(string) $this->gharbia->id])
        ->call('exportExcel');

    Excel::assertDownloaded('visit-reports-inspector-'.now()->format('Ymd').'.xlsx', function (VisitReportsExport $export) {
        return vreSheets($export) === ['الغربية' => ['مكتب زفتى', 'مكتب طنطا']];
    });
});

it('exports the whole scope — and nothing outside it — when no governorate is picked', function () {
    Livewire::actingAs($this->user)->test(VisitReportsIndex::class, ['type' => 'inspector'])
        ->call('exportExcel');

    Excel::assertDownloaded('visit-reports-inspector-'.now()->format('Ymd').'.xlsx', function (VisitReportsExport $export) {
        return array_keys(vreSheets($export)) === ['الغربية', 'شمال سيناء'];
    });
});

it('ignores a governorate outside the scope sent from the browser', function () {
    Livewire::actingAs($this->user)->test(VisitReportsIndex::class, ['type' => 'inspector'])
        ->set('exportGovernorateIds', [(string) $this->other->id])
        ->call('exportExcel');

    Excel::assertDownloaded('visit-reports-inspector-'.now()->format('Ymd').'.xlsx', function (VisitReportsExport $export) {
        return ! in_array('أسوان', array_keys(vreSheets($export)), true);
    });
});

it('does not export an out-of-scope office sent from the browser', function () {
    $component = Livewire::actingAs($this->user)->test(VisitReportsIndex::class, ['type' => 'inspector'])
        ->set('exportGovernorateIds', [(string) $this->gharbia->id])
        ->set('exportOfficeIds', [(string) $this->aswan->id]);

    expect($component->instance()->exportOffices())->toBeEmpty();
});

it('lists offices only for picked governorates and drops offices of a removed governorate', function () {
    Livewire::actingAs($this->user)->test(VisitReportsIndex::class, ['type' => 'inspector'])
        ->assertViewHas('exportOfficeChoices', [])
        ->set('exportGovernorateIds', [(string) $this->gharbia->id, (string) $this->sinai->id])
        ->assertViewHas('exportOfficeChoices', fn ($choices) => collect($choices)->pluck('id')->sort()->values()->all()
            === collect([$this->tanta->id, $this->zefta->id, $this->arish->id])->sort()->values()->all())
        ->set('exportOfficeIds', [(string) $this->tanta->id, (string) $this->arish->id])
        ->set('exportGovernorateIds', [(string) $this->gharbia->id])
        ->assertSet('exportOfficeIds', [(string) $this->tanta->id]);
});

it('writes the counselor columns in the counselor export', function () {
    $user = vreUser([$this->gharbia], 'offices.counselor-report.view');

    Livewire::actingAs($user)->test(VisitReportsIndex::class, ['type' => 'counselor'])
        ->set('exportGovernorateIds', [(string) $this->gharbia->id])
        ->set('exportOfficeIds', [(string) $this->tanta->id])
        ->call('exportExcel');

    Excel::assertDownloaded('visit-reports-counselor-'.now()->format('Ymd').'.xlsx', function (VisitReportsExport $export) {
        $sheet = $export->sheets()[0];
        $row   = $sheet->map($sheet->collection()->first());

        return $row[2] === 'مكتب طنطا' && $row[6] === Office::CLEANLINESS_RATINGS['bad'];
    });
});

it('refuses the export once the report permission is withdrawn with the page open', function () {
    $component = Livewire::actingAs($this->user)->test(VisitReportsIndex::class, ['type' => 'inspector']);

    $this->user->syncRoles([]);

    $component->call('exportExcel')->assertForbidden();
});

it('builds a real right-to-left workbook with the report headings', function () {
    // الملف الحقيقي لا المزيَّف: beforeEach يستبدل Excel بـfake
    app()->forgetInstance('excel');
    Excel::clearResolvedInstance('excel');

    $offices = collect([$this->tanta->load('governorate', 'officeType', 'structuralCondition')]);
    $raw     = Excel::raw(new VisitReportsExport($offices, 'inspector'), \Maatwebsite\Excel\Excel::XLSX);

    $path = tempnam(sys_get_temp_dir(), 'vre').'.xlsx';
    file_put_contents($path, $raw);
    $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheet(0);
    @unlink($path);

    expect($sheet->getTitle())->toBe('الغربية')
        ->and($sheet->getRightToLeft())->toBeTrue()
        ->and($sheet->getCell('G1')->getValue())->toBe(__('home.cleanliness_rating'))
        ->and($sheet->getCell('C2')->getValue())->toBe('مكتب طنطا')
        ->and($sheet->getCell('G2')->getValue())->toBe(Office::CLEANLINESS_RATINGS['good']);
});
