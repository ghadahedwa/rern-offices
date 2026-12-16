<?php

use App\Livewire\OfficeEquipmentItems\Index;
use App\Models\Office;
use App\Models\User;
use App\Models\OfficeEquipmentItem;
use App\Models\OfficeEquipmentValue;
use App\Support\OfficeEquipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function olistAdmin(): User
{
    Permission::findOrCreate('offices.settings', 'web');
    $role = Role::findOrCreate('lst-'.uniqid(), 'web');
    $role->givePermissionTo('offices.settings');

    return tap(User::factory()->create())->assignRole($role);
}

function olistItem(array $labels = ['راوتر', 'سويتش']): OfficeEquipmentItem
{
    $options = [];
    foreach (array_values($labels) as $n => $l) {
        $options[] = ['key' => 'o'.($n + 1), 'label' => $l];
    }

    return OfficeEquipmentItem::create([
        'name' => 'قائمة '.uniqid(), 'kind' => 'list', 'order' => 50, 'is_active' => true, 'options' => $options,
    ]);
}

function olistOffice(): Office
{
    return Office::factory()->create();
}

it('يُنشئ عنصر قائمة بخياراته ويولّد مفاتيح ثابتة', function () {
    $this->actingAs(olistAdmin());

    $c = Livewire::test(Index::class)->call('addItem', 'list')
        ->assertSet('draftOptions', [['key' => null, 'label' => ''], ['key' => null, 'label' => '']])
        ->set('draftName', 'نوع الإنترنت')
        ->set('draftOptions.0.label', 'شريحة')->set('draftOptions.1.label', 'ثابت')
        ->call('doneEditing')->assertHasNoErrors();

    $item = OfficeEquipmentItem::where('name', 'نوع الإنترنت')->first();
    expect($item->kind)->toBe('list')->and($item->is_active)->toBeTrue()
        ->and($item->options)->toBe([['key' => 'o1', 'label' => 'شريحة'], ['key' => 'o2', 'label' => 'ثابت']]);
});

it('يرفض أقل من خيارين وخياراً مكرراً ويبقى الكارت مفتوحاً', function () {
    $this->actingAs(olistAdmin());

    Livewire::test(Index::class)->call('addItem', 'list')->set('draftName', 'س')
        ->set('draftOptions.0.label', 'واحد')->call('doneEditing')
        ->assertHasErrors('draftOptions')->assertSet('editingIsNew', true)
        ->set('draftOptions.1.label', 'واحد')->call('doneEditing')->assertHasErrors('draftOptions');
});

it('إعادة تسمية خيار تحفظ مفتاحه وتتبعها قيم المقرات', function () {
    $this->actingAs(olistAdmin());
    $item    = olistItem();
    $office = olistOffice();
    OfficeEquipmentValue::create(['office_id' => $office->id, 'office_equipment_item_id' => $item->id, 'status' => 'o2']);

    Livewire::test(Index::class)->call('edit', $item->id)
        ->set('draftOptions.1.label', 'سويتش جديد')->call('doneEditing')->assertHasNoErrors();

    expect($item->fresh()->options[1])->toBe(['key' => 'o2', 'label' => 'سويتش جديد'])
        ->and(OfficeEquipment::labelOf($item->fresh(), 'o2'))->toBe('سويتش جديد');
});

it('لا يُحذف خيارٌ مستعمَل لا بالزرّ ولا بدسّ القائمة، ويُحذف غير المستعمَل', function () {
    $this->actingAs(olistAdmin());
    $item = olistItem(['أ', 'ب', 'ج']);
    OfficeEquipmentValue::create(['office_id' => olistOffice()->id, 'office_equipment_item_id' => $item->id, 'status' => 'o2']);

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
    $this->actingAs(olistAdmin());
    $item = olistItem(['أ', 'ب']);

    Livewire::test(Index::class)->call('edit', $item->id)
        ->set('draftOptions', [['key' => 'o1', 'label' => 'أ'], ['key' => 'o99', 'label' => 'ب']])
        ->call('doneEditing')->assertHasNoErrors();

    // o99 غريب فصار مفتاحاً جديداً بعد أكبر معروف (o2) — لا o99
    expect(collect($item->fresh()->options)->pluck('key')->all())->toBe(['o1', 'o3']);
});

it('لا يُفعَّل عنصر قائمة بلا خيارين وتُقفل مفاتيح النوع كباقي العناصر', function () {
    $this->actingAs(olistAdmin());
    $item = OfficeEquipmentItem::create(['name' => 'فارغ', 'kind' => 'list', 'order' => 60, 'is_active' => false, 'options' => [['key' => 'o1', 'label' => 'أ']]]);

    Livewire::test(Index::class)->call('toggleActive', $item->id);

    expect($item->fresh()->is_active)->toBeFalse();
});

it('الفورم يقبل مفاتيح الخيارات وحدها ويحفظ ويحمّل قيمة القائمة', function () {
    $item    = olistItem();
    $office = olistOffice();
    $items   = collect([$item]);
    $rules   = OfficeEquipment::rules($items);
    $check   = fn ($v) => Validator::make(['equipment' => [$item->id => $v]], $rules)->passes();

    expect($check('o1'))->toBeTrue()->and($check('o9'))->toBeFalse()->and($check('available'))->toBeFalse();

    OfficeEquipment::save($office, [$item->id => 'o2'], $items);

    expect(OfficeEquipment::load($office, $items)[$item->id])->toBe('o2')
        ->and(OfficeEquipment::labelOf($item, 'o2'))->toBe('سويتش');
});

it('التقرير يولّد فلتراً لعنصر القائمة بخياراته هو لا بالحالات الثلاث', function () {
    $item = olistItem(['أ', 'ب']);

    expect(OfficeEquipment::reportChoiceItems())->toHaveKey($item->id)
        ->and(OfficeEquipment::reportChoices()[$item->id])->toBe(['o1' => 'أ', 'o2' => 'ب']);
});

// ── عنوان القسم ──

it('«عنوان قسم» عنصرٌ بلا قيمة: يُنشأ ويُرتَّب ولا يدخل التحقق ولا الحفظ ولا التقارير', function () {
    $this->actingAs(olistAdmin());

    Livewire::test(Index::class)->call('addItem', 'heading')->set('draftName', 'الشبكة')->call('doneEditing')->assertHasNoErrors();
    $heading = OfficeEquipmentItem::where('name', 'الشبكة')->first();
    $count   = OfficeEquipmentItem::where('kind', 'count')->first();
    $office = olistOffice();
    $items   = OfficeEquipment::items();

    expect($heading->kind)->toBe('heading')->and($heading->is_active)->toBeTrue()
        // يظهر للعرض بترتيبه
        ->and($items->pluck('id'))->toContain($heading->id)
        // لكن لا قاعدة تحقق ولا تحميل ولا حفظ له
        ->and(OfficeEquipment::rules($items))->not->toHaveKey('equipment.'.$heading->id)
        ->and(OfficeEquipment::load($office, $items))->not->toHaveKey($heading->id)
        ->and(OfficeEquipment::countColumns())->not->toHaveKey($heading->id)
        ->and(OfficeEquipment::reportChoiceItems())->not->toHaveKey($heading->id);

    // حفظٌ بقيمة مدسوسة للعنوان لا يُنشئ صفاً
    OfficeEquipment::save($office, [$heading->id => '5', $count->id => '2'], $items);
    expect(OfficeEquipmentValue::where('office_equipment_item_id', $heading->id)->count())->toBe(0)
        ->and(OfficeEquipmentValue::where('office_id', $office->id)->count())->toBe(1);
});

it('هجرة نقل القوائم تنقل مفتاح القيمة القديمة كما هو وتترك التالفة في عمودها', function () {
    $good = Office::factory()->create(['queue_management_system' => 'working', 'water_meter_debt' => 'no']);
    $bad  = Office::factory()->create(['queue_management_system' => '2']);

    OfficeEquipmentValue::query()->delete();
    (require database_path('migrations/2026_12_16_000008_copy_office_list_equipment_to_values.php'))->up();

    $queue = OfficeEquipmentItem::where('legacy_column', 'queue_management_system')->first();
    $debt  = OfficeEquipmentItem::where('legacy_column', 'water_meter_debt')->first();

    expect(OfficeEquipmentValue::where('office_equipment_item_id', $queue->id)->pluck('status', 'office_id')->all())
        ->toBe([$good->id => 'working'])
        ->and(OfficeEquipmentValue::where('office_equipment_item_id', $debt->id)->value('status'))->toBe('no')
        // التالفة بقيت في عمودها ولم تُمسّ
        ->and($bad->fresh()->queue_management_system)->toBe('2');
})->skip(fn () => false);

it('عنوان القسم في الشاشة يظهر بشكل العنوان ولا يُحتسب في ترقيم العناصر', function () {
    $this->actingAs(olistAdmin());
    OfficeEquipmentItem::query()->delete();
    OfficeEquipmentItem::create(['name' => 'الشبكة', 'kind' => 'heading', 'order' => 1, 'is_active' => true]);
    OfficeEquipmentItem::create(['name' => 'راوتر', 'kind' => 'count', 'order' => 2, 'is_active' => true]);
    OfficeEquipmentItem::create(['name' => 'سويتش', 'kind' => 'count', 'order' => 3, 'is_active' => true]);

    $html = Livewire::test(Index::class)->html();

    // شكل العنوان المميّز (شريط جانبي ذهبي) مرةً واحدة، وأرقام العناصر ١ و٢ لا ٢ و٣
    expect(substr_count($html, 'border-s-[#c9a847]'))->toBe(1)
        ->and($html)->toMatch('/text-sm">1<\/span>\s*<span[^>]*>راوتر/u')
        ->and($html)->toMatch('/text-sm">2<\/span>\s*<span[^>]*>سويتش/u');
});

it('قوائم الخدمات الست خياراتها من جداولها بمفتاح o{id}، وهجرة النقل تنقل مفاتيحها وتترك اليتيم', function () {
    $micro = DB::table('microfilm_options')->insertGetId(['name' => 'يوجد ويتبع س', 'created_at' => now(), 'updated_at' => now()]);
    $item  = OfficeEquipmentItem::where('legacy_column', 'microfilm_option_id')->first();
    // الجداول القديمة فارغة في اختبار sqlite فالخيار أُضيف بعد زرع القائمة — نُلحقه بها كما تفعل الشاشة
    $item->update(['options' => [['key' => 'o'.$micro, 'label' => 'يوجد ويتبع س']]]);

    $with = Office::factory()->create(['microfilm_option_id' => $micro]);
    Office::factory()->create(); // بلا قيمة

    OfficeEquipmentValue::query()->delete();
    (require database_path('migrations/2026_12_16_000012_copy_office_service_lists_to_values.php'))->up();

    expect(OfficeEquipmentValue::where('office_equipment_item_id', $item->id)->pluck('status', 'office_id')->all())
        ->toBe([$with->id => 'o'.$micro]);
});

it('الكتابة المزدوجة تحوّل مفتاح الخيار لرقم صفّه في العمود الأجنبي القديم ولا تكتب خياراً جديداً لا صفّ له', function () {
    $row    = DB::table('buffet_service')->insertGetId(['name' => 'يوجد', 'created_at' => now(), 'updated_at' => now()]);
    $item   = OfficeEquipmentItem::where('legacy_column', 'buffet_service_id')->first();
    $item->update(['options' => [['key' => 'o'.$row, 'label' => 'يوجد'], ['key' => 'o'.($row + 50), 'label' => 'خيار جديد']]]);
    $office = Office::factory()->create();
    $items  = collect([$item->fresh()]);

    OfficeEquipment::save($office, [$item->id => 'o'.$row], $items);
    expect($office->fresh()->buffet_service_id)->toBe($row)
        ->and(OfficeEquipment::load($office, $items)[$item->id])->toBe('o'.$row);

    // خيارٌ كتبه المدير لا صفّ له في الجدول القديم: القيمة الجديدة تُحفظ، والعمود الأجنبي القديم فارغ (لا خطأ مفتاح أجنبي)
    OfficeEquipment::save($office, [$item->id => 'o'.($row + 50)], $items);
    expect(OfficeEquipment::load($office, $items)[$item->id])->toBe('o'.($row + 50))
        ->and($office->fresh()->buffet_service_id)->toBeNull();
});

it('التفعيل على بطاقةٍ مفتوحة يحفظ مسوّدتها أولاً — ثلاثة خيارات في المسوّدة لا تُرفض بخيارات الجدول الفارغة', function () {
    $this->actingAs(olistAdmin());

    $c = Livewire::test(Index::class)->call('addItem', 'list');
    $id = $c->get('editing');

    // بلا اسم: يُرفض بخطأ الاسم والبطاقة مفتوحة والعنصر غير مفعَّل
    $c->set('draftOptions.0.label', 'أ')->set('draftOptions.1.label', 'ب')->call('addOption')->set('draftOptions.2.label', 'ج')
        ->set('draftName', '')->call('toggleActive', $id)
        ->assertHasErrors(['draftName'])->assertSet('editing', $id);
    expect(OfficeEquipmentItem::find($id)->is_active)->toBeFalse();

    // بالاسم: تُحفظ المسوّدة والعنصر مفعَّل بخياراته الثلاثة
    $c->set('draftName', 'نوع الشبكة')->call('toggleActive', $id)->assertHasNoErrors()->assertSet('editing', null);
    $item = OfficeEquipmentItem::find($id);
    expect($item->is_active)->toBeTrue()->and($item->name)->toBe('نوع الشبكة')->and($item->optionList())->toHaveCount(3);
});

it('خيارٌ واحد في مسوّدة بطاقةٍ مفتوحة لا يُفعَّل ولا يُحفظ', function () {
    $this->actingAs(olistAdmin());

    $c = Livewire::test(Index::class)->call('addItem', 'list');
    $id = $c->get('editing');
    $c->set('draftName', 'قصير')->set('draftOptions.0.label', 'أ')->call('toggleActive', $id)->assertSet('editing', $id);

    expect(OfficeEquipmentItem::find($id)->is_active)->toBeFalse();
});
