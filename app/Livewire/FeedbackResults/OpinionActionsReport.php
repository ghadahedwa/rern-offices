<?php

namespace App\Livewire\FeedbackResults;

use App\Exports\FeedbackOpinionActionsExport;
use App\Livewire\FeedbackResults\Concerns\WithFeedbackExport;
use App\Livewire\FeedbackResults\Concerns\WithFeedbackFilters;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\OpinionActions;
use App\Support\FeedbackResults\OpinionActionsReport as Report;
use App\Support\FeedbackResults\OpinionsQuery;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * تقرير «الإجراء المتخذ» على آراء المواطنين: عدد الآراء بكل حالة ونسبة المنتهي لكل تاب،
 * ثم نصوص الإجراءات لتابٍ واحد. قراءة وتصدير فقط — الكتابة في «آراء المواطنين».
 * ⚠️ الأرقام والصفوف من App\Support\FeedbackResults\OpinionActionsReport وحده.
 */
#[Layout('layouts.app')]
#[Title('تقرير الإجراءات المتخذة')]
class OpinionActionsReport extends Component
{
    use WithFeedbackExport, WithFeedbackFilters, WithPagination;

    /** تاب القائمة — يُفحص بالقائمة البيضاء ومما يفتحه المستخدم. */
    #[Url(as: 'type', except: '')]
    public string $type = '';

    /** حالة الآراء في القائمة: '' (الكل) | in_progress | done — قائمة بيضاء. */
    #[Url(as: 'st', except: '')]
    public string $status = '';

    /** آراء كل مجموعةٍ في عرض «كل الأنواع». */
    private const GROUP_PREVIEW = 5;

    public function mount(): void
    {
        abort_unless(FeedbackAccess::canViewOpinions(Auth::user()), 403);
        abort_if(FeedbackAccess::viewableOpinionTabs(Auth::user()) === [], 403);
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->status = in_array($this->status, OpinionActions::SETTABLE, true) ? $this->status : '';
        $this->resetPage();
    }

    public function showsIdentityFilter(): bool
    {
        return false;
    }

    /**
     * التاب المختار — '' = كل الأنواع مجمَّعةً بالنوع. يُفحص بقائمة التابات التي يفتحها المستخدم
     * (المجهول يعود «الكل» لا أول تاب: كان يُخفي إجراءات الأنواع الأخرى).
     */
    public function activeTab(): string
    {
        return in_array($this->type, FeedbackAccess::viewableOpinionTabs(Auth::user()), true) ? $this->type : '';
    }

    public function showsOfficeFilters(): bool
    {
        return $this->activeTab() !== 'idea';
    }

    /* ── التصدير: التقرير كله (كل التابات) بالفلاتر المعروضة ── */

    protected function exportBaseName(): string
    {
        return 'feedback-opinion-actions-'.($this->activeTab() ?: 'all');
    }

    protected function exportParams(): array
    {
        $params = $this->filterSet()->toQuery() + ['type' => $this->activeTab()];

        if ($this->exportPersonal) {
            $params['personal'] = 1;
        }

        if ($this->status !== '') {
            $params['st'] = $this->status;
        }

        return $params;
    }

    protected function exportSubject(): string
    {
        return __('home.fr_ar_title');
    }

    protected function pdfRouteName(): ?string
    {
        return 'feedback-results.opinions.actions.pdf';
    }


    protected function exportIsEmpty(): bool
    {
        return Report::acted($this->filterSet(), Auth::user(), 1, $this->activeTab(), $this->status)['total'] === 0;
    }

    public function excelExport(): object
    {
        $summary = Report::summary($this->filterSet(), Auth::user());

        return new FeedbackOpinionActionsExport($summary, Report::acted($this->filterSet(), Auth::user(), null, $this->activeTab(), $this->status)['rows'], $this->exportPersonal);
    }

    public function render()
    {
        $filters = $this->filterSet();
        $summary = Report::summary($filters, Auth::user());
        $tab     = $this->activeTab();

        $rows   = null;
        $groups = [];

        if ($tab !== '') {
            $rows = Report::actedQuery($filters, Auth::user(), $tab, $this->status)
                ->paginate(10)->through(fn ($row) => OpinionsQuery::hydrate($row));

            Report::withActions($rows->getCollection());
        } else {
            // كل الأنواع: مجموعةٌ لكل نوعٍ فيه إجراءات، بأحدث خمسة آراء و«عرض الكل» للباقي
            foreach (array_keys($summary) as $groupTab) {
                $query = Report::actedQuery($filters, Auth::user(), $groupTab, $this->status);
                $count = (clone $query)->count();

                if ($count === 0) {
                    continue;
                }

                $items = $query->limit(self::GROUP_PREVIEW)->get()->map(fn ($row) => OpinionsQuery::hydrate($row));

                $groups[$groupTab] = ['count' => $count, 'rows' => Report::withActions($items)];
            }
        }

        return view('livewire.feedback-results.opinion-actions-report', [
            'summary' => $summary,
            'totals'  => Report::totals($summary),
            'rows'    => $rows,
            'groups'  => $groups,
            'active'  => $tab,
        ]);
    }
}
