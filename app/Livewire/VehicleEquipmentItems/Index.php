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

    /** خيارات عنصر «قائمة» المفتوح: [{key,label}] — المفتاح من الجدول ويُفحص عند الحفظ (يصل من المتصفح). */
    public array $draftOptions = [];

    /** معاينة تاب «التجهيزات» كما يراه المفتش — قراءة فقط */
    public bool $showPreview = false;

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
        $this->draftOptions = $this->optionsForEditor($item);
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

        $options = $item->kind === VehicleEquipmentItem::KIND_LIST ? $this->validatedOptions($item) : null;

        if ($item->kind === VehicleEquipmentItem::KIND_LIST && $options === null) {
            return; // الخطأ على draftOptions والكارت يبقى مفتوحاً
        }

        $wasNew = $this->editingIsNew;
        $item->update(['name' => $name] + ($options !== null ? ['options' => $options] : []) + ($wasNew ? ['is_active' => true] : []));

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
        $this->reset('editing', 'editingIsNew', 'draftName', 'draftOptions');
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

        if ($kind === VehicleEquipmentItem::KIND_LIST && $this->editing === $item->id) {
            $this->draftOptions = $this->optionsForEditor($item->fresh());
        }
    }

    public function toggleActive(int $id): void
    {
        $this->guard();

        $item = VehicleEquipmentItem::findOrFail($id);

        // بطاقةٌ مفتوحة: خياراتها وتسميتها في المسوّدة لا في الجدول — تُحفظ أولاً (كزرّ «تم») ثم يُفحص التفعيل
        // ⚠️ بدونه قرأ الفحص خيارات الجدول الفارغة فرفض قائمةً كُتبت لها ثلاثة خيارات
        if (! $item->is_active && $this->editing === $item->id) {
            $this->doneEditing();

            if ($this->editing !== null) {
                return; // رفضها التحقق (اسمٌ ناقص أو خيارٌ مكرَّر) والكارت يبقى مفتوحاً بأخطائه
            }

            $item = VehicleEquipmentItem::findOrFail($id);
            if ($item->is_active) {
                return; // عنصرٌ جديد يُفعَّل بحفظه
            }
        }

        // ⚠️ قائمةٌ بلا خيارين على الأقل لا تُفعَّل — يظهر عنصرٌ لا يُختار منه شيء في فورم كل سيارة
        if (! $item->is_active && $item->kind === VehicleEquipmentItem::KIND_LIST && count($item->optionList()) < 2) {
            Flux::toast(variant: 'danger', text: __('home.ve_options_min'));

            return;
        }

        $item->update(['is_active' => ! $item->is_active]);
    }

    // ── خيارات القائمة ──

    private function optionsForEditor(VehicleEquipmentItem $item): array
    {
        $rows = array_map(fn ($o) => ['key' => $o['key'], 'label' => $o['label']], $item->optionList());

        while ($item->kind === VehicleEquipmentItem::KIND_LIST && count($rows) < 2) {
            $rows[] = ['key' => null, 'label' => ''];
        }

        return $rows;
    }

    public function addOption(): void
    {
        $this->guard();

        $this->draftOptions[] = ['key' => null, 'label' => ''];
    }

    public function removeOption(int $index): void
    {
        $this->guard();

        $row = $this->draftOptions[$index] ?? null;
        if (! $row) {
            return;
        }

        // ⚠️ خيارٌ سُجِّل على سيارة لا يُحذف — الحارس هنا لا في القالب (المفتاح يصل من المتصفح فيُقرأ من الجدول)
        if ($this->editing !== null && in_array($row['key'] ?? null, $this->usedOptionKeys($this->editing), true)) {
            Flux::toast(variant: 'danger', text: __('home.ve_option_in_use'));

            return;
        }

        unset($this->draftOptions[$index]);
        $this->draftOptions = array_values($this->draftOptions);
    }

    public function moveOption(int $index, int $direction): void
    {
        $this->guard();

        $target = $index + ($direction < 0 ? -1 : 1);
        if (! isset($this->draftOptions[$index], $this->draftOptions[$target])) {
            return;
        }

        [$this->draftOptions[$index], $this->draftOptions[$target]] = [$this->draftOptions[$target], $this->draftOptions[$index]];
    }

    /** مفاتيح الخيارات المسجَّلة قيمٌ لها على سيارات. */
    private function usedOptionKeys(int $itemId): array
    {
        return \App\Models\VehicleEquipmentValue::where('vehicle_equipment_item_id', $itemId)
            ->whereNotNull('status')->distinct()->pluck('status')->all();
    }

    /**
     * يفحص خيارات الكارت المفتوح ويرجع [{key,label}] للحفظ، أو null بخطأ على `draftOptions`.
     * ⚠️ المفتاح القادم من المتصفح لا يُصدَّق: يُقبل إن كان من مفاتيح العنصر المحفوظة وحدها، وإلا يُولَّد جديدٌ لا يُعاد استعماله.
     */
    private function validatedOptions(VehicleEquipmentItem $item): ?array
    {
        $saved   = collect($item->optionList())->pluck('key')->all();
        $used    = $this->usedOptionKeys($item->id);
        $labels  = [];
        $rows    = [];
        $taken   = [];

        foreach ($this->draftOptions as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            if (mb_strlen($label) > 100 || in_array(mb_strtolower($label), $labels, true)) {
                $this->addError('draftOptions', __('home.ve_option_invalid'));

                return null;
            }
            $labels[] = mb_strtolower($label);

            $key = $row['key'] ?? null;
            $key = is_string($key) && in_array($key, $saved, true) && ! in_array($key, $taken, true) ? $key : null;
            if ($key !== null) {
                $taken[] = $key;
            }
            $rows[] = ['key' => $key, 'label' => $label];
        }

        if (count($rows) < 2) {
            $this->addError('draftOptions', __('home.ve_options_min'));

            return null;
        }

        // خيارٌ مستعمَل غاب من القائمة (حذفٌ مدسوس) — يُرفض الحفظ كله
        if (array_diff(array_intersect($used, $saved), $taken)) {
            $this->addError('draftOptions', __('home.ve_option_in_use'));

            return null;
        }

        // مفتاحٌ جديد = أكبر رقمٍ عرفه العنصر (محفوظاً أو مستعملاً) + ١ — فلا يُعاد مفتاحٌ استُعمل يوماً
        $max = 0;
        foreach (array_merge($saved, $used, $taken) as $k) {
            $max = max($max, (int) substr((string) $k, 1));
        }
        foreach ($rows as &$r) {
            $r['key'] ??= 'o'.(++$max);
        }
        unset($r);

        return $rows;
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
        $this->draftOptions = $this->optionsForEditor($item);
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

    public function openPreview(): void
    {
        $this->guard();
        $this->showPreview = true;
    }

    public function closePreview(): void
    {
        $this->showPreview = false;
    }

    public function render()
    {
        return view('livewire.vehicle-equipment-items.index', [
            'items'        => VehicleEquipmentItem::query()->withCount('values')->ordered()->get(),
            // ما تراه سيارةٌ جديدة: المفعَّل وحده (التاب نفسه يقرأ من VehicleEquipment::items)
            'previewItems' => $this->showPreview ? \App\Support\VehicleEquipment::items() : collect(),
        ]);
    }
}
