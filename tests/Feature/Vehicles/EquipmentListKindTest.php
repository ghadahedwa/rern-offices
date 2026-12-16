<?php

use App\Livewire\VehicleEquipmentItems\Index;
use App\Models\Governorate;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleEquipmentItem;
use App\Models\VehicleEquipmentValue;
use App\Support\VehicleEquipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function listAdmin(): User
{
    Permission::findOrCreate('offices.settings', 'web');
    $role = Role::findOrCreate('lst-'.uniqid(), 'web');
    $role->givePermissionTo('offices.settings');

    return tap(User::factory()->create())->assignRole($role);
}

function listItem(array $labels = ['راوتر', 'سويتش']): VehicleEquipmentItem
{
    $options = [];
    foreach (array_values($labels) as $n => $l) {
        $options[] = ['key' => 'o'.($n + 1), 'label' => $l];
    }

    return VehicleEquipmentItem::create([
        'name' => 'قائمة '.uniqid(), 'kind' => 'list', 'order' => 50, 'is_active' => true, 'options' => $options,
    ]);
}

function listVehicle(): Vehicle
{
    return Vehicle::create(['governorate_id' => Governorate::factory()->create()->id, 'name' => 'سيارة '.uniqid()]);
}

it('يُنشئ عنصر قائمة بخياراته ويولّد مفاتيح ثابتة', function () {
    $this->actingAs(listAdmin());

    $c = Livewire::test(Index::class)->call('addItem', 'list')
        ->assertSet('draftOptions', [['key' => null, 'label' => ''], ['key' => null, 'label' => '']])
        ->set('draftName', 'نوع الإنترنت')
        ->set('draftOptions.0.label', 'شريحة')->set('draftOptions.1.label', 'ثابت')
        ->call('doneEditing')->assertHasNoErrors();

    $item = VehicleEquipmentItem::where('name', 'نوع الإنترنت')->first();
    expect($item->kind)->toBe('list')->and($item->is_active)->toBeTrue()
        ->and($item->options)->toBe([['key' => 'o1', 'label' => 'شريحة'], ['key' => 'o2', 'label' => 'ثابت']]);
});

it('يرفض أقل من خيارين وخياراً مكرراً ويبقى الكارت مفتوحاً', function () {
    $this->actingAs(listAdmin());

    Livewire::test(Index::class)->call('addItem', 'list')->set('draftName', 'س')
        ->set('draftOptions.0.label', 'واحد')->call('doneEditing')
        ->assertHasErrors('draftOptions')->assertSet('editingIsNew', true)
        ->set('draftOptions.1.label', 'واحد')->call('doneEditing')->assertHasErrors('draftOptions');
});

it('إعادة تسمية خيار تحفظ مفتاحه وتتبعها قيم السيارات', function () {
    $this->actingAs(listAdmin());
    $item    = listItem();
    $vehicle = listVehicle();
    VehicleEquipmentValue::create(['vehicle_id' => $vehicle->id, 'vehicle_equipment_item_id' => $item->id, 'status' => 'o2']);

    Livewire::test(Index::class)->call('edit', $item->id)
        ->set('draftOptions.1.label', 'سويتش جديد')->call('doneEditing')->assertHasNoErrors();

    expect($item->fresh()->options[1])->toBe(['key' => 'o2', 'label' => 'سويتش جديد'])
        ->and(VehicleEquipment::labelOf($item->fresh(), 'o2'))->toBe('سويتش جديد');
});

it('لا يُحذف خيارٌ مستعمَل لا بالزرّ ولا بدسّ القائمة، ويُحذف غير المستعمَل', function () {
    $this->actingAs(listAdmin());
    $item = listItem(['أ', 'ب', 'ج']);
    VehicleEquipmentValue::create(['vehicle_id' => listVehicle()->id, 'vehicle_equipment_item_id' => $item->id, 'status' => 'o2']);

    // الزرّ
    Livewire::test(Index::class)->call('edit', $item->id)->call('removeOption', 1)
        ->assertSet('draftOptions.1.label', 'ب');

    // الدسّ: قائمة مرسَلة بلا الخيار المستعمَل
    Livewire::test(Index::class)->call('edit', $item->id)
        ->set('draftOptions', [['key' => 'o1', 'label' => 'أ'], ['key' => 'o3', 'label' => 'ج']])
        ->call('doneEditing')->assertHasErrors('draftOptions');
    expect(count($item->fresh()->options))->toBe(3);

    // غير المستعمَل يُحذف
    Livewire::test(Index::class)->call('edit', $item->id)->call('removeOption', 2)->call('doneEditing')->assertHasNoErrors();
    expect(collect($item->fresh()->options)->pluck('key')->all())->toBe(['o1', 'o2']);
});

it('المفتاح الغريب من المتصفح لا يُصدَّق ولا يُعاد استعمال مفتاح حُذف', function () {
    $this->actingAs(listAdmin());
    $item = listItem(['أ', 'ب']);

    Livewire::test(Index::class)->call('edit', $item->id)
        ->set('draftOptions', [['key' => 'o1', 'label' => 'أ'], ['key' => 'o99', 'label' => 'ب']])
        ->call('doneEditing')->assertHasNoErrors();

    // o99 غريب فصار مفتاحاً جديداً بعد أكبر معروف (o2) — لا o99
    expect(collect($item->fresh()->options)->pluck('key')->all())->toBe(['o1', 'o3']);
});

it('لا يُفعَّل عنصر قائمة بلا خيارين وتُقفل مفاتيح النوع كباقي العناصر', function () {
    $this->actingAs(listAdmin());
    $item = VehicleEquipmentItem::create(['name' => 'فارغ', 'kind' => 'list', 'order' => 60, 'is_active' => false, 'options' => [['key' => 'o1', 'label' => 'أ']]]);

    Livewire::test(Index::class)->call('toggleActive', $item->id);

    expect($item->fresh()->is_active)->toBeFalse();
});

it('الفورم يقبل مفاتيح الخيارات وحدها ويحفظ ويحمّل قيمة القائمة', function () {
    $item    = listItem();
    $vehicle = listVehicle();
    $items   = collect([$item]);
    $rules   = VehicleEquipment::rules($items);
    $check   = fn ($v) => Validator::make(['equipment' => [$item->id => $v]], $rules)->passes();

    expect($check('o1'))->toBeTrue()->and($check('o9'))->toBeFalse()->and($check('available'))->toBeFalse();

    VehicleEquipment::save($vehicle, [$item->id => 'o2'], $items);

    expect(VehicleEquipment::load($vehicle, $items)[$item->id])->toBe('o2')
        ->and(VehicleEquipment::labelOf($item, 'o2'))->toBe('سويتش');
});

it('التقرير يولّد فلتراً لعنصر القائمة بخياراته هو لا بالحالات الثلاث', function () {
    $item = listItem(['أ', 'ب']);

    expect(VehicleEquipment::reportStatusItems())->toHaveKey($item->id)
        ->and(VehicleEquipment::reportChoices()[$item->id])->toBe(['o1' => 'أ', 'o2' => 'ب']);
});

// ── عنوان القسم ──

it('«عنوان قسم» عنصرٌ بلا قيمة: يُنشأ ويُرتَّب ولا يدخل التحقق ولا الحفظ ولا التقارير', function () {
    $this->actingAs(listAdmin());

    Livewire::test(Index::class)->call('addItem', 'heading')->set('draftName', 'الشبكة')->call('doneEditing')->assertHasNoErrors();
    $heading = VehicleEquipmentItem::where('name', 'الشبكة')->first();
    $count   = VehicleEquipmentItem::where('kind', 'count')->first();
    $vehicle = listVehicle();
    $items   = VehicleEquipment::items();

    expect($heading->kind)->toBe('heading')->and($heading->is_active)->toBeTrue()
        // يظهر للعرض بترتيبه
        ->and($items->pluck('id'))->toContain($heading->id)
        // لكن لا قاعدة تحقق ولا تحميل ولا حفظ له
        ->and(VehicleEquipment::rules($items))->not->toHaveKey('equipment.'.$heading->id)
        ->and(VehicleEquipment::load($vehicle, $items))->not->toHaveKey($heading->id)
        ->and(VehicleEquipment::countColumns())->not->toHaveKey($heading->id)
        ->and(VehicleEquipment::reportStatusItems())->not->toHaveKey($heading->id);

    // حفظٌ بقيمة مدسوسة للعنوان لا يُنشئ صفاً
    VehicleEquipment::save($vehicle, [$heading->id => '5', $count->id => '2'], $items);
    expect(VehicleEquipmentValue::where('vehicle_equipment_item_id', $heading->id)->count())->toBe(0)
        ->and(VehicleEquipmentValue::where('vehicle_id', $vehicle->id)->count())->toBe(1);
});

it('العنوان يظهر في فورم السيارة وعرضها كعنوان لا كخانة', function () {
    $user = listAdmin();
    foreach (['vehicles.view', 'vehicles.edit'] as $p) {
        Permission::findOrCreate($p, 'web');
        $user->roles->first()->givePermissionTo($p);
    }
    VehicleEquipmentItem::create(['name' => 'قسم الشبكة', 'kind' => 'heading', 'order' => 0, 'is_active' => true]);
    $html = view('livewire.vehicles.includes.create-tab-equipment', [
        'errors' => new \Illuminate\Support\ViewErrorBag(), 'equipmentItems' => VehicleEquipment::items(), 'inp' => '', 'lbl' => '', 'brokenDevices' => [], 'deviceTypes' => collect(),
    ])->render();

    expect($html)->toContain('قسم الشبكة')->and($html)->not->toContain('equipment.'.VehicleEquipmentItem::where('kind', 'heading')->value('id'));
})->skip(fn () => ! view()->exists('livewire.vehicles.includes.create-tab-equipment'));

it('زرّ المعاينة يرسم عناصر التاب المفعَّلة قراءةً فقط ويُغلق', function () {
    $this->actingAs(listAdmin());
    $off = VehicleEquipmentItem::create(['name' => 'عنصر موقوف', 'kind' => 'count', 'order' => 91, 'is_active' => false]);
    $on  = VehicleEquipmentItem::create(['name' => 'عنصر ظاهر', 'kind' => 'count', 'order' => 92, 'is_active' => true]);

    $c = Livewire::test(\App\Livewire\VehicleEquipmentItems\Index::class);
    $c->assertDontSee(__('home.ve_preview_title'));
    $c->call('openPreview');
    $c->assertSee(__('home.ve_preview_title'));
    $c->assertDontSeeHtml('wire:model="equipment.');
    $c->assertSeeHtml('wire:key="equipment-'.$on->id.'"');
    $c->assertDontSeeHtml('wire:key="equipment-'.$off->id.'"');
    $c->call('closePreview');
    $c->assertDontSee(__('home.ve_preview_title'));
});

it('التفعيل على بطاقةٍ مفتوحة يحفظ مسوّدتها أولاً — ثلاثة خيارات في المسوّدة لا تُرفض بخيارات الجدول الفارغة', function () {
    $this->actingAs(listAdmin());

    $c = Livewire::test(\App\Livewire\VehicleEquipmentItems\Index::class)->call('addItem', 'list');
    $id = $c->get('editing');

    // بلا اسم: يُرفض بخطأ الاسم والبطاقة مفتوحة والعنصر غير مفعَّل
    $c->set('draftOptions.0.label', 'أ')->set('draftOptions.1.label', 'ب')->call('addOption')->set('draftOptions.2.label', 'ج')
        ->set('draftName', '')->call('toggleActive', $id)
        ->assertHasErrors(['draftName'])->assertSet('editing', $id);
    expect(\App\Models\VehicleEquipmentItem::find($id)->is_active)->toBeFalse();

    // بالاسم: تُحفظ المسوّدة والعنصر مفعَّل بخياراته الثلاثة
    $c->set('draftName', 'نوع الشبكة')->call('toggleActive', $id)->assertHasNoErrors()->assertSet('editing', null);
    $item = \App\Models\VehicleEquipmentItem::find($id);
    expect($item->is_active)->toBeTrue()->and($item->name)->toBe('نوع الشبكة')->and($item->optionList())->toHaveCount(3);
});

it('خيارٌ واحد في مسوّدة بطاقةٍ مفتوحة لا يُفعَّل ولا يُحفظ', function () {
    $this->actingAs(listAdmin());

    $c = Livewire::test(\App\Livewire\VehicleEquipmentItems\Index::class)->call('addItem', 'list');
    $id = $c->get('editing');
    $c->set('draftName', 'قصير')->set('draftOptions.0.label', 'أ')->call('toggleActive', $id)->assertSet('editing', $id);

    expect(\App\Models\VehicleEquipmentItem::find($id)->is_active)->toBeFalse();
});
