<?php

namespace App\Livewire\Offices;

use App\Exports\VisitReportsExport;
use App\Livewire\Concerns\RemembersListUrl;
use App\Livewire\Concerns\WithPerPage;
use App\Livewire\Concerns\WithTableSorting;
use App\Models\Governorate;
use App\Models\Office;
use App\Support\ArabicText;
use App\Support\Contractors\AttendanceReportQuery;
use App\Support\LocalTime;
use App\Support\OfficeVisitReports;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

/**
 * قائمة مقرات تقرير زيارة (المفتش أو المستشار) — بابه من المنيو الجانبية
 * (`/visit-reports/{type}`). صاحب صلاحية التقرير وحدها يصل منها إلى مقراته
 * بلا حاجةٍ إلى قائمة المقرات ولا شاشة عرضها.
 */
#[Layout('layouts.app')]
#[Title('تقارير الزيارة')]
class VisitReportsIndex extends Component
{
    use WithPagination, WithPerPage, WithTableSorting, RemembersListUrl;

    /**
     * فلتر الزيارة: المفتاح => عدد الشهور (null = لم يُزر أبداً).
     * التقرير يحفظ **آخر زيارة** وحدها، فمع الوقت يصير كل مقرٍّ «مُزاراً» — والسؤال
     * الذي يبقى: منذ متى؟ وفلتر المدة **يشمل ما لم يُزر أبداً** (هو متأخرٌ أيضاً).
     */
    public const VISIT_FILTERS = [
        'm3'    => 3,
        'm6'    => 6,
        'm12'   => 12,
        'never' => null,
    ];

    /**
     * عكس فلتر المدة: زيارةٌ وقعت خلال آخر N شهور. الحدّ الفاصل هو نفسه، فـ«خلال ٣ شهور»
     * و«لم يُزر منذ ٣ شهور» يقسمان المقرات بلا تداخل ولا فجوة. وما لم يُزر أبداً خارجه.
     */
    public const VISITED_FILTERS = [
        'in3'  => 3,
        'in6'  => 6,
        'in12' => 12,
    ];

    #[Locked]
    public string $type;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'gov', except: '')]
    public string $governorate = '';

    #[Url(as: 'visit', except: '')]
    public string $visit = '';

    /*
     * تصدير Excel لمقراتٍ مختارة (طلب العميل 2026-12-03: «يختار مقر أو أكثر ويطلع تقرير») —
     * مستقلٌّ عن فلاتر الجدول. المحافظات الفارغة = كل محافظات النطاق، والمقرات الفارغة = كل مقرات
     * المحافظات المختارة. ⚠️ القيم تصل من المتصفح فتُقصر على النطاق في `exportOffices()`.
     */
    public array $exportGovernorateIds = [];

    public array $exportOfficeIds = [];

    public string $exportGovernorateSearch = '';

    public string $exportOfficeSearch = '';

    public function mount(string $type): void
    {
        abort_unless(OfficeVisitReports::isType($type), 404);
        abort_unless(OfficeVisitReports::canView(auth()->user(), $type), 403);

        $this->type = $type;
    }

    /** رابط الرجوع من صفحة التقرير (`RemembersListUrl`) — لكل تقريرٍ قائمته */
    protected function listReturnRoute(): string
    {
        return 'offices.visit-reports';
    }

    protected function listReturnParams(): array
    {
        return ['type' => $this->type];
    }

    public function updating($name): void
    {
        if (in_array($name, ['search', 'governorate', 'visit'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'governorate', 'visit');
        $this->resetSort();
        $this->resetPage();
    }

    public function hasActiveFilters(): bool
    {
        return $this->search !== '' || $this->governorateId() !== null || $this->visitFilter() !== null;
    }

    protected function sortableColumns(): array
    {
        return [
            'name'        => 'offices.name',
            'governorate' => 'governorates.order',
            'visited'     => 'offices.' . OfficeVisitReports::column($this->type, 'visited_at'),
        ];
    }

    /** ترتيب المحافظات ثم اسم المقر — ترتيب قائمة المقرات نفسه */
    protected function defaultOrder(Builder $query): Builder
    {
        return $query->orderBy('governorates.order')->orderBy('governorates.id')->orderBy('offices.name');
    }

    /** المحافظة من الرابط — رقمٌ خالص وإلا أُهملت */
    private function governorateId(): ?int
    {
        return ctype_digit($this->governorate) ? (int) $this->governorate : null;
    }

    private function visitFilter(): ?string
    {
        return array_key_exists($this->visit, self::VISIT_FILTERS) || array_key_exists($this->visit, self::VISITED_FILTERS)
            ? $this->visit
            : null;
    }

    /** محافظات النطاق — منسدلة فلتر الجدول ومنسدلة التصدير */
    private function governorateOptions(): Collection
    {
        $user = auth()->user();

        return $user?->hasRole('super-admin')
            ? Governorate::orderBy('order')->orderBy('id')->get(['id', 'name'])
            : $user->governorates()->orderBy('order')->orderBy('governorates.id')->get(['governorates.id', 'governorates.name']);
    }

    /** @return array<int> المحافظات المختارة للتصدير داخل النطاق وحده */
    private function exportGovernorates(): array
    {
        $picked = array_map('intval', array_filter($this->exportGovernorateIds, fn ($id) => ctype_digit((string) $id)));

        return array_values(array_intersect($picked, $this->governorateOptions()->pluck('id')->all()));
    }

    /** مقرات النطاق في المحافظات المختارة — بلا محافظةٍ مختارة لا قائمة (أكثر من ألف مقر) */
    private function exportOfficeOptions(): Collection
    {
        $governorates = $this->exportGovernorates();
        if ($governorates === []) {
            return collect();
        }

        return OfficeVisitReports::scopeOffices(Office::query(), auth()->user())
            ->whereIn('offices.governorate_id', $governorates)
            ->orderBy('offices.name')
            ->get(['offices.id', 'offices.name']);
    }

    /** إلغاء محافظةٍ يُسقط مقراتها من المختار — لا مقرٌّ مختارٌ خفيّ خارج المنسدلة */
    public function updatedExportGovernorateIds(): void
    {
        $allowed = $this->exportOfficeOptions()->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->exportOfficeIds = array_values(array_filter($this->exportOfficeIds, fn ($id) => in_array((string) $id, $allowed, true)));
    }

    /** المقرات التي تخرج في الملف: النطاق ∩ المحافظات ∩ المقرات، بترتيب الجدول الافتراضي */
    public function exportOffices(): Collection
    {
        $governorates = $this->exportGovernorates();
        $offices      = array_map('intval', array_filter($this->exportOfficeIds, fn ($id) => ctype_digit((string) $id)));
        $condition    = $this->type === OfficeVisitReports::COUNSELOR ? 'counselorStructuralCondition' : 'structuralCondition';

        // بلا محافظةٍ مختارة: محافظات النطاق كلها (والمقرات المختارة لا معنى لها حينها)
        $query = OfficeVisitReports::scopeOffices(Office::query(), auth()->user())
            ->leftJoin('governorates', 'governorates.id', '=', 'offices.governorate_id')
            ->select('offices.*')
            ->with(['governorate:id,name', 'officeType:id,name', "{$condition}:id,name"])
            ->when($governorates !== [], fn ($q) => $q->whereIn('offices.governorate_id', $governorates))
            ->when($governorates !== [] && $offices !== [], fn ($q) => $q->whereIn('offices.id', $offices));

        return $this->defaultOrder($query)->get();
    }

    public function exportExcel()
    {
        // الصلاحية تُعاد هنا: الطلب مستقلٌّ عن mount وقد تُسحب والصفحة مفتوحة
        abort_unless(OfficeVisitReports::canView(auth()->user(), $this->type), 403);

        $offices = $this->exportOffices();
        if ($offices->isEmpty()) {
            Flux::toast(variant: 'warning', text: __('home.vr_export_empty'));

            return null;
        }

        return Excel::download(
            new VisitReportsExport($offices, $this->type),
            "visit-reports-{$this->type}-".LocalTime::at(now())->format('Ymd').'.xlsx',
        );
    }

    public function render()
    {
        $user    = auth()->user();
        $visited = 'offices.' . OfficeVisitReports::column($this->type, 'visited_at');

        $query = OfficeVisitReports::scopeOffices(Office::query(), $user)
            ->leftJoin('governorates', 'governorates.id', '=', 'offices.governorate_id')
            ->select('offices.*')
            ->with(['governorate:id,name', 'officeType:id,name'])
            ->when($this->search !== '', fn ($q) => $q->whereRaw(
                ArabicText::sqlNormalize('offices.name') . ' LIKE ?',
                ['%' . ArabicText::normalize($this->search) . '%']
            ))
            ->when($this->governorateId(), fn ($q, $id) => $q->where('offices.governorate_id', $id))
            ->when($this->visitFilter(), function ($q, $key) use ($visited) {
                $within = array_key_exists($key, self::VISITED_FILTERS);
                $months = $within ? self::VISITED_FILTERS[$key] : self::VISIT_FILTERS[$key];
                if ($months === null) {
                    return $q->whereNull($visited);
                }
                // تاريخ الزيارة يومٌ كتبه المستخدم (لا يُحوَّل)، و«اليوم» بتوقيت القاهرة —
                // `now()` بـUTC يعطي الأمس بين ١٢ و٣ فجراً
                // الحدّ بالساعة لا باليوم وحده: sqlite يخزّن العمود 'Y-m-d 00:00:00' ويقارن نصاً،
                // فمع 'Y-m-d' يصير `>` و`>=` سواءً ولا يُختبر يوم الحدّ
                $cutoff = LocalTime::at(now())->startOfDay()->subMonths($months)->format('Y-m-d 00:00:00');

                return $within
                    ? $q->where($visited, '>=', $cutoff)
                    : $q->where(fn ($q) => $q->whereNull($visited)->orWhere($visited, '<', $cutoff));
            });

        $governorates = $this->governorateOptions();

        return view('livewire.offices.visit-reports.index', [
            'offices'      => $this->applySorting($query, 'offices.id')->paginate($this->perPage()),
            'title'        => __(OfficeVisitReports::REPORTS[$this->type]['list_label']),
            'visitedField' => OfficeVisitReports::column($this->type, 'visited_at'),
            'governorates' => $governorates,
            'exportGovernorateChoices' => AttendanceReportQuery::filterOptions($governorates, $this->exportGovernorateSearch, $this->exportGovernorateIds),
            'exportOfficeChoices'      => AttendanceReportQuery::filterOptions($this->exportOfficeOptions(), $this->exportOfficeSearch, $this->exportOfficeIds),
        ]);
    }
}
