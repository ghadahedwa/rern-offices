<?php

use App\Livewire\Reports\VehicleDeviceCount;
use App\Livewire\Vehicles\Create;
use App\Livewire\Vehicles\Show;
use App\Models\Governorate;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleEquipmentItem;
use App\Models\VehicleEquipmentValue;
use App\Reports\VehicleColumns;
use App\Reports\VehicleDeviceCountMatrix;
use App\Support\VehicleEquipment;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

function eqAdmin(): User
{
    return tap(User::factory()->create())->assignRole(Role::findOrCreate('super-admin', 'web'));
}

function eqItem(string $name): VehicleEquipmentItem
{
    return VehicleEquipmentItem::where('name', $name)->firstOrFail();
}

function eqVehicle(?Governorate $gov = null): Vehicle
{
    return Vehicle::create([
        'governorate_id' => ($gov ?? Governorate::factory()->create())->id,
        'name' => 'سيارة '.uniqid(),
    ]);
}

function eqSet(Vehicle $v, array $byName): void
{
    $input = [];
    foreach ($byName as $name => $value) {
        $input[eqItem($name)->id] = (string) $value;
    }
    VehicleEquipment::save($v, $input, VehicleEquipment::items($v));
}

it('يعرض كل العناصر المفعّلة في الفورم صفاً لكلٍّ ولو لم تُسجَّل قيمها', function () {
    $v = eqVehicle();

    $html = Livewire::actingAs(eqAdmin())->test(Create::class, ['vehicle' => $v])
        ->set('activeTab', 3)->html();

    foreach (VehicleEquipmentItem::pluck('name') as $name) {
        expect($html)->toContain($name);
    }
});

it('يحفظ الأعداد والحالات ويكتب العمود القديم معها', function () {
    $v = eqVehicle();

    Livewire::actingAs(eqAdmin())->test(Create::class, ['vehicle' => $v])
        ->set('activeTab', 3)
        ->set('equipment.'.eqItem('لابتوب')->id, '3')
        ->set('equipment.'.eqItem('شاشات')->id, '2')
        ->set('equipment.'.eqItem('المولد الكهربائي')->id, 'broken')
        ->call('saveAndExit')->assertHasNoErrors();

    expect(VehicleEquipmentValue::where('vehicle_id', $v->id)->count())->toBe(3)
        ->and($v->fresh()->laptops_count)->toBe(3)
        ->and($v->fresh()->generator_status)->toBe('broken')
        ->and(VehicleEquipment::statusOf($v->fresh(), 'generator_status'))->toBe('broken');
});

it('الفارغ لم يُسجَّل لا صفر ويحذف الصف', function () {
    $v = eqVehicle();
    eqSet($v, ['لابتوب' => 4]);

    Livewire::actingAs(eqAdmin())->test(Create::class, ['vehicle' => $v])
        ->set('activeTab', 3)
        ->set('equipment.'.eqItem('لابتوب')->id, '')
        ->call('saveAndExit')->assertHasNoErrors();

    expect(VehicleEquipmentValue::where('vehicle_id', $v->id)->count())->toBe(0)
        ->and($v->fresh()->laptops_count)->toBeNull();
});

it('يرفض عدداً سالباً أو نصاً وحالةً غريبة', function () {
    $v = eqVehicle();
    $count = eqItem('طابعات')->id;
    $status = eqItem('كاميرات المراقبة')->id;

    Livewire::actingAs(eqAdmin())->test(Create::class, ['vehicle' => $v])
        ->set('activeTab', 3)
        ->set("equipment.$count", '-1')->set("equipment.$status", 'weird')
        ->call('saveAndExit')->assertHasErrors(["equipment.$count", "equipment.$status"]);
});

it('معرّف عنصر مدسوس من المتصفح لا يُحفظ', function () {
    $v = eqVehicle();
    $off = VehicleEquipmentItem::create(['name' => 'معطّل بلا قيمة', 'kind' => 'count', 'order' => 50, 'is_active' => false]);

    Livewire::actingAs(eqAdmin())->test(Create::class, ['vehicle' => $v])
        ->set('activeTab', 3)
        ->set('equipment.'.$off->id, '9')
        ->call('saveAndExit');

    expect(VehicleEquipmentValue::where('vehicle_equipment_item_id', $off->id)->count())->toBe(0);
});

it('العنصر المعطَّل يبقى لسيارةٍ سُجِّلت له ويختفي عن غيرها', function () {
    $with = eqVehicle();
    $without = eqVehicle();
    eqSet($with, ['MiFi' => 2]);
    eqItem('MiFi')->update(['is_active' => false]);

    expect(VehicleEquipment::items($with)->pluck('name'))->toContain('MiFi')
        ->and(VehicleEquipment::items($without)->pluck('name'))->not->toContain('MiFi');

    // وحفظ السيارة لا يمحو قيمته
    Livewire::actingAs(eqAdmin())->test(Create::class, ['vehicle' => $with])
        ->set('activeTab', 3)->call('saveAndExit')->assertHasNoErrors();
    expect(VehicleEquipment::load($with->fresh(), VehicleEquipment::items($with))[eqItem('MiFi')->id])->toBe('2');
});

it('عنصر جديد من الإدارة يظهر في كل سيارة ويُحفظ ويُعرض', function () {
    $item = VehicleEquipmentItem::create(['name' => 'راوتر', 'kind' => 'count', 'order' => 20, 'is_active' => true]);
    $v = eqVehicle();

    Livewire::actingAs(eqAdmin())->test(Create::class, ['vehicle' => $v])
        ->set('activeTab', 3)->assertSee('راوتر')
        ->set('equipment.'.$item->id, '5')->call('saveAndExit')->assertHasNoErrors();

    Livewire::actingAs(eqAdmin())->test(Show::class, ['vehicle' => $v])
        ->set('activeTab', 'equipment')->assertSee('راوتر')->assertSee('5');
});

it('عمود «الأجهزة التي تعمل» يضمّ العناصر ومنها الجديدة ويتجاهل الصفر', function () {
    $item = VehicleEquipmentItem::create(['name' => 'راوتر', 'kind' => 'count', 'order' => 20, 'is_active' => true]);
    $v = eqVehicle();
    VehicleEquipment::save($v, [eqItem('لابتوب')->id => '2', eqItem('طابعات')->id => '0', $item->id => '4'], VehicleEquipment::items($v));

    $cell = VehicleColumns::all()['working_equipment']['value'];

    expect($cell($v->fresh()))->toBe('لابتوب: 2، راوتر: 4');
});

it('بيان التجهيزات العددي يجمع من جدول القيم لكل محافظة', function () {
    $gov = Governorate::factory()->create();
    eqSet(eqVehicle($gov), ['لابتوب' => 2, 'شاشات' => 1]);
    eqSet(eqVehicle($gov), ['لابتوب' => 3]);
    eqSet(eqVehicle(), ['لابتوب' => 100]); // محافظة أخرى

    // بلا نطاق مستخدم (null): فلتر المحافظة وحده هو ما يُقصي المحافظة الأخرى
    $m = VehicleDeviceCountMatrix::build(null, ['governorateIds' => [$gov->id], 'showBroken' => false]);

    expect($m['sums'][$gov->id][eqItem('لابتوب')->id])->toBe(5)
        ->and($m['sums'][$gov->id][eqItem('شاشات')->id])->toBe(1)
        ->and(array_keys($m['workingCols']))->toContain(eqItem('MiFi')->id);

    $only = VehicleDeviceCountMatrix::build(null, ['governorateIds' => [$gov->id], 'workingDevices' => [(string) eqItem('شاشات')->id], 'showBroken' => false]);
    expect($only['workingCols'])->toBe([eqItem('شاشات')->id => 'شاشات']);
});


it('فلتر الحالة يقصر على عنصره هو لا أي عنصر حالة آخر', function () {
    $a = eqVehicle(); // الشنطة معطلة والمولد سليم
    $b = eqVehicle(); // الشنطة سليمة والمولد معطل — يجب ألا يظهر بفلتر الشنطة المعطلة
    eqSet($a, ['شنطة التنقلات' => 'broken', 'المولد الكهربائي' => 'available']);
    eqSet($b, ['شنطة التنقلات' => 'available', 'المولد الكهربائي' => 'broken']);

    Livewire::actingAs(eqAdmin())->test(\App\Livewire\Reports\MultiVehicle::class)
        ->set('mobilityBag', 'broken')->call('search')
        ->assertViewHas('vehicles', fn ($rows) => collect($rows->items())->pluck('id')->all() === [$a->id]);
});
// ── التقرير المخصص: عمود وفلتر لكل عنصر حالة من القائمة ──

function eqStatusItem(string $name = 'التكييف'): VehicleEquipmentItem
{
    return VehicleEquipmentItem::create(['name' => $name, 'kind' => 'status', 'order' => 30, 'is_active' => true]);
}

function eqStatusSet(Vehicle $v, VehicleEquipmentItem $item, string $status): void
{
    VehicleEquipment::save($v, [$item->id => $status], VehicleEquipment::items($v));
}

it('عنصر حالة جديد يصير له عمود في التقرير المخصص بعد الكاميرات ولا يتكرر القديم', function () {
    $item = eqStatusItem();

    $keys = array_keys(VehicleColumns::all());
    $at = array_search('eq_status_'.$item->id, $keys, true);

    expect($at)->toBe(array_search('surveillance_cameras', $keys, true) + 1)
        ->and(VehicleColumns::all()['eq_status_'.$item->id]['label'])->toBe('التكييف')
        ->and(VehicleColumns::all()['eq_status_'.$item->id]['filter'])->toBe('eqs_'.$item->id)
        // الثلاثة القديمة تبقى بمفاتيحها ولا يتولّد لها عمود ثانٍ
        ->and(collect($keys)->filter(fn ($k) => str_starts_with($k, 'eq_status_'))->count())->toBe(1);
});

it('عنصر العدد لا يولّد عمود حالة والمعطَّل بلا قيم لا يظهر', function () {
    VehicleEquipmentItem::create(['name' => 'راوتر', 'kind' => 'count', 'order' => 20, 'is_active' => true]);
    $off = eqStatusItem('معطّل بلا قيم');
    $off->update(['is_active' => false]);

    expect(collect(array_keys(VehicleColumns::all()))->filter(fn ($k) => str_starts_with($k, 'eq_status_')))->toBeEmpty();

    // وإن سُجِّلت له قيمة على سيارة يعود عموده
    VehicleEquipmentValue::create(['vehicle_id' => eqVehicle()->id, 'vehicle_equipment_item_id' => $off->id, 'status' => 'broken']);
    expect(array_keys(VehicleColumns::all()))->toContain('eq_status_'.$off->id);
});

it('قيمة العمود حالة العنصر على السيارة أو شرطة', function () {
    $item = eqStatusItem();
    $with = eqVehicle();
    eqStatusSet($with, $item, 'broken');

    $value = VehicleColumns::all()['eq_status_'.$item->id]['value'];

    expect($value($with->fresh()))->toBe('معطل')->and($value(eqVehicle()))->toBe('—');
});

it('فلتر عنصر الحالة في التقرير المخصص يقصر على حالته هو', function () {
    $ac = eqStatusItem();
    $a = eqVehicle(); eqStatusSet($a, $ac, 'broken');      // التكييف معطل
    $b = eqVehicle(); eqStatusSet($b, $ac, 'available');   // التكييف سليم
    $c = eqVehicle();                                       // لم يُسجَّل
    // عنصرٌ آخر معطل عند $b — يجب ألا يتسرّب لفلتر التكييف
    eqSet($b, ['المولد الكهربائي' => 'broken']);

    $page = Livewire::actingAs(eqAdmin())->test(\App\Livewire\Reports\MultiVehicle::class)
        ->set('equipmentStatus.'.$ac->id, ['broken'])->call('search');

    $page->assertViewHas('vehicles', fn ($rows) => collect($rows->items())->pluck('id')->all() === [$a->id]);
    // العمود يدخل التقرير تلقائياً لأن فلتره مفعَّل
    expect($page->get('selectedColumns'))->toContain('eq_status_'.$ac->id);
});

it('اختيار الحالات الثلاث كلها أو لا شيء لا يقيّد الصفوف وقيمة غريبة تُهمَل', function () {
    $ac = eqStatusItem();
    $a = eqVehicle(); eqStatusSet($a, $ac, 'broken');
    $b = eqVehicle();

    foreach ([[], ['available', 'broken', 'not_available'], ['bogus']] as $selection) {
        Livewire::actingAs(eqAdmin())->test(\App\Livewire\Reports\MultiVehicle::class)
            ->set('equipmentStatus.'.$ac->id, $selection)->call('search')
            ->assertViewHas('vehicles', fn ($rows) => collect($rows->items())->pluck('id')->contains($a->id)
                && collect($rows->items())->pluck('id')->contains($b->id));
    }
});

it('منتقي الأعمدة والفلتر يعرضان عنصر الحالة الجديد', function () {
    eqStatusItem('التكييف');

    Livewire::actingAs(eqAdmin())->test(\App\Livewire\Reports\MultiVehicle::class)
        ->assertSee('التكييف')
        ->call('search')->assertSee('التكييف');
});
