<?php

namespace App\Livewire\FeedbackResults;

use App\Exports\FeedbackOpinionActionsExport;
use App\Livewire\FeedbackResults\Concerns\WithFeedbackExport;
use App\Livewire\FeedbackResults\Concerns\WithFeedbackFilters;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\OpinionActionFilter;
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

    /** فلتر الإجراء: مَن كتبه (معرّف) وفترة تاريخه — غير تاريخ الرأي. */
    #[Url(as: 'by', except: '')]
    public string $actionBy = '';

    #[Url(as: 'afrom', except: '')]
    public string $actionFrom = '';

    #[Url(as: 'ato', except: '')]
    public string $actionTo = '';

    /** المقرات المختارة (معرّفات) — بلا ارتباطٍ بالمحافظة؛ تُصفّى بنطاق المستخدم عند القراءة. */
    #[Url(as: 'offices', except: [])]
    public array $offices = [];

    /** بحث منتقي المقرات — لا تُحمَّل قائمةٌ قبل الكتابة. */
    public string $pickerSearch = '';

    /** أقصى نتائج بحثٍ تُعرض. */
    private const PICKER_LIMIT = 15;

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

    public function updatedActionBy(): void
    {
        $this->expanded = [];
    }

    public function actionFilter(): OpinionActionFilter
    {
        return OpinionActionFilter::fromInput($this->actionBy, $this->actionFrom, $this->actionTo);
    }

    /** كتبة الإجراءات (للمنسدلة) — مَن كتب إجراءً باقياً، بأسمائهم. */
    public function writers()
    {
        return \App\Models\User::whereIn('id', \App\Models\OpinionAction::whereNull('deleted_at')->select('user_id'))
            ->orderBy('name')->get(['id', 'name']);
    }

    public function resetActionFilters(): void
    {
        $this->reset('actionBy', 'actionFrom', 'actionTo');
        $this->expanded = [];
    }

    public function showsOfficeSelect(): bool
    {
        return false;
    }

    protected function pickedOfficeIds(): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter(
            $this->offices, fn ($v) => is_scalar($v) && ctype_digit((string) $v) && (int) $v > 0
        ))));

        $allowed = $this->scopedGovernorateIds();

        if ($ids === [] || $allowed === null) {
            return $ids;
        }

        // ⚠️ المعرّف يصل من المتصفح: المقر خارج محافظات المستخدم يسقط
        return \App\Models\Office::withTrashed()->whereIn('id', $ids)->whereIn('governorate_id', $allowed)->pluck('id')->all();
    }

    public function updatedOffices(): void
    {
        $this->offices  = $this->pickedOfficeIds();
        $this->expanded = [];
    }

    public function toggleOffice(int $id): void
    {
        $current = $this->pickedOfficeIds();
        $this->offices = in_array($id, $current, true)
            ? array_values(array_diff($current, [$id]))
            : [...$current, $id];
        $this->offices  = $this->pickedOfficeIds();
        $this->expanded = [];
    }

    public function clearOffices(): void
    {
        $this->offices      = [];
        $this->pickerSearch = '';
        $this->expanded     = [];
    }

    /** المقرات المختارة بأسمائها ومحافظاتها (شارات تحت الزر). */
    public function pickedOffices()
    {
        $ids = $this->pickedOfficeIds();

        return $ids === [] ? collect() : \App\Models\Office::withTrashed()->with('governorate:id,name')
            ->whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'governorate_id', 'deleted_at']);
    }

    /** نتائج البحث من السيرفر: لا شيء قبل الكتابة، وسقفٌ للعدد، ضمن نطاق المستخدم، بلا المختار. */
    public function pickerResults()
    {
        $term = \App\Support\ArabicText::normalize($this->pickerSearch);

        if ($term === '') {
            return collect();
        }

        $allowed = $this->scopedGovernorateIds();

        return \App\Models\Office::withTrashed()->with('governorate:id,name')
            ->when($allowed !== null, fn ($q) => $q->whereIn('governorate_id', $allowed))
            ->whereRaw(\App\Support\ArabicText::sqlNormalize('name').' LIKE ?', ['%'.$term.'%'])
            ->whereNotIn('id', $this->pickedOfficeIds())
            ->orderByRaw('deleted_at IS NOT NULL')->orderBy('name')
            ->limit(self::PICKER_LIMIT)->get(['id', 'name', 'governorate_id', 'deleted_at']);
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

        return $params + $this->actionFilter()->toQuery();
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
        return Report::acted($this->filterSet(), Auth::user(), 1, $this->activeTabs(), $this->status, $this->actionFilter())['total'] === 0;
    }

    public function excelExport(): object
    {
        $summary = Report::forStatus(Report::only(Report::summary($this->filterSet(), Auth::user()), $this->activeTabs()), $this->status);

        return new FeedbackOpinionActionsExport(
            $summary,
            Report::acted($this->filterSet(), Auth::user(), null, $this->activeTabs(), $this->status, $this->actionFilter())['rows'],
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

                $query = Report::actedQuery($filters, Auth::user(), $tab, $status, $this->actionFilter());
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
                    'rows'     => Report::withActions($rows, $this->actionFilter()),
                    'expanded' => $limit === self::EXPANDED,
                    'more'     => $count > $limit || ($limit === self::EXPANDED && $count > self::PREVIEW),
                ];
            }
        }

        return view('livewire.feedback-results.opinion-actions-report', [
            'summary'  => $summary,                                   // كل الأنواع: لعدّادات المنسدلة
            'shown'    => Report::forStatus(Report::only($summary, $selected), $this->status),   // ما يعرضه الملخص: يتبع فلترَي النوع والحالة
            'totals'   => Report::totals(Report::forStatus(Report::only($summary, $selected), $this->status)),
            'writers'  => $this->writers(),
            'pickedOffices' => $this->pickedOffices(),
            'pickerResults' => $this->pickerResults(),
            'groups'   => $groups,
            'selected' => $selected,
        ]);
    }
}
