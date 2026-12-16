<?php

namespace App\Reports;

use App\Livewire\Reports\VehicleDeviceCount;
use App\Models\Governorate;
use App\Models\Vehicle;
use App\Models\VehicleBrokenDevice;
use App\Models\VehicleDeviceType;

/**
 * باني المصفوفة لبيان تجهيزات السيارات العددي — مشترك بين المكوّن وكنترولر الـ PDF.
 * نفس نمط DeviceCountMatrix بالحرف (لكن للسيارات: 5 أعمدة تجهيزات عاملة + المعطلة من vehicle_device_types).
 */
class VehicleDeviceCountMatrix
{
    /**
     * @param  array  $f  الفلاتر: governorateIds, workingDevices (مفاتيح), brokenTypeIds, showWorking, showBroken
     * @return array{governorates:\Illuminate\Support\Collection, workingCols:array, brokenTypes:\Illuminate\Support\Collection, sums:array, brokenSums:array}
     */
    public static function build(?array $allowedGovIds, array $f): array
    {
        $govIds      = $f['governorateIds'] ?? [];
        $workingSel  = $f['workingDevices'] ?? [];
        $brokenSel   = $f['brokenTypeIds'] ?? [];
        $showWorking = $f['showWorking'] ?? true;
        $showBroken  = $f['showBroken'] ?? true;

        // الأعمدة العاملة المعروضة (المختارة أو الكل) — بترتيب التعريف — فقط لو مفعّل عرضها
        $workingCols = ! $showWorking
            ? []
            : ($workingSel
                ? array_filter(VehicleDeviceCount::devices(), fn ($k) => in_array((string) $k, array_map('strval', $workingSel), true), ARRAY_FILTER_USE_KEY)
                : VehicleDeviceCount::devices());

        // أنواع المعطلة المعروضة (المختارة أو الكل) — فقط لو مفعّل عرضها
        $brokenTypes = $showBroken
            ? VehicleDeviceType::query()
                ->when($brokenSel, fn ($q) => $q->whereIn('id', $brokenSel))
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        $governorates = Governorate::query()
            ->when($allowedGovIds !== null, fn ($q) => $q->whereIn('id', $allowedGovIds))
            ->when($govIds, fn ($q) => $q->whereIn('id', $govIds))
            ->orderBy('order')->orderBy('id')
            ->get(['id', 'name']);

        // مجاميع التجهيزات العاملة (العناصر المختارة فقط) من جدول القيم
        $sums = [];
        if (! empty($workingCols)) {
            $deviceRows = \App\Models\VehicleEquipmentValue::query()
                ->join('vehicles', 'vehicles.id', '=', 'vehicle_equipment_values.vehicle_id')
                ->whereIn('vehicle_equipment_values.vehicle_equipment_item_id', array_keys($workingCols))
                ->when($allowedGovIds !== null, fn ($q) => $q->whereIn('vehicles.governorate_id', $allowedGovIds))
                ->when($govIds, fn ($q) => $q->whereIn('vehicles.governorate_id', $govIds))
                ->selectRaw('vehicles.governorate_id as gid, vehicle_equipment_values.vehicle_equipment_item_id as iid, COALESCE(SUM(vehicle_equipment_values.count),0) as cnt')
                ->groupBy('vehicles.governorate_id', 'vehicle_equipment_values.vehicle_equipment_item_id')
                ->get();

            foreach ($deviceRows as $row) {
                $sums[$row->gid][$row->iid] = (int) $row->cnt;
            }
        }
        // مجاميع المعطلة لكل (محافظة، نوع)
        $brokenSums = [];
        if ($brokenTypes->isNotEmpty()) {
            $brokenRows = VehicleBrokenDevice::query()
                ->join('vehicles', 'vehicles.id', '=', 'vehicle_broken_devices.vehicle_id')
                ->when($allowedGovIds !== null, fn ($q) => $q->whereIn('vehicles.governorate_id', $allowedGovIds))
                ->when($govIds, fn ($q) => $q->whereIn('vehicles.governorate_id', $govIds))
                ->when($brokenSel, fn ($q) => $q->whereIn('vehicle_broken_devices.device_type_id', $brokenSel))
                ->selectRaw('vehicles.governorate_id as gid, vehicle_broken_devices.device_type_id as tid, COALESCE(SUM(vehicle_broken_devices.count),0) as cnt')
                ->groupBy('vehicles.governorate_id', 'vehicle_broken_devices.device_type_id')
                ->get();

            foreach ($brokenRows as $b) {
                $brokenSums[$b->gid][$b->tid] = (int) $b->cnt;
            }
        }

        return compact('governorates', 'workingCols', 'brokenTypes', 'sums', 'brokenSums');
    }
}
