<?php

namespace App\Support;

use App\Models\Office;
use App\Models\OfficeEquipmentItem;
use App\Models\OfficeEquipmentValue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * تجهيزات المقر — المصدر الواحد الذي يقرؤه الفورم والعرض (والتقارير) كما في `VehicleEquipment`.
 *
 * ⚠️ المعروض في الفورم والعرض = العناصر المفعَّلة + أي عنصر معطَّل **سُجِّلت له قيمة** على هذا
 *    المقر (وإلا اختفت قيمتها ثم مُحيت بالحفظ).
 * ⚠️ الحالات الثلاث ثابتة المعنى — الفلاتر والمقارنات تعتمد على مفاتيحها.
 * ⚠️ كتابة مزدوجة مؤقتة: العنصر المربوط بعمودٍ قديم (`legacy_column`) يُكتب فيه أيضاً حتى نتأكد من
 *    الأرقام على السيرفر فنحذف الأعمدة القديمة — وتُحذف الكتابة المزدوجة معها.
 */
class OfficeEquipment
{
    public const MAX_COUNT = 65535; // حدّ الأعمدة القديمة smallint فلا تفيض الكتابة المزدوجة

    /** @return array<string,string> مفتاح الحالة ← تسميتها */
    public static function statusOptions(): array
    {
        return [
            'available'     => __('home.option_available'),
            'broken'        => __('home.option_broken'),
            'not_available' => __('home.option_not_available'),
        ];
    }

    /** نصّ قيمة عنصرٍ (حالة أو قائمة) — null = لم تُسجَّل أو خيارٌ غاب. */
    public static function labelOf(OfficeEquipmentItem $item, ?string $value): ?string
    {
        return $value === null || $value === '' ? null : ($item->choiceMap()[$value] ?? null);
    }

    /** العناصر التي لها قيمة — بلا عناوين الأقسام. */
    public static function valued(Collection $items): Collection
    {
        return $items->reject(fn ($i) => $i->kind === OfficeEquipmentItem::KIND_HEADING)->values();
    }

    /** العناصر المعروضة لمقر (أو لمقر جديد بلا قيم). */
    public static function items(?Office $office = null): Collection
    {
        $withValue = $office?->exists
            ? OfficeEquipmentValue::where('office_id', $office->id)->pluck('office_equipment_item_id')->all()
            : [];

        return OfficeEquipmentItem::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $withValue))
            ->ordered()
            ->get();
    }

    /** عناصر العرض لمجموعة مقرات: المفعَّلة + المعطَّلة التي سُجِّلت لأيٍّ منها قيمة. */
    public static function itemsForOffices(Collection $offices): Collection
    {
        $ids = $offices->pluck('id')->all();

        return OfficeEquipmentItem::query()
            ->where(fn ($q) => $q->where('is_active', true)
                ->orWhereHas('values', fn ($v) => $v->whereIn('office_id', $ids)))
            ->ordered()
            ->get();
    }

    /**
     * أقسام العرض والطباعة لمقرٍّ واحد: عنوانٌ ثم عناصره، بترتيب الفورم نفسه.
     * قيمة كل صفّ: نصٌّ جاهز (العدد أو اسم الخيار) أو null = لم تُسجَّل (يضع القالب شرطته أو صفره).
     * ⚠️ العنصر المعطَّل لا يظهر إلا لمن سُجِّلت له قيمة، والعنوان بلا عناصر تحته يسقط.
     * `$all` = كل العناصر بلا تصفية (للجداول المتعددة المقرات: أعمدتها ثابتة لكل المقرات فيظهر غير المسجَّل شرطةً).
     * ⚠️ يقرأ `equipmentValues` — حمِّلها بـ`with()` حين يُعرض أكثر من مقر (وإلا استعلامٌ لكل مقر).
     *
     * @return array<int,array{title:?string,rows:array<int,array{label:string,value:?string,count:bool}>}>
     */
    public static function sections(Office $office, Collection $items, bool $all = false): array
    {
        $values   = $office->equipmentValues->keyBy('office_equipment_item_id');
        $sections = [['title' => null, 'rows' => []]];

        foreach ($items as $item) {
            if ($item->kind === OfficeEquipmentItem::KIND_HEADING) {
                $sections[] = ['title' => $item->name, 'rows' => []];

                continue;
            }

            $row = $values->get($item->id);
            if (! $all && ! $item->is_active && ! $row) {
                continue;
            }

            $isCount = $item->kind === OfficeEquipmentItem::KIND_COUNT;
            $sections[count($sections) - 1]['rows'][] = [
                'label' => $item->name,
                'count' => $isCount,
                'value' => $isCount
                    ? ($row?->count === null ? null : (string) $row->count)
                    : self::labelOf($item, $row?->status),
            ];
        }

        return array_values(array_filter($sections, fn ($s) => $s['rows'] !== []));
    }

    /**
     * يقسم الأقسام إلى أعمدةٍ لا يزيد صفّها عن `$perColumn` (عنوان القسم على أول عمودٍ له) —
     * للجدول المطبوع المتعدد المقرات حتى لا يطول عمودٌ واحد.
     *
     * @return array<int,array{title:?string,rows:array}>
     */
    public static function columnize(array $sections, int $perColumn = 9): array
    {
        $columns = [];
        foreach ($sections as $section) {
            foreach (array_chunk($section['rows'], $perColumn) as $i => $rows) {
                $columns[] = ['title' => $i === 0 ? $section['title'] : null, 'rows' => $rows];
            }
        }

        return $columns;
    }

    /** عناصر العدد التي تدخل التقارير: المفعَّلة + المعطَّلة التي سُجِّلت لها قيم. [id ← الاسم] */
    public static function countColumns(): array
    {
        return OfficeEquipmentItem::query()
            ->where('kind', OfficeEquipmentItem::KIND_COUNT)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('values'))
            ->ordered()
            ->pluck('name', 'id')
            ->all();
    }

    /** عناصر الحالة والقائمة التي تدخل التقارير فلاتر وأعمدة. [معرّف ← الاسم] */
    public static function reportChoiceItems(): array
    {
        return OfficeEquipmentItem::query()
            ->whereIn('kind', [OfficeEquipmentItem::KIND_STATUS, OfficeEquipmentItem::KIND_LIST])
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('values'))
            ->ordered()
            ->pluck('name', 'id')
            ->all();
    }

    /** قيد استعلام: المقرات التي حالة/قائمة العنصر `$itemId` عندها ضمن `$statuses`. */
    public static function whereItemStatus($query, int $itemId, array $statuses): void
    {
        $query->whereHas('equipmentValues', fn ($v) => $v
            ->where('office_equipment_item_id', $itemId)
            ->whereIn('status', $statuses));
    }

    /**
     * عناصر الحالة والقائمة مجمَّعة تحت عناوين أقسامها — لمنتقي فلاتر التقرير والقائمة.
     *
     * @return array<int,array{title:?string,items:array<int,string>}>
     */
    public static function filterSections(): array
    {
        $choice   = self::reportChoiceItems();
        $sections = [['title' => null, 'items' => []]];

        $all = OfficeEquipmentItem::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('values'))
            ->ordered()
            ->get(['id', 'name', 'kind']);

        foreach ($all as $item) {
            if ($item->kind === OfficeEquipmentItem::KIND_HEADING) {
                $sections[] = ['title' => $item->name, 'items' => []];
            } elseif (isset($choice[$item->id])) {
                $sections[count($sections) - 1]['items'][$item->id] = $item->name;
            }
        }

        return array_values(array_filter($sections, fn ($sec) => $sec['items'] !== []));
    }
    /** خيارات فلتر كل عنصر [معرّف ← [مفتاح ← اسم]]. */
    public static function reportChoices(): array
    {
        return OfficeEquipmentItem::query()->whereKey(array_keys(self::reportChoiceItems()))->get()
            ->mapWithKeys(fn ($i) => [$i->id => $i->choiceMap()])->all();
    }

    /** قواعد التحقق لقيم الفورم (مفتاحها `equipment.{id}`). */
    public static function rules(Collection $items): array
    {
        $rules = [];
        foreach (self::valued($items) as $item) {
            $rules['equipment.'.$item->id] = $item->kind === OfficeEquipmentItem::KIND_COUNT
                ? ['nullable', 'integer', 'min:0', 'max:'.self::MAX_COUNT]
                : ['nullable', Rule::in(array_keys($item->choiceMap()))];
        }

        return $rules;
    }

    /** @return array<int,string> معرّف العنصر ← القيمة نصاً ('' = لم يُسجَّل) */
    public static function load(Office $office, Collection $items): array
    {
        $values = OfficeEquipmentValue::where('office_id', $office->id)->get()->keyBy('office_equipment_item_id');

        return self::valued($items)->mapWithKeys(function ($item) use ($values) {
            $row = $values->get($item->id);

            return [$item->id => $item->kind === OfficeEquipmentItem::KIND_COUNT
                ? (string) ($row?->count ?? '')
                : (string) ($row?->status ?? '')];
        })->all();
    }

    /** العمود الأجنبي القديم ← جدول خياراته (الكتابة المزدوجة لقوائم الخدمات الست). */
    private const FK_TABLES = [
        'microfilm_option_id'              => 'microfilm_options',
        'disabilities_access_id'           => 'disabilities_access',
        'fire_safety_id'                   => 'fire_safety',
        'document_photocopying_service_id' => 'documents_photocopying_service',
        'buffet_service_id'                => 'buffet_service',
        'cleanliness_contract_id'          => 'cleanliness_contracts',
    ];

    /**
     * قيمة العمود القديم: عمودٌ أجنبي يأخذ رقم صفّه من مفتاح الخيار (`o12` ← 12)، وغيره القيمة نفسها.
     * ⚠️ خيارٌ جديد كتبه المدير في «إدارة النظام» لا صفّ له في الجدول القديم فلا يُكتب في العمود الأجنبي
     *    (قيدُ المفتاح الأجنبي يرفضه) — يُترك فارغاً حتى تُحذف الأعمدة القديمة.
     */
    private static function legacyValue(string $column, int|string|null $value): int|string|null
    {
        $table = self::FK_TABLES[$column] ?? null;

        if ($table === null || $value === null) {
            return $value;
        }

        $id = substr((string) $value, 1);

        return ctype_digit($id) && DB::table($table)->where('id', (int) $id)->exists() ? (int) $id : null;
    }

    /** القيمة الفارغة تحذف الصفّ (NULL = لم يُسجَّل لا صفر). العناصر خارج `$items` لا تُمسّ. */
    public static function save(Office $office, array $input, Collection $items): void
    {
        $legacy = [];

        foreach (self::valued($items) as $item) {
            $raw     = trim((string) ($input[$item->id] ?? ''));
            $isCount = $item->kind === OfficeEquipmentItem::KIND_COUNT;
            $value   = $raw === '' ? null : ($isCount ? (int) $raw : $raw);

            if ($value === null) {
                OfficeEquipmentValue::where('office_id', $office->id)
                    ->where('office_equipment_item_id', $item->id)->delete();
            } else {
                OfficeEquipmentValue::updateOrCreate(
                    ['office_id' => $office->id, 'office_equipment_item_id' => $item->id],
                    ['count' => $isCount ? $value : null, 'status' => $isCount ? null : $value],
                );
            }

            if ($item->legacy_column) {
                $legacy[$item->legacy_column] = self::legacyValue($item->legacy_column, $value);
            }
        }

        if ($legacy) {
            $office->update($legacy);
        }
    }
}
