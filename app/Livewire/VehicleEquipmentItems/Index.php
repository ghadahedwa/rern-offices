<?php

namespace App\Livewire\VehicleEquipmentItems;

use App\Models\VehicleEquipmentItem;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * عناصر تجهيزات السيارات — صفحة واحدة بنمط منشئ الاستبيانات (offices.settings):
 * كارت لكل عنصر بترتيب ظهوره في تاب «التجهيزات»؛ الأسهم ↑↓ للترتيب، والضغط على الكارت يفتحه للتعديل
 * («تم» / «إلغاء»)، و«+ إضافة» تُنشئ عنصراً وتفتحه للكتابة. الترتيب والنوع والتفعيل **تُحفظ فوراً**.
 *
 * ⚠️ العنصر الذي سُجِّلت له قيم لا يُحذف ولا يتغيّر نوعه (يُعطَّل بدل ذلك) — في الإجراء لا في القالب،
 *    فالنداء يصل من المتصفح بمعرّف تختاره الصفحة لا نحن.
 * ⚠️ العنصر الجديد يُنشأ **معطَّلاً** حتى يُضغط «تم» — فلا يظهر عنصرٌ بلا اسم حقيقي في فورم أي سيارة،
 *    و«إلغاء» عليه يحذفه (كإلغاء سؤالٍ أُضيف لتوّه في الاستبيان).
 */
#[Layout('layouts.app')]
#[Title('عناصر تجهيزات السيارات')]
class Index extends Component
{
    #[Locked]
    public ?int $editing = null;

    #[Locked]
    public bool $editingIsNew = false;

    public string $draftName = '';

    public bool $showDelete = false;
    public ?int $deletingId = null;
    public string $deletingLabel = '';
    public string $deletingWarning = '';

    public function mount(): void
    {
        $this->guard();
    }

    private function guard(): void
    {
        abort_unless(Auth::user()?->can('offices.settings'), 403);
    }

    // ── فتح العنصر وإغلاقه ──

    public function edit(int $id): void
    {
        $this->guard();

        $item = VehicleEquipmentItem::findOrFail($id);

        // فتح عنصرٍ آخر دون «تم» = إلغاء المفتوح (عنصرٌ جديد لم يُسمَّ يُحذف)
        if ($this->editing !== $item->id) {
            $this->discardNewIfAny();
        }

        $this->editing      = $item->id;
        $this->editingIsNew = false;
        $this->draftName    = $item->name;
        $this->resetValidation();
    }

    public function cancelEditing(): void
    {
        $this->guard();
        $this->discardNewIfAny();
        $this->closeEditing();
    }

    public function doneEditing(): void
    {
        $this->guard();

        if ($this->editing === null) {
            return;
        }

        $item = VehicleEquipmentItem::findOrFail($this->editing);
        $name = trim($this->draftName);

        $this->validate(
            ['draftName' => ['required', 'string', 'max:255', Rule::unique('vehicle_equipment_items', 'name')->ignore($item->id)]],
            [],
            ['draftName' => __('home.name')],
        );

        $wasNew = $this->editingIsNew;
        $item->update(['name' => $name] + ($wasNew ? ['is_active' => true] : []));

        $this->closeEditing();
        Flux::toast(variant: 'success', text: __($wasNew ? 'home.ve_created' : 'home.ve_updated'));
    }

    /** عنصرٌ أُضيف لتوّه ولم يُسمَّ يُحذف عند الإلغاء — لا قيم عليه فالحذف آمن. */
    private function discardNewIfAny(): void
    {
        if ($this->editingIsNew && $this->editing !== null) {
            $item = VehicleEquipmentItem::find($this->editing);
            if ($item && ! $item->isInUse()) {
                $item->delete();
            }
        }
    }

    private function closeEditing(): void
    {
        $this->reset('editing', 'editingIsNew', 'draftName');
        $this->resetValidation();
    }

    // ── النوع والتفعيل (يُحفظان فوراً) ──

    public function setKind(int $id, string $kind): void
    {
        $this->guard();

        $item = VehicleEquipmentItem::findOrFail($id);

        if (! in_array($kind, VehicleEquipmentItem::KINDS, true) || $item->kind === $kind) {
            return;
        }

        // ⚠️ عددٌ محفوظ لا يصير حالةً — الحارس هنا لا في القالب
        if ($item->isInUse()) {
            Flux::toast(variant: 'danger', text: __('home.ve_kind_locked'));

            return;
        }

        $item->update(['kind' => $kind]);
    }

    public function toggleActive(int $id): void
    {
        $this->guard();

        $item = VehicleEquipmentItem::findOrFail($id);
        $item->update(['is_active' => ! $item->is_active]);
    }

    // ── الترتيب ──

    /** يعيد ترقيم الترتيب ١…ن بلا فجوات أو تكرار (الأرقام القديمة قد تتكرر)، ويرجع العناصر مرتّبةً. */
    private function normalizeOrders()
    {
        $items = VehicleEquipmentItem::query()->ordered()->get();

        foreach ($items->values() as $i => $item) {
            if ($item->order !== $i + 1) {
                $item->update(['order' => $i + 1]);
            }
        }

        return $items->values();
    }

    public function move(int $id, int $direction): void
    {
        $this->guard();

        $items  = $this->normalizeOrders();
        $index  = $items->search(fn ($i) => $i->id === $id);
        $target = $index === false ? null : $index + ($direction < 0 ? -1 : 1);

        if ($target === null || $target < 0 || $target >= $items->count()) {
            return;
        }

        $a = $items[$index];
        $b = $items[$target];
        [$orderA, $orderB] = [$a->order, $b->order];
        $a->update(['order' => $orderB]);
        $b->update(['order' => $orderA]);
    }

    // ── الإضافة ──

    public function addItem(string $kind): void
    {
        $this->guard();

        abort_unless(in_array($kind, VehicleEquipmentItem::KINDS, true), 422);

        // «+ إضافة» لا تُلغي ما هو مفتوح لعنصرٍ قائم (كإضافة سؤال)، لكنها تستبدل عنصراً جديداً لم يُسمَّ
        $this->discardNewIfAny();

        $base = __('home.ve_new_default');
        $name = $base;
        for ($n = 2; VehicleEquipmentItem::where('name', $name)->exists(); $n++) {
            $name = $base.' '.$n;
        }

        $item = VehicleEquipmentItem::create([
            'name'      => $name,
            'kind'      => $kind,
            'order'     => (int) VehicleEquipmentItem::max('order') + 1, // آخر القائمة
            'is_active' => false,                                         // حتى «تم»
        ]);

        $this->editing      = $item->id;
        $this->editingIsNew = true;
        $this->draftName    = '';
        $this->resetValidation();
    }

    // ── الحذف ──

    public function askDelete(int $id): void
    {
        $this->guard();

        $item = VehicleEquipmentItem::findOrFail($id);

        $this->deletingId      = $item->id;
        $this->deletingLabel   = $item->name;
        $this->deletingWarning = __('home.ve_delete_warning');
        $this->showDelete      = true;
    }

    public function deleteRow(): void
    {
        $this->guard();

        // ⚠️ النداء يصل في طلب مستقل — فلا يُنفَّذ إجراءٌ لم يُطلب تأكيده
        if (! $this->showDelete || ! $this->deletingId) {
            return;
        }

        $item = VehicleEquipmentItem::findOrFail($this->deletingId);

        if ($item->isInUse()) {
            $this->closeDelete();
            Flux::toast(variant: 'danger', text: __('home.ve_in_use'));

            return;
        }

        $item->delete();

        if ($this->editing === $this->deletingId) {
            $this->closeEditing();
        }

        $this->closeDelete();
        Flux::toast(variant: 'success', text: __('home.ve_deleted'));
    }

    private function closeDelete(): void
    {
        $this->reset('deletingId', 'deletingLabel', 'deletingWarning', 'showDelete');
    }

    public function render()
    {
        return view('livewire.vehicle-equipment-items.index', [
            'items' => VehicleEquipmentItem::query()->withCount('values')->ordered()->get(),
        ]);
    }
}
