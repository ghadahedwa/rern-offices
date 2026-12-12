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

/**
 * تقرير «الإجراء المتخذ» على آراء المواطنين: عدد الآراء بكل حالة ونسبة المنتهي لكل نوع، ثم نصوص
 * الإجراءات مجمَّعةً بالنوع وفي كل نوعٍ «منتهٍ» ثم «قيد الإجراء». النوع يُختار واحداً أو أكثر (بلا اختيارٍ
 * = كل الأنواع). قراءة وتصدير فقط — الكتابة في «آراء المواطنين».
 * ⚠️ الأرقام والصفوف من App\Support\FeedbackResults\OpinionActionsReport وحده.
 */
#[Layout('layouts.app')]
#[Title('تقرير الإجراءات المتخذة')]
class OpinionActionsReport extends Component
{
    use WithFeedbackExport, WithFeedbackFilters;

    /** الأنواع المختارة — تُفحص دائماً بما يفتحه المستخدم (activeTabs). فارغة = كل الأنواع. */
    #[Url(as: 'types', except: [])]
    public array $types = [];

    /** حالة الآراء في القائمة: '' (الكل) | in_progress | done — قائمة بيضاء. */
    #[Url(as: 'st', except: '')]
    public string $status = '';

    /** المجموعات الموسَّعة («نوع:حالة») — تُفحص عند الاستعمال. */
    public array $expanded = [];

    /** آراء كل مجموعةٍ قبل التوسيع وبعده. */
    private const PREVIEW = 5;

    private const EXPANDED = 100;

    /** ترتيب مجموعات الحالة داخل النوع: المنتهي أولاً. */
    private const STATUS_ORDER = [OpinionActions::DONE, OpinionActions::IN_PROGRESS];

    public function mount(): void
    {
        abort_unless(FeedbackAccess::canViewOpinions(Auth::user()), 403);
        abort_if(FeedbackAccess::viewableOpinionTabs(Auth::user()) === [], 403);
    }

    public function updatedStatus(): void
    {
        $this->status = in_array($this->status, OpinionActions::SETTABLE, true) ? $this->status : '';
    }

    public function showsIdentityFilter(): bool
    {
        return false;
    }

    /** الأنواع المعروضة فعلاً (مما يفتحه المستخدم)؛ فارغة = كلها. */
    public function activeTabs(): array
    {
        return Report::tabsFrom($this->types, Auth::user());
    }

    /** الخانات في المنسدلة تكتب `types` مباشرة: تُصفّى بما يفتحه المستخدم وتُقفل المجموعات الموسَّعة. */
    public function updatedTypes(): void
    {
        $this->types    = Report::tabsFrom($this->types, Auth::user());
        $this->expanded = [];
    }

    /** يضيف نوعاً للاختيار أو يُزيله؛ بلا اختيارٍ = الكل. */
    public function toggleType(string $tab): void
    {
        if (! in_array($tab, FeedbackAccess::viewableOpinionTabs(Auth::user()), true)) {
            return;
        }

        $current     = $this->activeTabs();
        $this->types = in_array($tab, $current, true)
            ? array_values(array_diff($current, [$tab]))
            : [...$current, $tab];
        $this->expanded = [];
    }

    public function clearTypes(): void
    {
        $this->types    = [];
        $this->expanded = [];
    }

    public function toggleExpanded(string $key): void
    {
        [$tab, $status] = array_pad(explode(':', $key, 2), 2, '');

        if (! in_array($tab, FeedbackAccess::viewableOpinionTabs(Auth::user()), true) || ! in_array($status, OpinionActions::SETTABLE, true)) {
            return;
        }

        $this->expanded = in_array($key, $this->expanded, true)
            ? array_values(array_diff($this->expanded, [$key]))
            : [...$this->expanded, $key];
    }

    /** أفكار التطوير بلا مقر ولا محافظة — تُخفى المنسدلتان حين تكون النوع الوحيد المختار. */
    public function showsOfficeFilters(): bool
    {
        return $this->activeTabs() !== ['idea'];
    }

    /* ── التصدير: الأنواع المختارة (أو كلها) بفلتر الحالة ── */

    protected function exportBaseName(): string
    {
        $tabs = $this->activeTabs();

        return 'feedback-opinion-actions-'.(count($tabs) === 1 ? $tabs[0] : 'all');
    }

    protected function exportParams(): array
    {
        $params = $this->filterSet()->toQuery();

        if ($this->activeTabs() !== []) {
            $params['types'] = implode(',', $this->activeTabs());
        }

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
        return Report::acted($this->filterSet(), Auth::user(), 1, $this->activeTabs(), $this->status)['total'] === 0;
    }

    public function excelExport(): object
    {
        $summary = Report::only(Report::summary($this->filterSet(), Auth::user()), $this->activeTabs());

        return new FeedbackOpinionActionsExport(
            $summary,
            Report::acted($this->filterSet(), Auth::user(), null, $this->activeTabs(), $this->status)['rows'],
            $this->exportPersonal,
        );
    }

    public function render()
    {
        $filters = $this->filterSet();
        $summary = Report::summary($filters, Auth::user());
        $selected = $this->activeTabs();

        // مجموعة لكل نوعٍ فيه إجراءات، وفي كلٍّ «منتهٍ» ثم «قيد الإجراء» بأحدث الآراء و«عرض المزيد»
        $groups = [];

        foreach ($selected !== [] ? $selected : array_keys($summary) as $tab) {
            foreach (self::STATUS_ORDER as $status) {
                if ($this->status !== '' && $this->status !== $status) {
                    continue;
                }

                $query = Report::actedQuery($filters, Auth::user(), $tab, $status);
                $count = (clone $query)->count();

                if ($count === 0) {
                    continue;
                }

                $key   = $tab.':'.$status;
                $limit = in_array($key, $this->expanded, true) ? self::EXPANDED : self::PREVIEW;
                $rows  = $query->limit($limit)->get()->map(fn ($row) => OpinionsQuery::hydrate($row));

                $groups[$tab][$status] = [
                    'key'      => $key,
                    'count'    => $count,
                    'rows'     => Report::withActions($rows),
                    'expanded' => $limit === self::EXPANDED,
                    'more'     => $count > $limit || ($limit === self::EXPANDED && $count > self::PREVIEW),
                ];
            }
        }

        return view('livewire.feedback-results.opinion-actions-report', [
            'summary'  => $summary,                                   // كل الأنواع: لعدّادات المنسدلة
            'shown'    => Report::only($summary, $selected),         // ما يعرضه الملخص (يتبع فلتر النوع)
            'totals'   => Report::totals(Report::only($summary, $selected)),
            'groups'   => $groups,
            'selected' => $selected,
        ]);
    }
}
