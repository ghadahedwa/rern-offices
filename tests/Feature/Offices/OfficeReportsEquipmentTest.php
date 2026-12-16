<?php

use App\Livewire\Offices\Index;
use App\Livewire\Reports\DeviceCount;
use App\Livewire\Reports\MultiOffice;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeEquipmentItem;
use App\Models\OfficeEquipmentValue;
use App\Models\OfficeType;
use App\Models\User;
use App\Reports\OfficeColumns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * قائمة المقرات والتقرير المتعدد وبيان الأجهزة وأعمدة التقارير تقرأ «عناصر تجهيزات المقرات»
 * (فلاتر وأعمدة تتولّد من العناصر) — لا من الأعمدة وجداول الخيارات القديمة.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(tap(User::factory()->create())->assignRole(Role::findOrCreate('super-admin', 'web')));
    $gov  = Governorate::factory()->create();
    $type = OfficeType::factory()->create();

    $this->cam   = OfficeEquipmentItem::where('legacy_column', 'surveillance_cameras')->first();
    $this->list  = OfficeEquipmentItem::create(['name' => 'نوع الإنترنت', 'kind' => 'list', 'order' => 300, 'is_active' => true,
        'options' => [['key' => 'o1', 'label' => 'ألياف ضوئية'], ['key' => 'o2', 'label' => 'شريحة']]]);
    $this->tab   = OfficeEquipmentItem::create(['name' => 'جهاز لوحي خاص', 'kind' => 'count', 'order' => 301, 'is_active' => true]);

    $this->a = Office::factory()->create(['governorate_id' => $gov->id, 'type_id' => $type->id, 'name' => 'مقر أ']);
    $this->b = Office::factory()->create(['governorate_id' => $gov->id, 'type_id' => $type->id, 'name' => 'مقر ب']);

    $val = fn ($o, $item, array $v) => OfficeEquipmentValue::create(['office_id' => $o->id, 'office_equipment_item_id' => $item->id] + $v);
    $val($this->a, $this->cam, ['status' => 'broken']);
    $val($this->b, $this->cam, ['status' => 'available']);
    $val($this->a, $this->list, ['status' => 'o1']);
    $val($this->b, $this->list, ['status' => 'o2']);
    $val($this->a, $this->tab, ['count' => 4]);
    $val($this->b, $this->tab, ['count' => 1]);
});

it('قائمة المقرات: فلتر التجهيزات يقيّد بقيمة العنصر', function () {
    Livewire::test(Index::class)
        ->set('eq.'.$this->cam->id, 'broken')
        ->assertViewHas('offices', fn ($p) => $p->pluck('name')->all() === ['مقر أ']);

    Livewire::test(Index::class)
        ->set('eq.'.$this->list->id, 'o2')
        ->assertViewHas('offices', fn ($p) => $p->pluck('name')->all() === ['مقر ب']);
});

it('قائمة المقرات: معرّف أو مفتاح تالف من الرابط يُهمَل ولا يُفرغ الشاشة', function () {
    Livewire::test(Index::class)
        ->set('eq', ['987654' => 'broken', $this->cam->id => 'ليس خياراً'])
        ->assertViewHas('offices', fn ($p) => $p->count() === 2);
});

it('التقرير المتعدد: فلتر العنصر بخيارٍ جزئي يقيّد، وتحديد كل الخيارات لا يقيّد', function () {
    Livewire::test(MultiOffice::class)
        ->set('equipmentStatus.'.$this->list->id, ['o1'])->call('search')
        ->assertViewHas('offices', fn ($p) => collect($p->items())->pluck('name')->all() === ['مقر أ']);

    Livewire::test(MultiOffice::class)
        ->set('equipmentStatus.'.$this->list->id, ['o1', 'o2'])->call('search')
        ->assertViewHas('offices', fn ($p) => $p->total() === 2);

    // مفتاحٌ ليس من خيارات العنصر لا يدخل الفلتر
    Livewire::test(MultiOffice::class)
        ->set('equipmentStatus.'.$this->list->id, ['o9'])->call('search')
        ->assertViewHas('offices', fn ($p) => $p->total() === 2);
});

it('أعمدة التقرير تتولّد من العناصر: قائمة بفلترها وعددٌ بلا عمود قديم ومجمَّعة الأجهزة', function () {
    $cols = OfficeColumns::all();
    $a = $this->a->fresh()->load('equipmentValues');
    $b = $this->b->fresh()->load('equipmentValues');

    expect($cols['eq_'.$this->list->id]['filter'])->toBe('eqs_'.$this->list->id)
        ->and(($cols['eq_'.$this->list->id]['value'])($a))->toBe('ألياف ضوئية')
        ->and(($cols['eq_'.$this->list->id]['value'])($b))->toBe('شريحة')
        ->and(($cols['eq_'.$this->tab->id]['value'])($a))->toBe(4)
        ->and(($cols['working_devices']['value'])($a))->toContain('جهاز لوحي خاص: 4')
        // ما لم يُسجَّل: شرطة للقائمة وصفر للعدد
        ->and(($cols['eq_'.$this->list->id]['value'])($this->a->fresh()->setRelation('equipmentValues', collect())))->toBe('—')
        ->and(($cols['eq_'.$this->tab->id]['value'])($this->a->fresh()->setRelation('equipmentValues', collect())))->toBe(0);
});

it('الفلتر المطبَّق يجعل عموده معلَّماً افتراضياً في التقرير المخصّص', function () {
    $keys = OfficeColumns::defaultKeysForFilters(['eqs_'.$this->list->id => ['o1']]);

    expect($keys)->toContain('eq_'.$this->list->id)->not->toContain('eq_'.$this->tab->id);
});

it('بيان الأجهزة العددي: العنصر الجديد عمودٌ ومجموعه من جدول القيم', function () {
    Livewire::test(DeviceCount::class)->call('search')
        ->assertViewHas('matrix', fn ($m) => ($m['workingCols'][$this->tab->id] ?? null) === 'جهاز لوحي خاص'
            && $m['sums'][$this->a->governorate_id][$this->tab->id] === 5);
});

it('العنصر المعطَّل بلا قيم يختفي من الأعمدة والفلاتر، وبقيمٍ يبقى', function () {
    $this->tab->update(['is_active' => false]);
    expect(array_keys(OfficeColumns::all()))->toContain('eq_'.$this->tab->id);

    OfficeEquipmentValue::where('office_equipment_item_id', $this->tab->id)->delete();
    expect(array_keys(OfficeColumns::all()))->not->toContain('eq_'.$this->tab->id);

    $this->list->update(['is_active' => false]);
    OfficeEquipmentValue::where('office_equipment_item_id', $this->list->id)->delete();
    expect(\App\Support\OfficeEquipment::reportChoices())->not->toHaveKey($this->list->id);
});

it('لوحتا الفلاتر المتقدمة تعرضان كل عنصر حالة/قائمة بخياراته من العناصر', function () {
    Livewire::test(Index::class)->set('showAdvanced', true)
        ->assertSee('— نوع الإنترنت —', false)->assertSee('ألياف ضوئية')->assertSee('شريحة');

    Livewire::test(MultiOffice::class)->set('showAdvanced', true)
        ->assertSee('نوع الإنترنت')->assertSee('ألياف ضوئية');
});

/** نصّ خلايا ملف xlsx مفتوحاً فعلاً — لا مجرد نجاح التنزيل */
function equipmentXlsxCells($export): array
{
    $file = tempnam(sys_get_temp_dir(), 'eq') . '.xlsx';
    file_put_contents($file, \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
    $rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray();
    @unlink($file);

    return $rows;
}

it('Excel المقرات: أعمدة العناصر بعناوينها وقيمها لكل مقر', function () {
    $keys   = ['name', 'eq_'.$this->list->id, 'eq_'.$this->tab->id, 'working_devices'];
    $offices = Office::whereIn('id', [$this->a->id, $this->b->id])->orderBy('name')->with('equipmentValues')->get();

    $rows = equipmentXlsxCells(new \App\Exports\OfficesExport($offices, $keys));
    $flat = json_encode($rows, JSON_UNESCAPED_UNICODE);

    expect($flat)->toContain('نوع الإنترنت')->toContain('جهاز لوحي خاص')
        ->toContain('ألياف ضوئية')->toContain('شريحة')->toContain('جهاز لوحي خاص: 4');
});

it('زرّ Excel المخصص يُنزِّل بأعمدة العناصر المختارة', function () {
    \Maatwebsite\Excel\Facades\Excel::fake();

    Livewire::test(MultiOffice::class)->call('search')->set('selectedColumns', ['eq_'.$this->list->id])
        ->call('exportCustomExcel');

    \Maatwebsite\Excel\Facades\Excel::assertDownloaded(
        'offices-custom-' . now()->format('Ymd-His') . '.xlsx',
        fn (\App\Exports\OfficesExport $e) => str_contains(json_encode((fn () => $this->headings())->call($e), JSON_UNESCAPED_UNICODE), 'نوع الإنترنت')
    );
});

it('PDF التقرير المخصص: يطلع بأعمدة العناصر وقيمها', function () {
    $captured = null;
    \Illuminate\Support\Facades\View::composer('print.multi-office-custom-pdf', function ($v) use (&$captured) { $captured = $v->getData(); });

    $this->withSession([
        'report_office_ids'     => [$this->a->id, $this->b->id],
        'report_custom_columns' => ['name', 'eq_'.$this->list->id, 'eq_'.$this->tab->id],
    ])->get(route('reports.multi-office.custom-pdf'))->assertOk();

    expect(json_encode(array_map(fn ($c) => $c['label'] ?? null, $captured['columns']), JSON_UNESCAPED_UNICODE))->toContain('نوع الإنترنت');
});

it('بيان الأجهزة: Excel وPDF يحملان العنصر الجديد ومجموعه', function () {
    $m = \App\Reports\DeviceCountMatrix::build(null, [], null);
    $cells = equipmentXlsxCells(new \App\Exports\DeviceCountExport($m['governorates'], $m['workingCols'], $m['brokenTypes'], $m['sums'], $m['brokenSums']));
    expect(json_encode($cells, JSON_UNESCAPED_UNICODE))->toContain('جهاز لوحي خاص');

    $captured = null;
    \Illuminate\Support\Facades\View::composer('print.device-count-pdf', function ($v) use (&$captured) { $captured = $v->getData(); });
    $this->withSession(['device_count_filters' => []])->get(route('reports.device-count.pdf'))->assertOk();

    expect($captured['workingCols'][$this->tab->id] ?? null)->toBe('جهاز لوحي خاص')
        ->and($captured['sums'][$this->a->governorate_id][$this->tab->id])->toBe(5);
});
