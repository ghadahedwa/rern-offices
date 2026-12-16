<?php

use App\Livewire\Offices\Create;
use App\Livewire\Offices\Show;
use App\Livewire\Reports\DeviceCount;
use App\Models\DeviceType;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeType;
use App\Models\User;
use App\Reports\OfficeColumns;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * عدد طفايات الحريق (طلب 2026-11-17): خانة في «الأجهزة والمعدات» بالخطوة الثانية،
 * وعمود في بيان الأجهزة العددي والتقرير المتعدد، ونوعٌ في الأجهزة المعطلة — على نمط UPS.
 */
beforeEach(function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->actingAs($admin);

    $this->gov = Governorate::factory()->create();
    $this->office = Office::factory()->create([
        'governorate_id' => $this->gov->id,
        'type_id'        => OfficeType::factory()->create()->id,
        'location_description_id' => \App\Models\LocationDescription::create(['name' => 'مبنى حكومي'])->id,
    ]);
});

/** عنصر الطفايات في «عناصر تجهيزات المقرات» (الفورم تُبنى منه). */
function fireItemId(): int
{
    return \App\Models\OfficeEquipmentItem::where('legacy_column', 'fire_extinguishers_count')->value('id');
}

it('يحفظ عدد الطفايات من الخطوة الثانية ويعيده عند التعديل', function () {
    Livewire::test(Create::class, ['office' => $this->office])
        ->call('goToStep', Create::STEP_SERVICES)
        ->set('equipment.'.fireItemId(), '4')
        ->call('nextStep')
        ->assertHasNoErrors();

    expect($this->office->fresh()->fire_extinguishers_count)->toBe(4);

    Livewire::test(Create::class, ['office' => $this->office->fresh()])
        ->assertSet('equipment.'.fireItemId(), '4');
});

it('الخانة الفارغة تُحفظ فارغةً لا صفراً', function () {
    $this->office->update(['fire_extinguishers_count' => 3]);

    Livewire::test(Create::class, ['office' => $this->office])
        ->call('goToStep', Create::STEP_SERVICES)
        ->set('equipment.'.fireItemId(), '')
        ->call('nextStep');

    expect($this->office->fresh()->fire_extinguishers_count)->toBeNull();
});

it('يظهر العدد في صفحة عرض المقر', function () {
    \App\Models\OfficeEquipmentValue::create(['office_id' => $this->office->id, 'office_equipment_item_id' => fireItemId(), 'count' => 6]);

    Livewire::test(Show::class, ['office' => $this->office])
        ->set('activeTab', 'services')
        ->assertSee(\App\Models\OfficeEquipmentItem::find(fireItemId())->name)
        ->assertSeeHtml('dark:text-zinc-100">6</p>');
});

it('يجمع الطفايات لكل محافظة في بيان الأجهزة العددي', function () {
    $item = fireItemId();
    \App\Models\OfficeEquipmentValue::create(['office_id' => $this->office->id, 'office_equipment_item_id' => $item, 'count' => 5]);
    $other = Office::factory()->create(['governorate_id' => $this->gov->id, 'type_id' => $this->office->type_id]);
    \App\Models\OfficeEquipmentValue::create(['office_id' => $other->id, 'office_equipment_item_id' => $item, 'count' => 2]);

    Livewire::test(DeviceCount::class)
        ->call('search')
        ->assertViewHas('matrix', fn ($m) => ($m['workingCols'][$item] ?? null) === \App\Models\OfficeEquipmentItem::find($item)->name
            && $m['sums'][$this->gov->id][$item] === 7);
});

it('الطفاية نوعٌ في الأجهزة المعطلة', function () {
    expect(DeviceType::where('name', 'طفاية حريق')->exists())->toBeTrue();
});

it('عمود الطفايات في التقرير المتعدد وفي خلية الأجهزة المجمّعة', function () {
    \App\Models\OfficeEquipmentValue::create(['office_id' => $this->office->id, 'office_equipment_item_id' => fireItemId(), 'count' => 3]);
    $cols = OfficeColumns::all();
    $office = $this->office->fresh();

    expect(($cols['fire_extinguishers_count']['value'])($office))->toBe(3)
        ->and(($cols['working_devices']['value'])($office))->toContain(\App\Models\OfficeEquipmentItem::find(fireItemId())->name.': 3');
});
