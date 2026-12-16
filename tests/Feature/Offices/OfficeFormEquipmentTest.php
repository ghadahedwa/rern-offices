<?php

use App\Livewire\Offices\Create;
use App\Livewire\OfficeEquipmentItems\Index;
use App\Models\Governorate;
use App\Models\MicrofilmOption;
use App\Models\Office;
use App\Models\OfficeEquipmentItem;
use App\Models\OfficeEquipmentValue;
use App\Models\OfficeType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * خطوة «الخدمات والتجهيزات» في فورم المقر تُبنى من «عناصر تجهيزات المقرات» (إدارة النظام)
 * لا من أعمدة وخصائص مكتوبة يدوياً — وزرّ «معاينة الفورم» يرسم القطعة نفسها.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->actingAs($admin);

    $this->office = Office::factory()->create([
        'governorate_id' => Governorate::factory()->create()->id,
        'type_id'        => OfficeType::factory()->create()->id,
    ]);
});

function formItem(string $legacyColumn): OfficeEquipmentItem
{
    return OfficeEquipmentItem::where('legacy_column', $legacyColumn)->firstOrFail();
}

it('تعرض الخطوة عناصر الجدول بعناوينها ومنها عنصرٌ جديد بلا عمود قديم', function () {
    OfficeEquipmentItem::create(['name' => 'جهاز لوحي خاص', 'kind' => 'count', 'order' => 90, 'is_active' => true]);

    Livewire::test(Create::class, ['office' => $this->office])
        ->call('goToStep', Create::STEP_SERVICES)
        ->assertSee('جهاز لوحي خاص')
        ->assertSee(formItem('computers_count')->name)
        ->assertSee(OfficeEquipmentItem::where('kind', 'heading')->orderBy('order')->value('name'));
});

it('يحفظ قيمة العنصر الجديد في جدول القيم وقيم العناصر القديمة في أعمدتها أيضاً', function () {
    $new = OfficeEquipmentItem::create(['name' => 'جهاز لوحي خاص', 'kind' => 'count', 'order' => 90, 'is_active' => true]);
    $pc  = formItem('computers_count');
    $q   = formItem('queue_management_system');

    Livewire::test(Create::class, ['office' => $this->office])
        ->call('goToStep', Create::STEP_SERVICES)
        ->set('equipment.'.$new->id, '4')
        ->set('equipment.'.$pc->id, '7')
        ->set('equipment.'.$q->id, 'working')
        ->call('nextStep')
        ->assertHasNoErrors();

    expect(OfficeEquipmentValue::where('office_id', $this->office->id)->where('office_equipment_item_id', $new->id)->value('count'))->toBe(4)
        ->and($this->office->fresh()->computers_count)->toBe(7)
        ->and($this->office->fresh()->queue_management_system)->toBe('working');
});

it('تُحفظ قائمة الخدمات بمفتاح خيارها وتُكتب في العمود الأجنبي القديم', function () {
    $opt  = MicrofilmOption::create(['name' => 'يوجد']);
    $item = formItem('microfilm_option_id');
    // خيارات القوائم الست تُزرع من الجداول القديمة (فارغة في الاختبار) — فنكتب الخيار كما تفعل الهجرة
    $item->update(['options' => [['key' => 'o'.$opt->id, 'label' => 'يوجد'], ['key' => 'o99', 'label' => 'لا يوجد']]]);

    Livewire::test(Create::class, ['office' => $this->office])
        ->call('goToStep', Create::STEP_SERVICES)
        ->set('equipment.'.$item->id, 'o'.$opt->id)
        ->call('nextStep')
        ->assertHasNoErrors();

    expect(OfficeEquipmentValue::where('office_id', $this->office->id)->where('office_equipment_item_id', $item->id)->value('status'))->toBe('o'.$opt->id)
        ->and($this->office->fresh()->microfilm_option_id)->toBe($opt->id);
});

it('يحمّل القيم المحفوظة عند فتح المقر للتعديل', function () {
    $pc = formItem('computers_count');
    OfficeEquipmentValue::create(['office_id' => $this->office->id, 'office_equipment_item_id' => $pc->id, 'count' => 9]);

    Livewire::test(Create::class, ['office' => $this->office])
        ->assertSet('equipment.'.$pc->id, '9');
});

it('يرفض خياراً ليس من خيارات العنصر ومعرّفاً مدسوساً لا يُحفظ', function () {
    $item = formItem('microfilm_option_id');

    Livewire::test(Create::class, ['office' => $this->office])
        ->call('goToStep', Create::STEP_SERVICES)
        ->set('equipment.'.$item->id, 'o999999')
        ->set('equipment.987654', '5')
        ->call('nextStep')
        ->assertHasErrors(['equipment.'.$item->id]);

    expect(OfficeEquipmentValue::where('office_id', $this->office->id)->count())->toBe(0);
});

it('العنصر المعطَّل يظهر لمن له قيمة عليه وحده', function () {
    $pc = formItem('computers_count');
    $pc->update(['is_active' => false]);

    Livewire::test(Create::class, ['office' => $this->office])
        ->call('goToStep', Create::STEP_SERVICES)
        ->assertDontSee($pc->name);

    OfficeEquipmentValue::create(['office_id' => $this->office->id, 'office_equipment_item_id' => $pc->id, 'count' => 3]);

    Livewire::test(Create::class, ['office' => $this->office])
        ->call('goToStep', Create::STEP_SERVICES)
        ->assertSee($pc->name);
});

it('زرّ المعاينة يرسم عناصر الفورم المفعَّلة قراءةً فقط ويُغلق', function () {
    $off = OfficeEquipmentItem::create(['name' => 'عنصر موقوف', 'kind' => 'count', 'order' => 91, 'is_active' => false]);

    $c = Livewire::test(Index::class);
    $c->assertDontSee(__('home.oe_preview_title'));
    $c->call('openPreview');
    $c->assertSee(__('home.oe_preview_title'));
    $c->assertDontSeeHtml('wire:model="equipment.');
    // الموقوف في قائمة الإدارة وليس في المعاينة (مفتاح القطعة equipment-ID)
    $c->assertDontSeeHtml('wire:key="equipment-'.$off->id.'"');
    $c->assertSeeHtml('wire:key="equipment-'.formItem('computers_count')->id.'"');
    $c->call('closePreview');
    $c->assertDontSee(__('home.oe_preview_title'));
});
