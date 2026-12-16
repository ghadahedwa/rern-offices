<?php

namespace App\Support;

use App\Models\Vehicle;
use App\Models\VehicleEquipmentItem;
use App\Models\VehicleEquipmentValue;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * تجهيزات السيارة — المصدر الواحد الذي يقرؤه الفورم والعرض (والتقارير).
 *
 * ⚠️ المعروض في الفورم والعرض = العناصر المفعَّلة + أي عنصر معطَّل **سُجِّلت له قيمة** على هذه
 *    السيارة (وإلا اختفت قيمتها ثم مُحيت بالحفظ).
 * ⚠️ الحالات الثلاث ثابتة المعنى (قرار 2026-12-16) — الفلاتر والمقارنات تعتمد على مفاتيحها.
 * ⚠️ كتابة مزدوجة مؤقتة: العنصر المربوط بعمودٍ قديم (`legacy_column`) يُكتب فيه أيضاً حتى نتأكد من
 *    الأرقام على السيرفر فنحذف الأعمدة القديمة — وتُحذف الكتابة المزدوجة معها.
 */
class VehicleEquipment
{
    public const MAX_COUNT = 65535; // حدّ العمود القديم smallint فلا تفيض الكتابة المزدوجة

    /** @return array<string,string> مفتاح الحالة ← تسميتها */
    public static function statusOptions(): array
    {
        return [
            'available'     => __('home.option_available'),
            'broken'        => __('home.option_broken'),
            'not_available' => __('home.option_not_available'),
        ];
    }

    public static function statusLabel(?string $status): ?string
    {
        return self::statusOptions()[$status] ?? null;
    }

    /** نصّ قيمة عنصرٍ (حالة أو قائمة) — null = لم تُسجَّل أو خيارٌ غاب. */
    public static function labelOf(VehicleEquipmentItem $item, ?string $value): ?string
    {
        return $value === null || $value === '' ? null : ($item->choiceMap()[$value] ?? null);
    }

    /** العناصر المعروضة لسيارة (أو لسيارة جديدة بلا قيم). */
    public static function items(?Vehicle $vehicle = null): Collection
    {
        $withValue = $vehicle?->exists
            ? VehicleEquipmentValue::where('vehicle_id', $vehicle->id)->pluck('vehicle_equipment_item_id')->all()
            : [];

        return VehicleEquipmentItem::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $withValue))
            ->ordered()
            ->get();
    }

    /** عناصر العدد التي تدخل التقارير: المفعَّلة + المعطَّلة التي سُجِّلت لها قيم. [id ← الاسم] */
    public static function countColumns(): array
    {
        return VehicleEquipmentItem::query()
            ->where('kind', VehicleEquipmentItem::KIND_COUNT)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('values'))
            ->ordered()
            ->pluck('name', 'id')
            ->all();
    }

    /** حالة عنصرٍ مربوط بمفتاحٍ ثابت (`legacy_column`) على سيارة — null = لم تُسجَّل. */
    public static function statusOf(Vehicle $vehicle, string $key): ?string
    {
        $vehicle->loadMissing('equipmentValues.item');

        return $vehicle->equipmentValues
            ->first(fn ($v) => $v->item?->legacy_column === $key)?->status;
    }

    /** مفاتيح العناصر القديمة الثلاثة — لها أعمدة وفلاتر ثابتة في التقرير المخصص قبل القائمة. */
    public const LEGACY_STATUS_KEYS = ['mobility_bag', 'generator_status', 'surveillance_cameras'];

    /**
     * عناصر الحالة التي يولّد لها التقرير المخصص عموداً وفلتراً من القائمة (غير الثلاثة القديمة):
     * المفعَّلة + المعطَّلة التي سُجِّلت لها قيم. [معرّف ← الاسم]
     */
    public static function reportStatusItems(): array
    {
        return VehicleEquipmentItem::query()
            ->whereIn('kind', [VehicleEquipmentItem::KIND_STATUS, VehicleEquipmentItem::KIND_LIST])
            ->where(fn ($q) => $q->whereNull('legacy_column')->orWhereNotIn('legacy_column', self::LEGACY_STATUS_KEYS))
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('values'))
            ->ordered()
            ->pluck('name', 'id')
            ->all();
    }

    /** خيارات فلتر كل عنصر في التقارير [معرّف ← [مفتاح ← اسم]] — القائمة بخياراتها والحالة بالثلاث. */
    public static function reportChoices(): array
    {
        return VehicleEquipmentItem::query()->whereKey(array_keys(self::reportStatusItems()))->get()
            ->mapWithKeys(fn ($i) => [$i->id => $i->choiceMap()])->all();
    }

    /** حالة عنصرٍ بمعرّفه على سيارة — null = لم تُسجَّل. */
    public static function statusOfItem(Vehicle $vehicle, int $itemId): ?string
    {
        $vehicle->loadMissing('equipmentValues');

        return $vehicle->equipmentValues->firstWhere('vehicle_equipment_item_id', $itemId)?->status;
    }

    /** قيد استعلام: السيارات التي حالة العنصر `$itemId` عندها ضمن `$statuses`. */
    public static function whereItemStatus($query, int $itemId, array $statuses): void
    {
        $query->whereHas('equipmentValues', fn ($v) => $v
            ->where('vehicle_equipment_item_id', $itemId)
            ->whereIn('status', $statuses));
    }

    /** قيد استعلام: السيارات التي حالة عنصر `$key` عندها ضمن `$statuses`. */
    public static function whereStatus($query, string $key, array|string $statuses): void
    {
        $query->whereHas('equipmentValues', fn ($v) => $v
            ->whereIn('status', (array) $statuses)
            ->whereHas('item', fn ($i) => $i->where('legacy_column', $key)));
    }

    /** العناصر التي لها قيمة — بلا عناوين الأقسام. */
    public static function valued(Collection $items): Collection
    {
        return $items->reject(fn ($i) => $i->kind === VehicleEquipmentItem::KIND_HEADING)->values();
    }

    /** قواعد التحقق لقيم الفورم (مفتاحها `equipment.{id}`). */
    public static function rules(Collection $items): array
    {
        $rules = [];
        foreach (self::valued($items) as $item) {
            $rules['equipment.'.$item->id] = $item->kind === VehicleEquipmentItem::KIND_COUNT
                ? ['nullable', 'integer', 'min:0', 'max:'.self::MAX_COUNT]
                : ['nullable', Rule::in(array_keys($item->choiceMap()))];
        }

        return $rules;
    }

    /** @return array<int,string> معرّف العنصر ← القيمة نصاً ('' = لم يُسجَّل) */
    public static function load(Vehicle $vehicle, Collection $items): array
    {
        $values = $vehicle->equipmentValues()->get()->keyBy('vehicle_equipment_item_id');

        return self::valued($items)->mapWithKeys(function ($item) use ($values) {
            $row = $values->get($item->id);

            return [$item->id => $item->kind === VehicleEquipmentItem::KIND_COUNT
                ? (string) ($row?->count ?? '')
                : (string) ($row?->status ?? '')];
        })->all();
    }

    /** القيمة الفارغة تحذف الصفّ (NULL = لم يُسجَّل لا صفر). العناصر خارج `$items` لا تُمسّ. */
    public static function save(Vehicle $vehicle, array $input, Collection $items): void
    {
        $legacy = [];

        foreach (self::valued($items) as $item) {
            $raw     = trim((string) ($input[$item->id] ?? ''));
            $isCount = $item->kind === VehicleEquipmentItem::KIND_COUNT;
            $value   = $raw === '' ? null : ($isCount ? (int) $raw : $raw);

            if ($value === null) {
                VehicleEquipmentValue::where('vehicle_id', $vehicle->id)
                    ->where('vehicle_equipment_item_id', $item->id)->delete();
            } else {
                VehicleEquipmentValue::updateOrCreate(
                    ['vehicle_id' => $vehicle->id, 'vehicle_equipment_item_id' => $item->id],
                    ['count' => $isCount ? $value : null, 'status' => $isCount ? null : $value],
                );
            }

            if ($item->legacy_column) {
                $legacy[$item->legacy_column] = $value;
            }
        }

        if ($legacy) {
            $vehicle->update($legacy);
        }
    }
}
