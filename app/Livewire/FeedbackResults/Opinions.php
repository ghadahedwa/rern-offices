<?php

namespace App\Livewire\FeedbackResults;

use App\Exports\FeedbackOpinionsExport;
use App\Livewire\FeedbackResults\Concerns\WithFeedbackExport;
use App\Livewire\FeedbackResults\Concerns\WithFeedbackFilters;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\OpinionActions;
use App\Support\FeedbackResults\OpinionsQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * «آراء المواطنين» — كل نصٍّ حر في تاب بمصدره (التقييمات · المقترحات · الخدمات الإلكترونية ·
 * الإشادة · أصحاب الهمم · أفكار التطوير · المشكلات · السلوك غير اللائق)، بالمواطن والمقر والمحافظة
 * والرأي المكتوب على فترة يحدّدها المستخدم. قراءة وتصدير فقط: الحذف والسلة في الشاشات الأصلية.
 */
#[Layout('layouts.app')]
#[Title('آراء المواطنين')]
class Opinions extends Component
{
    use WithFeedbackExport, WithFeedbackFilters, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** التاب — يُفحص بالقائمة البيضاء ومما يفتحه المستخدم في OpinionsQuery::type. */
    #[Url(as: 'type', except: '')]
    public string $type = '';

    #[Url(as: 'dir', except: 'desc')]
    public string $sortDir = 'desc';

    /** فلتر الحالة (جديد | قيد الإجراء | منتهٍ) — قائمة بيضاء في OpinionsQuery::status. */
    #[Url(as: 'st', except: '')]
    public string $status = '';

    /** الرأي المفتوح تفاصيله (kind:id) — واحدٌ في المرة. من المتصفح فيُفحص عند كل استعمال. */
    public string $openKey = '';

    public string $actionBody = '';

    public string $actionStatus = OpinionActions::IN_PROGRESS;

    public function mount(): void
    {
        abort_unless(FeedbackAccess::canViewOpinions(Auth::user()), 403);
        abort_if(FeedbackAccess::viewableOpinionTabs(Auth::user()) === [], 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->status = OpinionsQuery::status($this->status);
        $this->resetPage();
    }

    /** فلتر الحالة يدخل «مسح الفلاتر» وحالة الجدول الفاضي كالبحث. */
    protected function screenFilters(): array
    {
        return ['status'];
    }

    public function toggleSort(): void
    {
        $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('governorate_id', 'office_id', 'from', 'to', 'identity');
        $this->afterFilterChange();
    }

    public function hasActiveFilters(): bool
    {
        return $this->governorate_id !== '' || $this->office_id !== ''
            || $this->from !== '' || $this->to !== ''
            || $this->filterSet()->identity !== '';
    }

    /** التاب المعروض فعلاً (بعد الفحص بالقائمة البيضاء وبما يفتحه المستخدم). */
    public function activeTab(): string
    {
        return OpinionsQuery::type($this->type, Auth::user());
    }

    /** أفكار التطوير بلا مقر ولا محافظة — منسدلتاهما تُخفيان في تابها. */
    public function showsOfficeFilters(): bool
    {
        return $this->activeTab() !== 'idea';
    }

    protected function query(): Builder
    {
        return OpinionsQuery::build($this->filterSet(), Auth::user(), $this->search, $this->type, $this->sortDir, $this->status);
    }

    /* ── التصدير ── */

    protected function exportBaseName(): string
    {
        return 'feedback-opinions-'.$this->activeTab();
    }

    protected function pdfRouteName(): ?string
    {
        return 'feedback-results.opinions.pdf';
    }

    protected function exportSubject(): string
    {
        return __('home.fr_opinions');
    }

    protected function exportIsEmpty(): bool
    {
        return ! $this->query()->exists();
    }

    protected function exportParams(): array
    {
        $params = $this->filterSet()->toQuery();

        if ($this->search !== '') {
            $params['q'] = $this->search;
        }

        $params['type'] = $this->activeTab();

        if ($this->sortDir === 'asc') {
            $params['dir'] = 'asc';
        }

        if (OpinionsQuery::status($this->status) !== '') {
            $params['st'] = $this->status;
        }

        if ($this->exportPersonal) {
            $params['personal'] = 1;
        }

        return $params;
    }

    public function excelExport(): object
    {
        return new FeedbackOpinionsExport($this->query()->get()->map(fn ($row) => OpinionsQuery::hydrate($row)),$this->exportPersonal);
    }

    /* ── الإجراء المتخذ (المرحلة ٢) — القواعد كلها في OpinionActions ── */

    public function toggleRow(string $kind, int $id): void
    {
        $key = $kind.':'.$id;

        $this->openKey      = $this->openKey === $key ? '' : $key;
        $this->actionBody   = '';
        $this->actionStatus = OpinionActions::IN_PROGRESS;
        $this->resetErrorBag();
    }

    public function saveAction(): void
    {
        [$kind, $id] = array_pad(explode(':', $this->openKey, 2), 2, '');

        abort_unless(ctype_digit($id) && OpinionActions::isKind($kind), 404);

        try {
            OpinionActions::record(Auth::user(), $kind, (int) $id, $this->actionBody, $this->actionStatus);
        } catch (AuthorizationException) {
            abort(403);
        }

        $this->actionBody   = '';
        $this->actionStatus = OpinionActions::IN_PROGRESS;
        $this->resetErrorBag();
    }

    public function render()
    {
        $rows = $this->query()->paginate(15)->through(fn ($row) => OpinionsQuery::hydrate($row));

        return view('livewire.feedback-results.opinions', [
            'rows'   => $rows,
            'tabs'   => FeedbackAccess::viewableOpinionTabs(Auth::user()),
            'active' => $this->activeTab(),
            'topics' => OpinionsQuery::topicsFor($rows->getCollection()),
            'canWrite' => FeedbackAccess::canWriteActions(Auth::user()),
        ]);
    }
}
