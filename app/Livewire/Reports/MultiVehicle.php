<?php

namespace App\Livewire\Reports;

use App\Models\Governorate;
use App\Models\Vehicle;
use App\Models\VehicleBrand;
use App\Models\VehicleType;
use App\Models\VehicleWorkingHour;
use App\Models\VehicleWorkSystem;
use App\Exports\VehiclesExport;
use App\Reports\VehicleColumns;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

#[Layout('layouts.app')]
#[Title('تقرير بحث السيارات')]
class MultiVehicle extends Component
{
    use WithPagination, \App\Livewire\Concerns\WithTableSorting;


    /** أقصى عدد أعمدة لتقرير الـ PDF المخصّص (A4 خط 10pt: ≤8 عمودي · 9-12 عرضي · >12 → Excel) */
    private const MAX_CUSTOM_PDF_COLS = 12;

    /** المحددات المُطبَّقة فعلياً (snapshot وقت الضغط على "بحث") — الاستعلام يقرأ منها فقط */
    public array $applied = [];
    public bool $hasSearched = false;

    /** أعمدة التقرير المخصّص المختارة (تُملأ تلقائياً عند البحث = ثابتة + فلاتر مستخدَمة) */
    public array $selectedColumns = [];

    /** كاش لإجمالي عدد خيارات كل فلتر متعدد (لاكتشاف "تحديد الكل" = بلا تقييد صفوف) */
    private ?array $optionTotalsCache = null;

    // ── الفلاتر ──
    public array $governorateIds = [];
    public array $vehicleIds = [];
    public array $typeIds = [];
    public array $workSystemIds = [];
    public array $workingHoursIds = [];
    public array $brandIds = [];
    public array $statuses = [];
    public ?int $manufactureYearFrom = null;
    public ?int $manufactureYearTo = null;
    public ?string $operatedAtFrom = null;
    public ?string $operatedAtTo = null;
    public ?string $licenseExpiryFrom = null;
    public ?string $licenseExpiryTo = null;
    public string $mobilityBag = '';
    public array $generatorStatus = [];
    public array $cameras = [];
    /** عناصر الحالة من القائمة (غير الثلاثة القديمة): معرّف العنصر ← الحالات المختارة */
    public array $equipmentStatus = [];

    /** كل أسماء خصائص الفلاتر — تُستخدم في snapshot الـ "بحث" والتصفير */
    protected array $filterKeys = [
        'governorateIds', 'vehicleIds', 'typeIds', 'workSystemIds', 'workingHoursIds', 'brandIds', 'statuses',
        'manufactureYearFrom', 'manufactureYearTo', 'operatedAtFrom', 'operatedAtTo', 'licenseExpiryFrom', 'licenseExpiryTo',
        'mobilityBag', 'generatorStatus', 'cameras', 'equipmentStatus',
    ];

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless(
            $user?->hasRole('super-admin') || $user?->can('vehicles.export'),
            403
        );
    }

    /** تطبيق المحددات وعرض النتائج */
    public function search(): void
    {
        $snapshot = [];
        foreach ($this->filterKeys as $key) {
            $snapshot[$key] = $this->$key;
        }
        // كل عنصر حالة فلترٌ مسطَّح `eqs_{id}` — فيمرّ بآلية الفلاتر المتعددة نفسها
        foreach (\App\Support\VehicleEquipment::reportChoices() as $id => $choices) {
            $snapshot['eqs_'.$id] = array_values(array_intersect(
                (array) ($this->equipmentStatus[$id] ?? []),
                array_keys($choices),
            ));
        }

        $this->applied     = $snapshot;
        $this->hasSearched = true;

        $this->selectedColumns = VehicleColumns::defaultKeysForFilters($snapshot, $this->optionTotals());

        $this->resetPage();
    }

    /** عند تغيير المحافظات: إزالة السيارات المختارة التي خرجت من النطاق */
    public function updatedGovernorateIds(): void
    {
        if (empty($this->vehicleIds)) {
            return;
        }

        $valid = $this->scopedVehicles($this->allowedGovIds())->pluck('id')->all();
        $this->vehicleIds = array_values(array_intersect($this->vehicleIds, $valid));
    }

    /** المحافظات المسموح بها للمستخدم (null = super-admin يرى الكل) */
    protected function allowedGovIds(): ?array
    {
        $user = auth()->user();

        return $user?->hasRole('super-admin')
            ? null
            : $user->governorates()->pluck('governorates.id')->all();
    }

    public function resetFilters(): void
    {
        $this->reset($this->filterKeys);
        $this->applied         = [];
        $this->hasSearched     = false;
        $this->selectedColumns = [];
        $this->resetPage();
        $this->dispatch('filters-reset');
    }

    /** مجموعة السيارات المطابقة (بكل العلاقات) — للتصدير، بلا ترقيم صفحات */
    protected function exportVehicles()
    {
        return $this->buildQuery($this->allowedGovIds())
            ->with([
                'locations', 'brokenDevices.deviceType', 'statistics', 'equipmentValues.item',
            ])
            ->get();
    }

    /**
     * الأعمدة المتاحة في منتقي التقرير المخصّص = الثابتة + أعمدة الفلاتر المستخدَمة + الاختيارية.
     *
     * @return array<string>
     */
    protected function availableCustomColumns(): array
    {
        return VehicleColumns::customPickerKeys();
    }

    /** الأعمدة النهائية للتصدير المخصّص: الثابتة دائماً + المختارة، ضمن المتاح، بترتيب الكتالوج */
    protected function resolvedCustomKeys(): array
    {
        $available = $this->availableCustomColumns();
        $fixed     = VehicleColumns::fixedKeys();

        return array_values(array_filter(
            $available,
            fn ($key) => in_array($key, $fixed, true) || in_array($key, $this->selectedColumns, true)
        ));
    }

    public function exportCustomExcel()
    {
        if (! $this->hasSearched) {
            Flux::toast(variant: 'warning', text: __('home.report_search_prompt'));
            return;
        }

        return Excel::download(
            new VehiclesExport($this->exportVehicles(), $this->resolvedCustomKeys()),
            'vehicles-custom-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    public function exportCustomPdf()
    {
        if (! $this->hasSearched) {
            Flux::toast(variant: 'warning', text: __('home.report_search_prompt'));
            return;
        }

        $catalog = VehicleColumns::all();
        $keys    = array_values(array_filter(
            $this->resolvedCustomKeys(),
            fn ($key) => ! ($catalog[$key]['excelOnly'] ?? false)
        ));

        if (count($keys) > self::MAX_CUSTOM_PDF_COLS) {
            Flux::toast(variant: 'warning', text: __('home.report_custom_pdf_cols_exceeded', ['max' => self::MAX_CUSTOM_PDF_COLS]));
            return;
        }

        $ids = $this->buildQuery($this->allowedGovIds())->pluck('id')->all();

        session([
            'report_vehicle_ids'    => $ids,
            'report_custom_columns' => $keys,
        ]);
        $this->js("window.open('" . route('reports.multi-vehicle.custom-pdf') . "', '_blank')");
    }

    /** إجمالي عدد خيارات كل فلتر متعدد (لاكتشاف "تحديد الكل") — memoized */
    protected function optionTotals(): array
    {
        if ($this->optionTotalsCache !== null) {
            return $this->optionTotalsCache;
        }

        $allowed = $this->allowedGovIds();

        $statusTotals = [];
        foreach (\App\Support\VehicleEquipment::reportChoices() as $id => $choices) {
            $statusTotals['eqs_'.$id] = count($choices);
        }

        return $this->optionTotalsCache = $statusTotals + [
            'governorateIds'  => $allowed === null ? Governorate::count() : count($allowed),
            'vehicleIds'      => $this->scopedVehicles($allowed)->count(),
            'typeIds'         => VehicleType::count(),
            'workSystemIds'   => VehicleWorkSystem::count(),
            'workingHoursIds' => VehicleWorkingHour::count(),
            'brandIds'        => VehicleBrand::count(),
            'statuses'        => count(Vehicle::STATUSES),
            'generatorStatus' => 3,
            'cameras'         => 3,
        ];
    }

    /**
     * هل الفلتر المتعدد يقيّد الصفوف فعلاً؟
     * يقيّد فقط عند اختيار جزئي؛ "تحديد الكل" (أو لا شيء) = بلا تقييد.
     */
    protected function multiActive(string $key): bool
    {
        $selected = $this->applied[$key] ?? [];

        if (empty($selected)) {
            return false;
        }

        $total = $this->optionTotals()[$key] ?? PHP_INT_MAX;

        return count($selected) < $total;
    }

    /** يبني الاستعلام من المحددات المُطبَّقة ($applied) فقط */
    protected function buildQuery(?array $allowedGovIds)
    {
        $f = $this->applied;

        return Vehicle::query()
            ->with(['governorate', 'type', 'workSystem', 'workingHour', 'brand'])
            ->when($allowedGovIds !== null, fn ($q) => $q->whereIn('governorate_id', $allowedGovIds))
            ->when($this->multiActive('governorateIds'), fn ($q) => $q->whereIn('governorate_id', $f['governorateIds']))
            ->when($this->multiActive('vehicleIds'), fn ($q) => $q->whereIn('id', $f['vehicleIds']))
            ->when($this->multiActive('typeIds'), fn ($q) => $q->whereIn('type_id', $f['typeIds']))
            ->when($this->multiActive('workSystemIds'), fn ($q) => $q->whereIn('work_system_id', $f['workSystemIds']))
            ->when($this->multiActive('workingHoursIds'), fn ($q) => $q->whereIn('working_hours_id', $f['workingHoursIds']))
            ->when($this->multiActive('brandIds'), fn ($q) => $q->whereIn('brand_id', $f['brandIds']))
            ->when($this->multiActive('statuses'), fn ($q) => $q->whereIn('status', $f['statuses']))
            ->when($f['manufactureYearFrom'] ?? null, fn ($q) => $q->where('manufacture_year', '>=', $f['manufactureYearFrom']))
            ->when($f['manufactureYearTo'] ?? null, fn ($q) => $q->where('manufacture_year', '<=', $f['manufactureYearTo']))
            ->when($f['operatedAtFrom'] ?? null, fn ($q) => $q->whereDate('operated_at', '>=', $f['operatedAtFrom']))
            ->when($f['operatedAtTo'] ?? null, fn ($q) => $q->whereDate('operated_at', '<=', $f['operatedAtTo']))
            ->when($f['licenseExpiryFrom'] ?? null, fn ($q) => $q->whereDate('license_expiry_date', '>=', $f['licenseExpiryFrom']))
            ->when($f['licenseExpiryTo'] ?? null, fn ($q) => $q->whereDate('license_expiry_date', '<=', $f['licenseExpiryTo']))
            ->when($f['mobilityBag'] ?? '', fn ($q) => \App\Support\VehicleEquipment::whereStatus($q, 'mobility_bag', $f['mobilityBag']))
            ->when($this->multiActive('generatorStatus'), fn ($q) => \App\Support\VehicleEquipment::whereStatus($q, 'generator_status', $f['generatorStatus']))
            ->when($this->multiActive('cameras'), fn ($q) => \App\Support\VehicleEquipment::whereStatus($q, 'surveillance_cameras', $f['cameras']))
            ->tap(function ($q) use ($f) {
                foreach (\App\Support\VehicleEquipment::reportStatusItems() as $id => $_) {
                    if ($this->multiActive('eqs_'.$id)) {
                        \App\Support\VehicleEquipment::whereItemStatus($q, (int) $id, $f['eqs_'.$id]);
                    }
                }
            })
            ->tap(fn ($q) => \App\Support\TableSort::apply(
                $q, $this->sortBy, $this->sortDir, $this->sortableColumns(),
                fn ($q) => $this->defaultOrder($q),
                'vehicles.id', 'asc',
            ));
    }

    /**
     * أعمدة الترتيب (قائمة بيضاء). الشاشة والـExcel من `buildQuery()`، والـPDFان يحفظان ترتيب
     * المعرّفات المرسَلة إليهما (مأخوذة من الاستعلام نفسه) — فالترتيب واحد في الملفات الثلاثة.
     */
    protected function sortableColumns(): array
    {
        return [
            'name'        => \App\Support\NaturalSort::columns('vehicles.name'),
            'governorate' => \App\Support\TableSort::related('governorates', 'order', 'vehicles', 'governorate_id'),
            'type'        => \App\Support\TableSort::related('vehicle_types', 'name', 'vehicles', 'type_id'),
            'status'      => 'vehicles.status',
            // تاريخ انتهاء الترخيص ليس هنا: ترتيبه التنازلي يضع «بلا تاريخ» أولاً على MySQL، وتقرير التراخيص يرتّب به
        ];
    }

    /** المحافظة بترتيبها المعتمد ثم الاسم */
    protected function defaultOrder(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query
            ->orderBy(Governorate::select('order')->whereColumn('governorates.id', 'vehicles.governorate_id'))
            ->orderBy('governorate_id')
            ->tap(fn ($q) => \App\Support\NaturalSort::orderBy($q, 'vehicles.name'));
    }

    /** استعلام سيارات مقيّد بنطاق الصلاحيات + المحافظات المختارة حالياً (لخيارات المقارنة) */
    protected function scopedVehicles(?array $allowedGovIds)
    {
        return Vehicle::query()
            ->when($allowedGovIds !== null, fn ($q) => $q->whereIn('governorate_id', $allowedGovIds))
            ->when($this->governorateIds, fn ($q) => $q->whereIn('governorate_id', $this->governorateIds));
    }

    public function render()
    {
        $user         = auth()->user();
        $isSuperAdmin = $user?->hasRole('super-admin');

        $governorates = $isSuperAdmin
            ? Governorate::orderBy('order')->orderBy('id')->get()
            : $user->governorates()->orderBy('order')->orderBy('id')->get();

        $allowedGovIds = $isSuperAdmin ? null : $governorates->pluck('id')->all();

        $vehicles = $this->hasSearched
            ? $this->buildQuery($allowedGovIds)->paginate(15)
            : new LengthAwarePaginator([], 0, 15, 1, ['path' => Paginator::resolveCurrentPath()]);

        $vehicleOptions = $this->scopedVehicles($allowedGovIds)
            ->tap(fn ($q) => \App\Support\NaturalSort::orderBy($q, 'vehicles.name'))->get(['id', 'name']);

        $customColumnGroups = [];
        if ($this->hasSearched) {
            $catalog    = VehicleColumns::all();
            $fixed      = VehicleColumns::fixedKeys();
            $extraLabel = __('home.report_custom_extra_group');

            foreach ($this->availableCustomColumns() as $key) {
                $def   = $catalog[$key];
                // pickerGroup: عمود يظهر تحت "بيانات إضافية" في المنتقي فقط (الـ group الأصلي يبقى للعناوين في التقرير الشامل)
                $group = ! empty($def['pickerGroup']) ? $extraLabel : $def['group'];
                $customColumnGroups[$group][] = [
                    'key'   => $key,
                    'label' => $def['label'],
                    'fixed' => in_array($key, $fixed, true),
                ];
            }

            // "بيانات إضافية" دائماً آخر قسم
            if (isset($customColumnGroups[$extraLabel])) {
                $extra = $customColumnGroups[$extraLabel];
                unset($customColumnGroups[$extraLabel]);
                $customColumnGroups[$extraLabel] = $extra;
            }
        }

        return view('livewire.reports.multi-vehicle', [
            'customColumnGroups' => $customColumnGroups,
            'vehicles'            => $vehicles,
            'vehicleOptions'      => $vehicleOptions,
            'governorates'        => $governorates,
            'vehicleTypes'        => VehicleType::orderBy('name')->get(),
            'workSystems'         => VehicleWorkSystem::orderBy('name')->get(),
            'workingHoursOptions' => VehicleWorkingHour::orderBy('name')->get(),
            'brands'              => VehicleBrand::orderBy('name')->get(),
            'equipmentStatusItems' => \App\Support\VehicleEquipment::reportStatusItems(),
            'equipmentChoices'     => \App\Support\VehicleEquipment::reportChoices(),
        ]);
    }
}
