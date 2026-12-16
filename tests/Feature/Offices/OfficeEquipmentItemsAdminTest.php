<?php

use App\Livewire\OfficeEquipmentItems\Index;
use App\Models\Office;
use App\Models\User;
use App\Models\OfficeEquipmentItem;
use App\Models\OfficeEquipmentValue;
use App\Support\OfficeEquipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function officeEquipmentAdmin(array $abilities = ['offices.settings']): User
{
    foreach ($abilities as $a) {
        Permission::findOrCreate($a, 'web');
    }
    $role = Role::findOrCreate('eq-'.uniqid(), 'web');
    $role->givePermissionTo($abilities);

    return tap(User::factory()->create())->assignRole($role);
}

function officeEquipmentValueFor(OfficeEquipmentItem $item): OfficeEquipmentValue
{
    $office = Office::factory()->create();

    return OfficeEquipmentValue::create([
        'office_id' => $office->id, 'office_equipment_item_id' => $item->id, 'count' => 2,
    ]);
}

function oeqNames(): array
{
    return OfficeEquipmentItem::ordered()->pluck('name')->all();
}

it('يزرع العنوانين ثم ست قوائم خدمات ثم ستة عشر عنصراً بترتيب الفورم', function () {
    $all   = OfficeEquipmentItem::ordered()->get();
    $items = $all->where('kind', '!=', 'heading')->values();
    $heads = $all->where('kind', 'heading')->sortBy('order')->pluck('name', 'order')->all();

    expect($heads)->toBe([0 => 'الخدمات والتجهيزات', 7 => 'الأجهزة والمعدات'])
        // الخدمات الست تحت عنوانها (الترتيب ١–٦) قبل عنوان الأجهزة
        ->and($all->slice(1, 6)->pluck('legacy_column')->all())->toBe([
            'microfilm_option_id', 'disabilities_access_id', 'fire_safety_id',
            'document_photocopying_service_id', 'buffet_service_id', 'cleanliness_contract_id',
        ])
        ->and($items)->toHaveCount(22)
        ->and($items->slice(6)->pluck('legacy_column')->all())->toBe([
            'Braille_sign_device', 'queue_management_system', 'surveillance_cameras',
            'payment_machine_count', 'computers_count', 'monitors_count', 'scanners_count', 'printers_count',
            'fingerprints_count', 'air_conditioners_count', 'ups_count', 'fire_extinguishers_count',
            'electricity_meter_type', 'electricity_meter_debt', 'water_meter_type', 'water_meter_debt',
        ])
        // مفاتيح خيارات القوائم النصية = قيم أعمدتها القديمة حرفياً (الكتابة المزدوجة والفلاتر القديمة تعتمد عليها)
        ->and(collect($items->firstWhere('legacy_column', 'queue_management_system')->options)->pluck('key')->all())
        ->toBe(['working', 'not_working', 'not_available']);
});

it('يمنع من لا يملك offices.settings', function () {
    $this->actingAs(officeEquipmentAdmin(['offices.view']));

    Livewire::test(Index::class)->assertForbidden();
});

it('يعرض كل العناصر بترتيبها ويفتح الكارت للتعديل بالضغط', function () {
    $this->actingAs(officeEquipmentAdmin());
    $item = OfficeEquipmentItem::where('name', 'الطابعات')->first();

    $c = Livewire::test(Index::class)->assertSeeInOrder(['ماكينات التحصيل', 'أجهزة الكمبيوتر', 'الطابعات'])
        ->call('edit', $item->id)
        ->assertSet('editing', $item->id)->assertSet('draftName', 'الطابعات');

    // الكارت المفتوح بإطار ذهبي سميك كأسئلة الاستبيان
    expect($c->html())->toContain('border-2 border-[#c9a847] p-4');
});

it('«+ إضافة» تُنشئ عنصراً معطَّلاً في آخر القائمة وتفتحه للكتابة', function () {
    $this->actingAs(officeEquipmentAdmin());

    $c = Livewire::test(Index::class)->call('addItem', 'status')
        ->assertSet('editingIsNew', true)->assertSet('draftName', '');

    $new = OfficeEquipmentItem::find($c->get('editing'));
    expect($new->kind)->toBe('status')->and($new->is_active)->toBeFalse()
        ->and($new->order)->toBe(24)
        // معطَّلاً: لا يظهر بلا اسمه الحقيقي في فورم أي سيارة
        ->and(OfficeEquipment::items()->pluck('id'))->not->toContain($new->id);
});

it('«تم» تسمّي العنصر الجديد وتفعّله ويظهر في الفورم', function () {
    $this->actingAs(officeEquipmentAdmin());

    $c = Livewire::test(Index::class)->call('addItem', 'count')
        ->set('draftName', 'راوتر')->call('doneEditing')->assertHasNoErrors()
        ->assertSet('editing', null);

    $item = OfficeEquipmentItem::where('name', 'راوتر')->first();
    expect($item->is_active)->toBeTrue()
        ->and(OfficeEquipment::items()->pluck('id'))->toContain($item->id);
});

it('يرفض اسماً فارغاً أو مكرراً ويبقى الكارت مفتوحاً', function () {
    $this->actingAs(officeEquipmentAdmin());

    Livewire::test(Index::class)->call('addItem', 'count')
        ->call('doneEditing')->assertHasErrors('draftName')->assertSet('editingIsNew', true)
        ->set('draftName', 'ماكينات التحصيل')->call('doneEditing')->assertHasErrors('draftName');

    // تعديل اسم قائم إلى اسمه نفسه مقبول
    $item = OfficeEquipmentItem::where('name', 'ماكينات التحصيل')->first();
    Livewire::test(Index::class)->call('edit', $item->id)->call('doneEditing')->assertHasNoErrors();
});

it('«إلغاء» على عنصر جديد يحذفه وعلى قائم يتركه', function () {
    $this->actingAs(officeEquipmentAdmin());

    Livewire::test(Index::class)->call('addItem', 'count')->call('cancelEditing');
    expect(OfficeEquipmentItem::count())->toBe(24);

    $item = OfficeEquipmentItem::where('name', 'UPS')->first();
    Livewire::test(Index::class)->call('edit', $item->id)->set('draftName', 'تغيّر')->call('cancelEditing');
    expect($item->fresh()->name)->toBe('UPS');
});

it('فتح عنصر آخر يُلغي الجديد الذي لم يُسمَّ', function () {
    $this->actingAs(officeEquipmentAdmin());
    $other = OfficeEquipmentItem::where('name', 'UPS')->first();

    Livewire::test(Index::class)->call('addItem', 'count')->call('edit', $other->id);

    expect(OfficeEquipmentItem::count())->toBe(24);
});

it('إضافة ثانية تستبدل الجديد غير المُسمّى ولا تكدّس أسماء «عنصر جديد»', function () {
    $this->actingAs(officeEquipmentAdmin());

    Livewire::test(Index::class)->call('addItem', 'count')->call('addItem', 'status');

    expect(OfficeEquipmentItem::count())->toBe(25);
});

it('الخاصيتان editing وeditingIsNew لا تُغيَّران من المتصفح', function () {
    $this->actingAs(officeEquipmentAdmin());

    expect(fn () => Livewire::test(Index::class)->set('editing', 1))->toThrow(CannotUpdateLockedPropertyException::class);
    expect(fn () => Livewire::test(Index::class)->set('editingIsNew', true))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('لا يتغيّر نوع عنصر سُجِّلت له قيم ويتغيّر لغيره', function () {
    $this->actingAs(officeEquipmentAdmin());
    $used = OfficeEquipmentItem::where('name', 'ماكينات التحصيل')->first();
    $free = OfficeEquipmentItem::where('name', 'شاشات العرض')->first();
    officeEquipmentValueFor($used);

    Livewire::test(Index::class)->call('setKind', $used->id, 'status')->call('setKind', $free->id, 'status');

    expect($used->fresh()->kind)->toBe('count')->and($free->fresh()->kind)->toBe('status');
});

it('يرفض نوعاً غريباً', function () {
    $this->actingAs(officeEquipmentAdmin());
    $free = OfficeEquipmentItem::where('name', 'شاشات العرض')->first();

    Livewire::test(Index::class)->call('setKind', $free->id, 'weird');

    expect($free->fresh()->kind)->toBe('count');
});

it('لا يحذف عنصراً مستعمَلاً ويحذف غير المستعمَل', function () {
    $this->actingAs(officeEquipmentAdmin());
    $used = OfficeEquipmentItem::where('name', 'ماكينات التحصيل')->first();
    $free = OfficeEquipmentItem::where('name', 'شاشات العرض')->first();
    officeEquipmentValueFor($used);

    Livewire::test(Index::class)->call('askDelete', $used->id)->call('deleteRow');
    expect(OfficeEquipmentItem::find($used->id))->not->toBeNull();

    Livewire::test(Index::class)->call('askDelete', $free->id)->call('deleteRow');
    expect(OfficeEquipmentItem::find($free->id))->toBeNull();
});

it('لا ينفَّذ الحذف بلا تأكيد مسبق', function () {
    $this->actingAs(officeEquipmentAdmin());
    $free = OfficeEquipmentItem::where('name', 'شاشات العرض')->first();

    Livewire::test(Index::class)->set('deletingId', $free->id)->call('deleteRow');

    expect(OfficeEquipmentItem::find($free->id))->not->toBeNull();
});

it('يعطّل العنصر ويبقى في القائمة وتُعاد تفعيله', function () {
    $this->actingAs(officeEquipmentAdmin());
    $item = OfficeEquipmentItem::where('name', 'UPS')->first();

    Livewire::test(Index::class)->call('toggleActive', $item->id);
    expect($item->fresh()->is_active)->toBeFalse()->and(OfficeEquipmentItem::active()->count())->toBe(23);

    Livewire::test(Index::class)->call('toggleActive', $item->id);
    expect($item->fresh()->is_active)->toBeTrue();
});

it('الأسهم تبدّل الترتيب فوراً ولا تتجاوز الطرفين', function () {
    $this->actingAs(officeEquipmentAdmin());
    $names  = oeqNames();
    $second = OfficeEquipmentItem::where('name', $names[1])->first();

    Livewire::test(Index::class)->call('move', $second->id, -1);
    expect(oeqNames()[0])->toBe($names[1])->and(oeqNames()[1])->toBe($names[0]);

    // الأول لا يصعد، والأخير لا ينزل
    Livewire::test(Index::class)->call('move', $second->id, -1);
    expect(oeqNames()[0])->toBe($names[1]);
    $last = OfficeEquipmentItem::ordered()->get()->last();
    Livewire::test(Index::class)->call('move', $last->id, 1);
    expect(OfficeEquipmentItem::ordered()->get()->last()->id)->toBe($last->id);
});

it('الترتيب يعمل ولو تكرّرت الأرقام القديمة', function () {
    $this->actingAs(officeEquipmentAdmin());
    OfficeEquipmentItem::query()->update(['order' => 1]); // كلها بالرقم نفسه والترتيب بالاسم
    $before = oeqNames();
    $target = OfficeEquipmentItem::where('name', $before[2])->first();

    Livewire::test(Index::class)->call('move', $target->id, -1);

    $after = oeqNames();
    expect($after[1])->toBe($before[2])->and($after[2])->toBe($before[1])
        ->and(OfficeEquipmentItem::pluck('order')->unique()->count())->toBe(24);
});

it('يظلّل نوع العنصر المختار في الكارت المفتوح ويتبع التغيير', function () {
    $this->actingAs(officeEquipmentAdmin());
    $item = OfficeEquipmentItem::where('name', 'شاشات العرض')->first();
    $gold = 'border-2 border-[#c9a847] bg-[#c9a847]/10';

    $c = Livewire::test(Index::class)->call('edit', $item->id);
    expect(substr_count($c->html(), $gold))->toBe(1);

    $c->call('setKind', $item->id, 'status');
    expect(substr_count($c->html(), $gold))->toBe(1)
        ->and($c->html())->toMatch('/'.preg_quote($gold, '/').'[^>]*>\s*<span[^>]*>◐<\/span>\s*حالة/u');
});

// ── طبقة البيانات `OfficeEquipment` ──

it('الحفظ يكتب القيم ويحذف الفارغة ويُكتب في العمود القديم أيضاً (كتابة مزدوجة)', function () {
    $office    = Office::factory()->create(['computers_count' => 9]);
    $computers = OfficeEquipmentItem::where('legacy_column', 'computers_count')->first();
    $printers  = OfficeEquipmentItem::where('legacy_column', 'printers_count')->first();
    $items     = OfficeEquipment::items($office);

    OfficeEquipment::save($office, [$computers->id => '4', $printers->id => '0'], $items);

    expect(OfficeEquipmentValue::where('office_id', $office->id)->count())->toBe(2)
        ->and($office->fresh()->computers_count)->toBe(4)
        // الصفر المسجَّل صفرٌ لا «لم يُسجَّل»
        ->and($office->fresh()->printers_count)->toBe(0)
        ->and(OfficeEquipment::load($office, $items)[$printers->id])->toBe('0');

    // الفارغ يحذف الصفّ ويُفرّغ العمود القديم
    OfficeEquipment::save($office, [$computers->id => '', $printers->id => '0'], $items);

    expect(OfficeEquipmentValue::where('office_id', $office->id)->count())->toBe(1)
        ->and($office->fresh()->computers_count)->toBeNull();
});

it('العنصر المعطَّل يبقى معروضاً للمقر الذي سُجِّلت له قيمته وحده', function () {
    $with    = Office::factory()->create();
    $without = Office::factory()->create();
    $ups     = OfficeEquipmentItem::where('legacy_column', 'ups_count')->first();
    OfficeEquipmentValue::create(['office_id' => $with->id, 'office_equipment_item_id' => $ups->id, 'count' => 3]);
    $ups->update(['is_active' => false]);

    expect(OfficeEquipment::items($with)->pluck('id'))->toContain($ups->id)
        ->and(OfficeEquipment::items($without)->pluck('id'))->not->toContain($ups->id)
        ->and(OfficeEquipment::items()->pluck('id'))->not->toContain($ups->id);
});

it('قواعد التحقق ترفض السالب والنص وما فوق حدّ العمود القديم', function () {
    $items = OfficeEquipment::items();
    $id    = $items->firstWhere('kind', 'count')->id;
    $rules = OfficeEquipment::rules($items);

    $check = fn ($v) => Validator::make(['equipment' => [$id => $v]], $rules)->passes();

    expect($check('3'))->toBeTrue()->and($check(''))->toBeTrue()->and($check('0'))->toBeTrue()
        ->and($check('-1'))->toBeFalse()->and($check('abc'))->toBeFalse()->and($check('65536'))->toBeFalse();
});

it('عنصر الحالة يقبل الحالات الثلاث وحدها', function () {
    $item  = OfficeEquipmentItem::create(['name' => 'مولد', 'kind' => 'status', 'order' => 10, 'is_active' => true]);
    $rules = OfficeEquipment::rules(collect([$item]));

    $check = fn ($v) => Validator::make(['equipment' => [$item->id => $v]], $rules)->passes();

    expect($check('available'))->toBeTrue()->and($check('broken'))->toBeTrue()
        ->and($check('not_available'))->toBeTrue()->and($check('weird'))->toBeFalse();
});

it('هجرة النقل تنقل أعمدة المقرات القديمة بمجاميعها، المحذوف ناعماً منها', function () {
    $a = Office::factory()->create(['computers_count' => 5, 'ups_count' => 0]);
    $b = Office::factory()->create(['computers_count' => 7]);
    $b->delete(); // حذفٌ ناعم — بياناته باقية وقد تُسترجع
    Office::factory()->create(); // بلا قيم — لا صفّ له

    OfficeEquipmentValue::query()->delete();
    (require database_path('migrations/2026_12_16_000005_copy_office_equipment_to_values.php'))->up();

    $computers = OfficeEquipmentItem::where('legacy_column', 'computers_count')->first();
    $ups       = OfficeEquipmentItem::where('legacy_column', 'ups_count')->first();

    expect(OfficeEquipmentValue::where('office_equipment_item_id', $computers->id)->sum('count'))->toBe(12)
        ->and(OfficeEquipmentValue::where('office_equipment_item_id', $computers->id)->count())->toBe(2)
        // الصفر نُقل صفاً لا NULL
        ->and(OfficeEquipmentValue::where('office_equipment_item_id', $ups->id)->value('count'))->toBe(0);

    // إعادة التشغيل لا تكرّر
    (require database_path('migrations/2026_12_16_000005_copy_office_equipment_to_values.php'))->up();
    expect(OfficeEquipmentValue::where('office_equipment_item_id', $computers->id)->count())->toBe(2);
});

it('حذف المقر نهائياً يحذف قيمه', function () {
    $office = Office::factory()->create();
    $item   = OfficeEquipmentItem::first();
    OfficeEquipmentValue::create(['office_id' => $office->id, 'office_equipment_item_id' => $item->id, 'count' => 1]);

    $office->forceDelete();

    expect(OfficeEquipmentValue::count())->toBe(0);
});
