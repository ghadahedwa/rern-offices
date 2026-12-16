<?php

namespace App\Reports;

use App\Livewire\Reports\DeviceCount;
use App\Models\DeviceType;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeBrokenDevice;
use App\Support\OfficeScope;

/**
 * باني المصفوفة لبيان الأجهزة العددي — مشترك بين المكوّن وكنترولر الـ PDF.
 *
 * الأعمدة ديناميكية:
 *   - الأجهزة الشغالة: أعمدة DeviceCount::DEVICES المختارة (أو الكل) — مجموع لكل محافظة.
 *   - الأجهزة المعطلة: أنواع `device_types` المختارة (أو الكل) — مجموع count لكل نوع لكل محافظة.
 */
class DeviceCountMatrix
{
    /**
     * @param  array  $f  الفلاتر: governorateIds, workingDevices (مفاتيح), brokenTypeIds
     * @return array{governorates:\Illuminate\Support\Collection, workingCols:array, brokenTypes:\Illuminate\Support\Collection, sums:array, brokenSums:array}
     */
    public static function build(?array $allowedGovIds, array $f, ?array $officeRules = null): array
    {
        $govIds      = $f['governorateIds'] ?? [];
        $workingSel  = $f['workingDevices'] ?? [];
        $brokenSel   = $f['brokenTypeIds'] ?? [];
        $showWorking = $f['showWorking'] ?? true;
        $showBroken  = $f['showBroken'] ?? true;

        // الأعمدة الشغالة المعروضة (المختارة أو الكل) — بترتيب التعريف — فقط لو مفعّل عرضها
        $workingCols = ! $showWorking
            ? []
            : ($workingSel
                ? array_filter(DeviceCount::devices(), fn ($k) => in_array((string) $k, array_map('strval', $workingSel), true), ARRAY_FILTER_USE_KEY)
                : DeviceCount::devices());

        // أنواع المعطلة المعروضة (المختارة أو الكل) — فقط لو مفعّل عرضها
        $brokenTypes = $showBroken
            ? DeviceType::query()
                ->when($brokenSel, fn ($q) => $q->whereIn('id', $brokenSel))
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        $governorates = Governorate::query()
            ->when($allowedGovIds !== null, fn ($q) => $q->whereIn('id', $allowedGovIds))
            ->when($govIds, fn ($q) => $q->whereIn('id', $govIds))
            ->orderBy('order')->orderBy('id')
            ->get(['id', 'name']);

        // مجاميع الأجهزة الشغالة (العناصر المختارة فقط) من جدول القيم — لمقرات النطاق (والقيد) غير المحذوفة
        $sums = [];
        if (! empty($workingCols)) {
            $officeIds = Office::query()
                ->when($allowedGovIds !== null, fn ($q) => $q->whereIn('governorate_id', $allowedGovIds))
                ->tap(fn ($q) => OfficeScope::applyRestrictions($q, $officeRules))
                ->when($govIds, fn ($q) => $q->whereIn('governorate_id', $govIds))
                ->select('offices.id');

            $deviceRows = \App\Models\OfficeEquipmentValue::query()
                ->join('offices', 'offices.id', '=', 'office_equipment_values.office_id')
                ->whereIn('office_equipment_values.office_id', $officeIds)
                ->whereIn('office_equipment_values.office_equipment_item_id', array_keys($workingCols))
                ->selectRaw('offices.governorate_id as gid, office_equipment_values.office_equipment_item_id as iid, COALESCE(SUM(office_equipment_values.count),0) as cnt')
                ->groupBy('offices.governorate_id', 'office_equipment_values.office_equipment_item_id')
                ->get();

            foreach ($deviceRows as $row) {
                $sums[$row->gid][$row->iid] = (int) $row->cnt;
            }
        }
        // مجاميع المعطلة لكل (محافظة، نوع)
        $brokenSums = [];
        if ($brokenTypes->isNotEmpty()) {
            $brokenRows = OfficeBrokenDevice::query()
                ->join('offices', 'offices.id', '=', 'office_broken_devices.office_id')
                ->when($allowedGovIds !== null, fn ($q) => $q->whereIn('offices.governorate_id', $allowedGovIds))
                ->tap(fn ($q) => OfficeScope::applyRestrictions($q, $officeRules))
                ->when($govIds, fn ($q) => $q->whereIn('offices.governorate_id', $govIds))
                ->when($brokenSel, fn ($q) => $q->whereIn('office_broken_devices.device_type_id', $brokenSel))
                ->selectRaw('offices.governorate_id as gid, office_broken_devices.device_type_id as tid, COALESCE(SUM(office_broken_devices.count),0) as cnt')
                ->groupBy('offices.governorate_id', 'office_broken_devices.device_type_id')
                ->get();

            foreach ($brokenRows as $b) {
                $brokenSums[$b->gid][$b->tid] = (int) $b->cnt;
            }
        }

        return compact('governorates', 'workingCols', 'brokenTypes', 'sums', 'brokenSums');
    }
}
