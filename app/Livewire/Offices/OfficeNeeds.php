<?php

namespace App\Livewire\Offices;

use App\Exports\OfficeNeedsExport;
use App\Livewire\Concerns\RemembersListUrl;
use App\Livewire\Concerns\WithPerPage;
use App\Livewire\Concerns\WithTableSorting;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeNeed;
use App\Support\ArabicText;
use App\Support\OfficeNeedsLink;
use App\Support\OfficeNeedsQuery;
use App\Support\OfficeScope;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

/**
 * احتياجات المقرات — ما وصل من فورم الرابط (OfficeNeeds\Form)، وكارت الرابط للسوبر أدمن، وملخّص الإجماليات
 * فوق الجدول. الاستعلام والملخّص من OfficeNeedsQuery (الشاشة والـPDF والـExcel).
 */
#[Layout('layouts.app')]
#[Title('احتياجات المقرات')]
class OfficeNeeds extends Component
{
    use WithPagination, WithPerPage, WithTableSorting, RemembersListUrl;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'gov', except: '')]
    public string $governorate = '';

    #[Url(as: 'office', except: '')]
    public string $office = '';

    #[Url(as: 'from', except: '')]
    public string $from = '';

    #[Url(as: 'to', except: '')]
    public string $to = '';

    public string $governorateSearch = '';
    public string $officeSearch = '';

    public bool $showDelete = false;
    public string $deletingLabel = '';
    public ?int $deletingId = null;

    public bool $confirmRegenerate = false;

    /** الاستبيان المفتوح صفّ تفاصيله تحت سطره */
    public ?int $expanded = null;

    public function toggle(int $id): void
    {
        $this->expanded = $this->expanded === $id ? null : $id;
    }

    public function mount(): void
    {
        abort_unless(OfficeNeed::canView(auth()->user()), 403);
    }

    protected function listReturnRoute(): string
    {
        return 'offices.needs';
    }

    public function updating($name): void
    {
        if (in_array($name, ['search', 'governorate', 'office', 'from', 'to'], true)) {
            $this->resetPage();
            $this->expanded = null;
        }
    }

    public function updatedGovernorate(): void
    {
        $this->office = '';
        $this->officeSearch = '';
        $this->governorateSearch = '';
    }

    public function updatedOffice(): void
    {
        $this->officeSearch = '';
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'governorate', 'office', 'from', 'to', 'governorateSearch', 'officeSearch');
        $this->resetPage();
    }

    public function filters(): OfficeNeedsQuery
    {
        return OfficeNeedsQuery::fromInput([
            'q' => $this->search, 'gov' => $this->governorate, 'office' => $this->office,
            'from' => $this->from, 'to' => $this->to, 'sort' => $this->sortBy, 'dir' => $this->sortDir,
        ]);
    }

    protected function sortableColumns(): array
    {
        return OfficeNeedsQuery::sortable();
    }

    protected function defaultOrder(Builder $query): Builder
    {
        return OfficeNeedsQuery::defaultOrder($query);
    }

    /** محافظات المستخدم (السوبر أدمن: الكل) — قائمة الفلتر لا تسرّب ما ليس له */
    public function governorateOptions()
    {
        $user = auth()->user();
        $term = ArabicText::normalize($this->governorateSearch);

        return ($user->hasRole('super-admin') ? Governorate::query() : $user->governorates())
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw(ArabicText::sqlNormalize('governorates.name').' LIKE ?', ['%'.$term.'%'])
                ->when(ctype_digit($this->governorate), fn ($s) => $s->orWhere('governorates.id', (int) $this->governorate))))
            ->orderBy('governorates.order')->orderBy('governorates.id')
            ->get(['governorates.id', 'governorates.name']);
    }

    /** مقرات المحافظة المختارة داخل النطاق */
    public function officeOptions()
    {
        if (! ctype_digit($this->governorate)) {
            return collect();
        }

        $term = ArabicText::normalize($this->officeSearch);

        return OfficeScope::apply(Office::query(), auth()->user())
            ->where('governorate_id', (int) $this->governorate)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw(ArabicText::sqlNormalize('name').' LIKE ?', ['%'.$term.'%'])
                ->when(ctype_digit($this->office), fn ($s) => $s->orWhere('id', (int) $this->office))))
            ->orderBy('name')->get(['id', 'name']);
    }

    /* ===== الرابط — للسوبر أدمن وحده (الحارس في كل إجراء لا في القالب) ===== */

    private function guardLink(): void
    {
        abort_unless(OfficeNeed::canManageLink(auth()->user()), 403);
    }

    /** كارت البوابة غيّر حالة لينك استبيانٍ — يُعاد رسم كارت لينك الشاشة */
    #[On('survey-links-changed')]
    public function refreshLinks(): void
    {
    }

    public function toggleLink(): void
    {
        $this->guardLink();
        OfficeNeedsLink::setActive(! OfficeNeedsLink::isActive(), auth()->user());
        Flux::toast(OfficeNeedsLink::isActive() ? __('home.fv_link_opened') : __('home.fv_link_stopped'));
        $this->dispatch('survey-links-changed');
    }

    public function regenerateLink(): void
    {
        $this->guardLink();
        if (! $this->confirmRegenerate) {
            return;
        }

        OfficeNeedsLink::regenerate(auth()->user());
        $this->confirmRegenerate = false;
        Flux::toast(__('home.fv_link_regenerated'));
    }

    public function downloadQr()
    {
        $this->guardLink();
        $svg = OfficeNeedsLink::qrSvg(OfficeNeedsLink::url(auth()->user()), 600);

        return response()->streamDownload(fn () => print($svg), 'office-needs-qr.svg', ['Content-Type' => 'image/svg+xml']);
    }

    /* ===== الحذف ===== */

    public function confirmDelete(int $id): void
    {
        abort_unless(OfficeNeed::canDelete(auth()->user()), 403);
        $need = $this->filters()->query(auth()->user())->with('office:id,name,deleted_at')->findOrFail($id);

        $this->deletingId    = $need->id;
        $this->deletingLabel = ($need->office?->name ?? '—').' — '.$need->reported_on->format('Y-m-d').' — '.$need->requester_name;
        $this->showDelete    = true;
    }

    public function deleteRow(): void
    {
        abort_unless(OfficeNeed::canDelete(auth()->user()), 403);
        if (! $this->showDelete || ! $this->deletingId) {
            return;
        }

        // من داخل النطاق وحده — معرّفٌ مدسوس من محافظةٍ أخرى لا يُمسّ
        (new OfficeNeedsQuery)->query(auth()->user())->whereKey($this->deletingId)->first()?->delete();
        $this->reset('deletingId', 'deletingLabel', 'showDelete');
        $this->expanded = null;
        Flux::toast(__('home.nd_deleted'));
    }

    /* ===== التصدير ===== */

    public function exportExcel()
    {
        abort_unless(OfficeNeed::canView(auth()->user()), 403);

        return Excel::download(
            new OfficeNeedsExport($this->filters(), auth()->user()),
            'office-needs-'.now()->format('Ymd').'.xlsx',
        );
    }

    public function render()
    {
        $user    = auth()->user();
        $filters = $this->filters();
        $manage  = OfficeNeed::canManageLink($user);

        return view('livewire.offices.needs.index', [
            'needs'      => $filters->ordered($user)->paginate($this->perPage()),
            'summary'    => $filters->summary($user),
            'filtered'   => $filters->isFiltered(),
            'pdfUrl'     => route('offices.needs.pdf', $filters->toQueryString()),
            'canDelete'  => OfficeNeed::canDelete($user),
            'manageLink' => $manage,
            'linkUrl'    => $manage ? OfficeNeedsLink::url($user) : null,
            'linkActive' => $manage ? OfficeNeedsLink::isActive() : null,
            'linkCount'  => $manage ? OfficeNeed::count() : null,
        ]);
    }
}
