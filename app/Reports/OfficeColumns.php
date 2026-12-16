<?php

namespace App\Reports;

use App\Models\Office;

/**
 * كتالوج أعمدة المقرات — مصدر وحيد لتعريف الأعمدة القابلة للتصدير.
 *
 * يستهلكه:
 *   - التقرير الشامل (Excel)  → كل الأعمدة بالترتيب
 *   - التقرير المخصّص (Excel/PDF) → مجموعة فرعية مختارة
 *
 * كل عمود: label · group · filter (مفتاح/مفاتيح الفلتر المقابل) · fixed · excelOnly · value (closure)
 * إضافة حقل جديد = إدخال واحد هنا يشتغل في التقريرين معاً.
 */
class OfficeColumns
{
    private const DASH = '—';

    private const WORKING_DAYS = [
        'full_week' => 'أسبوع كامل', 'one_day' => 'يوم واحد', 'two_days' => 'يومان',
        'three_days' => 'ثلاثة أيام', 'four_days' => 'أربعة أيام', 'five_days' => 'خمسة أيام',
    ];

    /**
     * تعريف كل الأعمدة بالترتيب.
     *
     * @return array<string, array{label:string, group:string, filter:null|string|array, fixed:bool, excelOnly:bool, value:\Closure}>
     */
    public static function all(): array
    {
        $dash = self::DASH;

        return [
            // ── البيانات الأساسية ──
            'name' => [
                'label' => 'اسم المقر', 'group' => 'البيانات الأساسية',
                'filter' => 'officeIds', 'fixed' => true, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->name,
            ],
            'is_vip' => [
                'label' => 'VIP', 'group' => 'البيانات الأساسية',
                'filter' => 'isVip', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->is_vip ? 'نعم' : 'لا',
            ],
            'governorate' => [
                'label' => 'المحافظة', 'group' => 'البيانات الأساسية',
                'filter' => 'governorateIds', 'fixed' => true, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->governorate->name ?? $dash,
            ],
            'head' => [
                'label' => 'رئيس المقر (الاسم والموبيل)', 'group' => 'البيانات الأساسية',
                'filter' => null, 'fixed' => false, 'excelOnly' => false,
                'value' => function (Office $o) use ($dash) {
                    $parts = array_filter([$o->head_name, $o->head_mobile]);

                    return $parts ? implode(' — ', $parts) : $dash;
                },
            ],
            'supervising_counselor' => [
                'label' => 'المستشار المشرف', 'group' => 'البيانات الأساسية',
                'filter' => null, 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->governorate->supervising_counselor ?? $dash,
            ],
            'type' => [
                'label' => 'نوع المقر', 'group' => 'البيانات الأساسية',
                'filter' => 'typeIds', 'fixed' => true, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->officeType->name ?? $dash,
            ],
            'location' => [
                'label' => 'وصف الموقع', 'group' => 'البيانات الأساسية',
                'filter' => 'locationIds', 'fixed' => true, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->locationDescription->name ?? $dash,
            ],
            'established_at' => [
                'label' => 'تاريخ الإنشاء', 'group' => 'البيانات الأساسية',
                'filter' => ['establishedFrom', 'establishedTo'], 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->established_at?->format('Y-m-d') ?? $dash,
            ],
            'opened_at' => [
                'label' => 'تاريخ التشغيل الفعلي', 'group' => 'البيانات الأساسية',
                'filter' => ['openedFrom', 'openedTo'], 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->opened_at?->format('Y-m-d') ?? $dash,
            ],
            'district_court' => [
                'label' => 'المحكمة الابتدائية', 'group' => 'البيانات الأساسية',
                'filter' => 'districtCourt', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->district_court ?: $dash,
            ],
            'address' => [
                'label' => 'العنوان', 'group' => 'البيانات الأساسية',
                'filter' => null, 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->address ?: $dash,
            ],
            'office_area' => [
                'label' => 'المساحة (م²)', 'group' => 'البيانات الأساسية',
                'filter' => null, 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->office_area ?? $dash,
            ],
            'floors_description' => [
                'label' => 'وصف الطوابق', 'group' => 'البيانات الأساسية',
                'filter' => null, 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->floors_description ?: $dash,
            ],
            'contractual_status' => [
                'label' => 'الوضع التعاقدي', 'group' => 'البيانات الأساسية',
                'filter' => 'contractualStatusIds', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->contractualStatus->name ?? $dash,
            ],
            'structural_condition' => [
                'label' => 'الحالة الإنشائية', 'group' => 'البيانات الأساسية',
                'filter' => 'structuralConditionIds', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->structuralCondition->name ?? $dash,
            ],
            'google_maps_link' => [
                // القيمة رابط خام (تُستخدم كـ href/hyperlink target) — العرض الفعلي كرابط قابل للنقر يتم في طبقة العرض (Excel/PDF)
                'label' => 'رابط الخريطة', 'group' => 'البيانات الأساسية',
                'filter' => null, 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->google_maps_link ?: $dash,
            ],
            'visited_at' => [
                'label' => 'آخر زيارة', 'group' => 'البيانات الأساسية',
                'filter' => ['neverVisited', 'notVisitedMonths'], 'fixed' => false, 'excelOnly' => false,
                // من الزيارة الميدانية — كفلتريه (Office::scopeNotFieldVisited)، لا من تقرير المفتش
                'value' => fn (Office $o) => $o->fieldVisit?->visited_on?->format('Y-m-d') ?? 'لم تُزر',
            ],

            // ── أوقات وأنظمة العمل ──
            'work_system' => [
                'label' => 'نظام العمل', 'group' => 'أوقات وأنظمة العمل',
                'filter' => 'workSystemIds', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->workSystem->name ?? $dash,
            ],
            'working_hours' => [
                'label' => 'ساعات العمل', 'group' => 'أوقات وأنظمة العمل',
                'filter' => 'workingHoursIds', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->workingHour->name ?? $dash,
            ],
            'working_days' => [
                'label' => 'أيام العمل', 'group' => 'أوقات وأنظمة العمل',
                'filter' => 'workingDays', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => self::WORKING_DAYS[$o->working_days] ?? $dash,
            ],
            'connection_type' => [
                'label' => 'نوع الاتصال', 'group' => 'أوقات وأنظمة العمل',
                'filter' => 'connectionTypeIds', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->connectionType->name ?? $dash,
            ],
            'mechanization_at' => [
                'label' => 'تاريخ الميكنة', 'group' => 'أوقات وأنظمة العمل',
                'filter' => ['mechanizationFrom', 'mechanizationTo'], 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->mechanization_at?->format('Y-m-d') ?? $dash,
            ],
            'windows_count' => [
                'label' => 'عدد الشبابيك', 'group' => 'أوقات وأنظمة العمل',
                'filter' => null, 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => $o->windows_count ?? $dash,
            ],

            // ── الخدمات والتجهيزات والأجهزة والعدادات: تتولّد من «عناصر تجهيزات المقرات» (إدارة النظام) ──
            ...self::equipmentColumns(),

            // ── التقييم والجودة ──
            'cleanliness_rating' => [
                'label' => 'تقييم النظافة', 'group' => 'التقييم والجودة',
                'filter' => 'cleanlinessRating', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => Office::CLEANLINESS_RATINGS[$o->cleanliness_rating] ?? $dash,
            ],
            'archive_rating' => [
                'label' => 'تقييم الأرشيف', 'group' => 'التقييم والجودة',
                'filter' => 'archiveRating', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => Office::ARCHIVE_RATINGS[$o->archive_rating] ?? $dash,
            ],
            'work_schedule_commitment' => [
                'label' => 'الالتزام بالمواعيد', 'group' => 'التقييم والجودة',
                'filter' => 'scheduleCommitment', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => Office::COMMITMENT_RATINGS[$o->work_schedule_commitment] ?? $dash,
            ],
            'citizen_treatment_commitment' => [
                'label' => 'معاملة المواطنين', 'group' => 'التقييم والجودة',
                'filter' => 'citizenCommitment', 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => Office::COMMITMENT_RATINGS[$o->citizen_treatment_commitment] ?? $dash,
            ],

            // ── الأجهزة المعطلة ──
            'broken_devices' => [
                'label' => 'الأجهزة المعطلة', 'group' => 'الأجهزة المعطلة',
                'filter' => null, 'fixed' => false, 'excelOnly' => false,
                'value' => function (Office $o) use ($dash) {
                    $broken = $o->brokenDevices
                        ->map(fn ($bd) => ($bd->deviceType->name ?? $dash) . ': ' . $bd->count)
                        ->implode('، ');

                    return $broken !== '' ? $broken : 'لا يوجد';
                },
            ],

            // ── ملاحظات المقر (نصوص طويلة → Excel فقط) ──
            'office_needs' => [
                'label' => 'احتياجات المقر', 'group' => 'ملاحظات المقر',
                'filter' => null, 'fixed' => false, 'excelOnly' => true,
                'value' => fn (Office $o) => $o->office_needs ?: $dash,
            ],
            'negatives_and_solutions' => [
                'label' => 'السلبيات والحلول', 'group' => 'ملاحظات المقر',
                'filter' => null, 'fixed' => false, 'excelOnly' => true,
                'value' => fn (Office $o) => $o->negatives_and_solutions ?: $dash,
            ],
            'development_proposals' => [
                'label' => 'مقترحات التطوير', 'group' => 'ملاحظات المقر',
                'filter' => null, 'fixed' => false, 'excelOnly' => true,
                'value' => fn (Office $o) => $o->development_proposals ?: $dash,
            ],
        ];
    }

    /**
     * أعمدة التجهيزات من العناصر: عمودٌ لكل عنصر عدد/حالة/قائمة (المفعَّل أو الذي سُجِّلت له قيم)، وتحت عنوان قسمه.
     * - الحالة والقائمة: مفتاح `eq_{id}` وفلتره `eqs_{id}` (متعدد: يقرؤه `MultiOffice` و`defaultKeysForFilters`).
     * - العدد: بلا فلتر، ومفتاحه عمود المقر القديم إن وُجد (`computers_count`) وإلا `eq_{id}` — فمفاتيح الأعمدة المحفوظة لا تتغيّر.
     * - عمودٌ مجمَّع «الأجهزة التي تعمل» (التقرير المخصّص فقط) من عناصر العدد.
     * ⚠️ تقرأ القيم من `equipmentValues` — حمِّلها بـ`with()` حين تُعرض مقرات كثيرة.
     */
    private static function equipmentColumns(): array
    {
        $dash   = self::DASH;
        $cols   = [];
        $group  = 'الخدمات والتجهيزات';
        $counts = [];

        $items = \App\Models\OfficeEquipmentItem::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('values'))
            ->ordered()
            ->get();

        foreach ($items as $item) {
            if ($item->kind === \App\Models\OfficeEquipmentItem::KIND_HEADING) {
                $group = $item->name;

                continue;
            }

            $id = $item->id;

            if ($item->kind === \App\Models\OfficeEquipmentItem::KIND_COUNT) {
                $key = $item->legacy_column ?: 'eq_'.$id;
                $counts[$id] = $item->name;
                $cols[$key] = [
                    'label' => $item->name, 'group' => $group,
                    'filter' => null, 'fixed' => false, 'excelOnly' => false,
                    'value' => fn (Office $o) => $o->equipmentValues->firstWhere('office_equipment_item_id', $id)?->count ?? 0,
                ];

                continue;
            }

            $cols['eq_'.$id] = [
                'label' => $item->name, 'group' => $group,
                'filter' => 'eqs_'.$id, 'fixed' => false, 'excelOnly' => false,
                'value' => fn (Office $o) => \App\Support\OfficeEquipment::labelOf(
                    $item,
                    $o->equipmentValues->firstWhere('office_equipment_item_id', $id)?->status,
                ) ?? $dash,
            ];
        }

        // عمود مجمّع للتقرير المخصّص فقط (customOnly) — كل الأجهزة الشغالة في خلية واحدة
        $cols['working_devices'] = [
            'label' => 'الأجهزة التي تعمل', 'group' => 'عدد الأجهزة',
            'filter' => null, 'fixed' => false, 'excelOnly' => false, 'customOnly' => true,
            'value' => function (Office $o) use ($counts, $dash) {
                $parts = [];
                foreach ($o->equipmentValues as $row) {
                    if (isset($counts[$row->office_equipment_item_id]) && (int) $row->count > 0) {
                        $parts[$row->office_equipment_item_id] = $counts[$row->office_equipment_item_id].': '.(int) $row->count;
                    }
                }
                // بترتيب العناصر لا ترتيب الإدخال
                $ordered = array_filter(array_map(fn ($id) => $parts[$id] ?? null, array_keys($counts)));

                return $ordered ? implode('، ', $ordered) : $dash;
            },
        ];

        return $cols;
    }

    /** مفاتيح الأعمدة الثابتة (لا يمكن إلغاؤها في التقرير المخصّص) */
    public static function fixedKeys(): array
    {
        return array_keys(array_filter(self::all(), fn ($c) => $c['fixed']));
    }

    /**
     * مجموعة فرعية مرتّبة من الأعمدة حسب ترتيب الكتالوج.
     * $keys = null → كل الأعمدة (التقرير الشامل).
     *
     * @param  array<string>|null  $keys
     * @return array<string, array>
     */
    public static function select(?array $keys): array
    {
        $all = self::all();

        // التقرير الشامل (null) لا يشمل الأعمدة المخصّصة فقط (مثل العمود المجمّع)
        if ($keys === null) {
            return array_filter($all, fn ($def) => empty($def['customOnly']));
        }

        $wanted = array_flip($keys);

        return array_filter(
            $all,
            fn ($key) => isset($wanted[$key]),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * أعمدة التقرير المخصّص الافتراضية (المعلّمة تلقائياً) = الثابتة + المقابلة لفلاتر مُطبَّقة.
     * مرتّبة حسب ترتيب الكتالوج.
     *
     * @param  array  $applied  snapshot الفلاتر ($this->applied)
     * @return array<string>
     */
    public static function defaultKeysForFilters(array $applied): array
    {
        $keys = [];

        foreach (self::all() as $key => $def) {
            if ($def['fixed'] || self::filterActive($def['filter'], $applied)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** أعمدة تُجمَّع تحت "بيانات إضافية" في منتقي التقرير المخصّص بدل قسمها الأصلي (غير معلّمة افتراضياً بلا فلتر) */
    public static function optionalCustomKeys(): array
    {
        return [
            'head', 'supervising_counselor', 'address', 'office_area',
            'floors_description', 'windows_count', 'opened_at', 'google_maps_link',
            'working_devices', 'broken_devices',
        ];
    }

    /**
     * كل أعمدة الكتالوج تظهر دائماً في منتقي التقرير المخصّص (نفس نهج VehicleColumns) —
     * المعلّم منها تلقائياً فقط (انظر defaultKeysForFilters) هو الثابت أو المرتبط بفلتر مُطبَّق فعلاً.
     *
     * @return array<string>
     */
    public static function customPickerKeys(): array
    {
        return array_keys(self::all());
    }

    /** هل الفلتر المقابل للعمود مُطبَّق فعلاً؟ */
    private static function filterActive(null|string|array $filter, array $applied): bool
    {
        if ($filter === null) {
            return false;
        }

        foreach ((array) $filter as $k) {
            $v = $applied[$k] ?? null;

            if (is_array($v) ? ! empty($v) : ($v !== null && $v !== '' && $v !== false)) {
                return true;
            }
        }

        return false;
    }
}
