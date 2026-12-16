<?php

use App\Livewire\Offices\Show;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeEquipmentItem;
use App\Models\OfficeEquipmentValue;
use App\Models\OfficeType;
use App\Models\User;
use App\Support\OfficeEquipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * عرض المقر وPDF المقر وبيان المقرات المتعدد يقرؤون «عناصر تجهيزات المقرات» بترتيب الفورم وعناوينها
 * (لا الأعمدة القديمة) — القيمة الجديدة بلا عمود قديم تظهر في الثلاثة.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = tap(User::factory()->create())->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->actingAs($this->admin);

    $this->office = Office::factory()->create([
        'governorate_id' => Governorate::factory()->create()->id,
        'type_id'        => OfficeType::factory()->create()->id,
    ]);
    $this->heading = OfficeEquipmentItem::create(['name' => 'قسم اختباري', 'kind' => 'heading', 'order' => 200, 'is_active' => true]);
    $this->count   = OfficeEquipmentItem::create(['name' => 'جهاز لوحي خاص', 'kind' => 'count', 'order' => 201, 'is_active' => true]);
    $this->list    = OfficeEquipmentItem::create(['name' => 'نوع الإنترنت', 'kind' => 'list', 'order' => 202, 'is_active' => true,
        'options' => [['key' => 'o1', 'label' => 'ألياف ضوئية'], ['key' => 'o2', 'label' => 'شريحة']]]);
    OfficeEquipmentValue::create(['office_id' => $this->office->id, 'office_equipment_item_id' => $this->count->id, 'count' => 6]);
    OfficeEquipmentValue::create(['office_id' => $this->office->id, 'office_equipment_item_id' => $this->list->id, 'status' => 'o1']);
});

it('الأقسام بعناوينها وعناصرها وقيمها (العدد باسم الخيار للقوائم)', function () {
    $sections = OfficeEquipment::sections($this->office->fresh(), OfficeEquipment::items($this->office));

    $mine = collect($sections)->firstWhere('title', 'قسم اختباري');
    expect($mine['rows'])->toHaveCount(2)
        ->and($mine['rows'][0])->toMatchArray(['label' => 'جهاز لوحي خاص', 'value' => '6', 'count' => true])
        ->and($mine['rows'][1])->toMatchArray(['label' => 'نوع الإنترنت', 'value' => 'ألياف ضوئية', 'count' => false]);
});

it('العنصر المعطَّل لا يظهر إلا لمن له قيمة، والعنوان الفارغ يسقط', function () {
    $this->count->update(['is_active' => false]);
    $other = Office::factory()->create(['governorate_id' => $this->office->governorate_id, 'type_id' => $this->office->type_id]);

    $titles = fn ($o) => collect(OfficeEquipment::sections($o->fresh(), OfficeEquipment::items($o)))
        ->flatMap(fn ($s) => collect($s['rows'])->pluck('label'))->all();

    expect($titles($this->office))->toContain('جهاز لوحي خاص')
        ->and($titles($other))->not->toContain('جهاز لوحي خاص');

    $this->heading->update(['is_active' => true]);
    OfficeEquipmentValue::where('office_equipment_item_id', $this->list->id)->delete();
    $this->list->update(['is_active' => false]);
    $this->count->update(['is_active' => false]);
    OfficeEquipmentValue::where('office_equipment_item_id', $this->count->id)->delete();

    expect(collect(OfficeEquipment::sections($other->fresh(), OfficeEquipment::items($other)))->pluck('title')->all())
        ->not->toContain('قسم اختباري');
});

it('شاشة عرض المقر تعرض القسم والعناصر', function () {
    Livewire::test(Show::class, ['office' => $this->office])
        ->set('activeTab', 'services')
        ->assertSee('قسم اختباري')->assertSee('جهاز لوحي خاص')->assertSee('ألياف ضوئية');
});

it('PDF المقر يطبع القسم والعناصر', function () {
    $data = null;
    View::composer('print.office-pdf', function ($view) use (&$data) { $data ??= $view->getData(); });
    $this->get(route('offices.pdf', $this->office))->assertOk();
    $html = view('print.office-pdf', $data)->render();

    expect($html)->toContain('قسم اختباري')->toContain('جهاز لوحي خاص')->toContain('ألياف ضوئية');
});

it('بيان المقرات المتعدد يطبع عناصر كل مقر بأعمدةٍ ثابتة', function () {
    $other = Office::factory()->create(['governorate_id' => $this->office->governorate_id, 'type_id' => $this->office->type_id]);
    $data = null;
    View::composer('print.multi-office-pdf', function ($view) use (&$data) { $data ??= $view->getData(); });

    $this->withSession(['report_office_ids' => [$this->office->id, $other->id]])
        ->get(route('reports.multi-office.pdf'))->assertOk();
    $html = view('print.multi-office-pdf', $data)->render();

    expect($html)->toContain('جهاز لوحي خاص')->toContain('ألياف ضوئية')
        // عدد خلايا الجهاز اللوحي = مقرّان (٦ للأول وصفر للثاني)
        ->and(substr_count($html, 'جهاز لوحي خاص:'))->toBe(2);
});

it('عنصرٌ معطَّل له قيمة على مقرٍّ واحد: يظهر له وحده في العرض المفرد، وعموداً ثابتاً لكل المقرات في الجدول المتعدد', function () {
    $this->count->update(['is_active' => false]);
    $other = Office::factory()->create(['governorate_id' => $this->office->governorate_id, 'type_id' => $this->office->type_id]);
    $items = OfficeEquipment::itemsForOffices(collect([$this->office, $other]));
    $labels = fn ($o, $all) => collect(OfficeEquipment::sections($o->fresh(), $items, $all))
        ->flatMap(fn ($s) => collect($s['rows'])->pluck('label'))->all();

    expect($labels($this->office, false))->toContain('جهاز لوحي خاص')
        ->and($labels($other, false))->not->toContain('جهاز لوحي خاص')
        ->and($labels($other, true))->toContain('جهاز لوحي خاص');
});

it('البيان المتعدد: أعمدة المقرات متطابقة حتى مع عنصرٍ معطَّل سُجِّل لمقرٍّ واحد', function () {
    $this->count->update(['is_active' => false]);
    $other = Office::factory()->create(['governorate_id' => $this->office->governorate_id, 'type_id' => $this->office->type_id]);
    $data = null;
    View::composer('print.multi-office-pdf', function ($view) use (&$data) { $data ??= $view->getData(); });

    $this->withSession(['report_office_ids' => [$this->office->id, $other->id]])
        ->get(route('reports.multi-office.pdf'))->assertOk();
    $html = view('print.multi-office-pdf', $data)->render();

    expect(substr_count($html, 'جهاز لوحي خاص:'))->toBe(2);
});
