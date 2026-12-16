<?php

use App\Livewire\VehicleEquipmentItems\Index;
use App\Models\Governorate;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleEquipmentItem;
use App\Models\VehicleEquipmentValue;
use App\Support\VehicleEquipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function equipmentAdmin(array $abilities = ['offices.settings']): User
{
    foreach ($abilities as $a) {
        Permission::findOrCreate($a, 'web');
    }
    $role = Role::findOrCreate('eq-'.uniqid(), 'web');
    $role->givePermissionTo($abilities);

    return tap(User::factory()->create())->assignRole($role);
}

function equipmentValueFor(VehicleEquipmentItem $item): VehicleEquipmentValue
{
    $vehicle = Vehicle::create([
        'governorate_id' => Governorate::factory()->create()->id, 'name' => 'سيارة '.uniqid(),
    ]);

    return VehicleEquipmentValue::create([
        'vehicle_id' => $vehicle->id, 'vehicle_equipment_item_id' => $item->id, 'count' => 2,
    ]);
}

function eqNames(): array
{
    return VehicleEquipmentItem::ordered()->pluck('name')->all();
}

it('يزرع العناصر التسعة بأنواعها وعمودها القديم', function () {
    $items = VehicleEquipmentItem::ordered()->get();

    expect($items)->toHaveCount(9)
        ->and($items->where('kind', 'count')->pluck('name')->all())
        ->toBe(['لابتوب', 'جهاز بصمة', 'طابعات', 'ماكينات تحصيل', 'MiFi', 'شاشات'])
        ->and($items->where('kind', 'status')->pluck('legacy_column')->all())
        ->toBe(['generator_status', 'surveillance_cameras', 'mobility_bag'])
        ->and($items->firstWhere('name', 'شاشات')->legacy_column)->toBeNull();
});

it('يمنع من لا يملك offices.settings', function () {
    $this->actingAs(equipmentAdmin(['offices.view']));

    Livewire::test(Index::class)->assertForbidden();
});

it('يعرض كل العناصر بترتيبها ويفتح الكارت للتعديل بالضغط', function () {
    $this->actingAs(equipmentAdmin());
    $item = VehicleEquipmentItem::where('name', 'طابعات')->first();

    $c = Livewire::test(Index::class)->assertSeeInOrder(['لابتوب', 'جهاز بصمة', 'طابعات'])
        ->call('edit', $item->id)
        ->assertSet('editing', $item->id)->assertSet('draftName', 'طابعات');

    // الكارت المفتوح بإطار ذهبي سميك كأسئلة الاستبيان
    expect($c->html())->toContain('border-2 border-[#c9a847] p-4');
});

it('«+ إضافة» تُنشئ عنصراً معطَّلاً في آخر القائمة وتفتحه للكتابة', function () {
    $this->actingAs(equipmentAdmin());

    $c = Livewire::test(Index::class)->call('addItem', 'status')
        ->assertSet('editingIsNew', true)->assertSet('draftName', '');

    $new = VehicleEquipmentItem::find($c->get('editing'));
    expect($new->kind)->toBe('status')->and($new->is_active)->toBeFalse()
        ->and($new->order)->toBe(10)
        // معطَّلاً: لا يظهر بلا اسمه الحقيقي في فورم أي سيارة
        ->and(VehicleEquipment::items()->pluck('id'))->not->toContain($new->id);
});

it('«تم» تسمّي العنصر الجديد وتفعّله ويظهر في الفورم', function () {
    $this->actingAs(equipmentAdmin());

    $c = Livewire::test(Index::class)->call('addItem', 'count')
        ->set('draftName', 'راوتر')->call('doneEditing')->assertHasNoErrors()
        ->assertSet('editing', null);

    $item = VehicleEquipmentItem::where('name', 'راوتر')->first();
    expect($item->is_active)->toBeTrue()
        ->and(VehicleEquipment::items()->pluck('id'))->toContain($item->id);
});

it('يرفض اسماً فارغاً أو مكرراً ويبقى الكارت مفتوحاً', function () {
    $this->actingAs(equipmentAdmin());

    Livewire::test(Index::class)->call('addItem', 'count')
        ->call('doneEditing')->assertHasErrors('draftName')->assertSet('editingIsNew', true)
        ->set('draftName', 'لابتوب')->call('doneEditing')->assertHasErrors('draftName');

    // تعديل اسم قائم إلى اسمه نفسه مقبول
    $item = VehicleEquipmentItem::where('name', 'لابتوب')->first();
    Livewire::test(Index::class)->call('edit', $item->id)->call('doneEditing')->assertHasNoErrors();
});

it('«إلغاء» على عنصر جديد يحذفه وعلى قائم يتركه', function () {
    $this->actingAs(equipmentAdmin());

    Livewire::test(Index::class)->call('addItem', 'count')->call('cancelEditing');
    expect(VehicleEquipmentItem::count())->toBe(9);

    $item = VehicleEquipmentItem::where('name', 'MiFi')->first();
    Livewire::test(Index::class)->call('edit', $item->id)->set('draftName', 'تغيّر')->call('cancelEditing');
    expect($item->fresh()->name)->toBe('MiFi');
});

it('فتح عنصر آخر يُلغي الجديد الذي لم يُسمَّ', function () {
    $this->actingAs(equipmentAdmin());
    $other = VehicleEquipmentItem::where('name', 'MiFi')->first();

    Livewire::test(Index::class)->call('addItem', 'count')->call('edit', $other->id);

    expect(VehicleEquipmentItem::count())->toBe(9);
});

it('إضافة ثانية تستبدل الجديد غير المُسمّى ولا تكدّس أسماء «عنصر جديد»', function () {
    $this->actingAs(equipmentAdmin());

    Livewire::test(Index::class)->call('addItem', 'count')->call('addItem', 'status');

    expect(VehicleEquipmentItem::count())->toBe(10);
});

it('الخاصيتان editing وeditingIsNew لا تُغيَّران من المتصفح', function () {
    $this->actingAs(equipmentAdmin());

    expect(fn () => Livewire::test(Index::class)->set('editing', 1))->toThrow(CannotUpdateLockedPropertyException::class);
    expect(fn () => Livewire::test(Index::class)->set('editingIsNew', true))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('لا يتغيّر نوع عنصر سُجِّلت له قيم ويتغيّر لغيره', function () {
    $this->actingAs(equipmentAdmin());
    $used = VehicleEquipmentItem::where('name', 'لابتوب')->first();
    $free = VehicleEquipmentItem::where('name', 'شاشات')->first();
    equipmentValueFor($used);

    Livewire::test(Index::class)->call('setKind', $used->id, 'status')->call('setKind', $free->id, 'status');

    expect($used->fresh()->kind)->toBe('count')->and($free->fresh()->kind)->toBe('status');
});

it('يرفض نوعاً غريباً', function () {
    $this->actingAs(equipmentAdmin());
    $free = VehicleEquipmentItem::where('name', 'شاشات')->first();

    Livewire::test(Index::class)->call('setKind', $free->id, 'weird');

    expect($free->fresh()->kind)->toBe('count');
});

it('لا يحذف عنصراً مستعمَلاً ويحذف غير المستعمَل', function () {
    $this->actingAs(equipmentAdmin());
    $used = VehicleEquipmentItem::where('name', 'لابتوب')->first();
    $free = VehicleEquipmentItem::where('name', 'شاشات')->first();
    equipmentValueFor($used);

    Livewire::test(Index::class)->call('askDelete', $used->id)->call('deleteRow');
    expect(VehicleEquipmentItem::find($used->id))->not->toBeNull();

    Livewire::test(Index::class)->call('askDelete', $free->id)->call('deleteRow');
    expect(VehicleEquipmentItem::find($free->id))->toBeNull();
});

it('لا ينفَّذ الحذف بلا تأكيد مسبق', function () {
    $this->actingAs(equipmentAdmin());
    $free = VehicleEquipmentItem::where('name', 'شاشات')->first();

    Livewire::test(Index::class)->set('deletingId', $free->id)->call('deleteRow');

    expect(VehicleEquipmentItem::find($free->id))->not->toBeNull();
});

it('يعطّل العنصر ويبقى في القائمة وتُعاد تفعيله', function () {
    $this->actingAs(equipmentAdmin());
    $item = VehicleEquipmentItem::where('name', 'MiFi')->first();

    Livewire::test(Index::class)->call('toggleActive', $item->id);
    expect($item->fresh()->is_active)->toBeFalse()->and(VehicleEquipmentItem::active()->count())->toBe(8);

    Livewire::test(Index::class)->call('toggleActive', $item->id);
    expect($item->fresh()->is_active)->toBeTrue();
});

it('الأسهم تبدّل الترتيب فوراً ولا تتجاوز الطرفين', function () {
    $this->actingAs(equipmentAdmin());
    $second = VehicleEquipmentItem::where('name', 'جهاز بصمة')->first();
    $first  = VehicleEquipmentItem::where('name', 'لابتوب')->first();

    Livewire::test(Index::class)->call('move', $second->id, -1);
    expect(eqNames()[0])->toBe('جهاز بصمة')->and(eqNames()[1])->toBe('لابتوب');

    // الأول لا يصعد، والأخير لا ينزل
    Livewire::test(Index::class)->call('move', $second->id, -1);
    expect(eqNames()[0])->toBe('جهاز بصمة');
    $last = VehicleEquipmentItem::ordered()->get()->last();
    Livewire::test(Index::class)->call('move', $last->id, 1);
    expect(VehicleEquipmentItem::ordered()->get()->last()->id)->toBe($last->id);
});

it('الترتيب يعمل ولو تكرّرت الأرقام القديمة', function () {
    $this->actingAs(equipmentAdmin());
    VehicleEquipmentItem::query()->update(['order' => 1]); // كلها بالرقم نفسه والترتيب بالاسم
    $before = eqNames();
    $target = VehicleEquipmentItem::where('name', $before[2])->first();

    Livewire::test(Index::class)->call('move', $target->id, -1);

    $after = eqNames();
    expect($after[1])->toBe($before[2])->and($after[2])->toBe($before[1])
        ->and(VehicleEquipmentItem::pluck('order')->unique()->count())->toBe(9);
});

it('يظلّل نوع العنصر المختار في الكارت المفتوح ويتبع التغيير', function () {
    $this->actingAs(equipmentAdmin());
    $item = VehicleEquipmentItem::where('name', 'شاشات')->first();
    $gold = 'border-2 border-[#c9a847] bg-[#c9a847]/10';

    $c = Livewire::test(Index::class)->call('edit', $item->id);
    expect(substr_count($c->html(), $gold))->toBe(1);

    $c->call('setKind', $item->id, 'status');
    expect(substr_count($c->html(), $gold))->toBe(1)
        ->and($c->html())->toMatch('/'.preg_quote($gold, '/').'[^>]*>\s*<span[^>]*>◐<\/span>\s*حالة/u');
});
