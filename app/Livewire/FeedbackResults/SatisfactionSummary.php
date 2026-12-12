<?php

namespace App\Livewire\FeedbackResults;

use App\Exports\FeedbackSatisfactionExport;
use App\Livewire\FeedbackResults\Concerns\WithBulkDelete;
use App\Livewire\FeedbackResults\Concerns\WithFeedbackExport;
use App\Livewire\FeedbackResults\Concerns\WithFeedbackFilters;
use App\Livewire\FeedbackResults\Concerns\WithFeedbackSorting;
use App\Models\FeedbackSatisfaction;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\FeedbackFilterSet;
use App\Support\FeedbackResults\SatisfactionQuery;
use App\Support\FeedbackResults\SatisfactionReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * «مدى رضا المواطن» — تقرير كارت «مدى رضائك بشكل عام».
 * الأرقام كلها من SatisfactionReport، والقائمة والحذف والتصدير من SatisfactionQuery نفسه — فلا يخالف
 * ملفٌّ أو حذفٌ ما تعرضه الشاشة. صاحب `feedback.view` بنطاق محافظاته (الكارت بمحافظة ومقر)، بفلاتر
 * المحافظة والمقر والفترة المشتركة، وتفصيل بالمحافظة والمقر، وقائمة بالتقييمات بحذف جماعي إلى سلة.
 */
#[Layout('layouts.app')]
#[Title('مدى رضا المواطن')]
class SatisfactionSummary extends Component
{
    use WithBulkDelete, WithFeedbackExport, WithFeedbackFilters, WithFeedbackSorting, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        abort_unless(FeedbackAccess::canView(Auth::user()), 403);
    }

    /** لا هوية في هذا الكارت (لا اسم ولا رقم قومي) — فلتر الهوية لا معنى له. */
    public function showsIdentityFilter(): bool
    {
        return false;
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    protected function sortableColumns(): array
    {
        return SatisfactionQuery::SORTABLE;
    }

    /** التاريخ يصل من الرابط: التالف يُهمَل (وإلا ظنّ المدير أن الفلتر مطبَّق وهو لا يعمل)، والمقلوب يُعدَّل. */
    private function validDate(string $value): ?string
    {
        return FeedbackFilterSet::parse($value)?->toDateString();
    }

    /** @return array{0: ?string, 1: ?string} */
    private function range(): array
    {
        $from = $this->validDate($this->from);
        $to = $this->validDate($this->to);

        return $from && $to && $from > $to ? [$to, $from] : [$from, $to];
    }

    /* ── الحذف الجماعي: الاستعلام نفسه الذي تعرضه القائمة ── */

    protected function bulkModel(): string
    {
        return FeedbackSatisfaction::class;
    }

    protected function bulkSubject(): string
    {
        return __('home.fr_type_satisfaction');
    }

    protected function bulkQuery(): Builder
    {
        [$from, $to] = $this->range();
        $filters = $this->filterSet();

        return SatisfactionQuery::build($from, $to, $filters->governorateId, $filters->officeId, Auth::user(), $this->search, $this->viewingTrash());
    }

    /* ── التصدير ── */

    protected function exportBaseName(): string
    {
        return 'feedback-satisfaction';
    }

    protected function pdfRouteName(): ?string
    {
        return 'feedback-results.satisfaction.pdf';
    }

    protected function exportIsEmpty(): bool
    {
        return $this->bulkQuery()->count() === 0;
    }

    /** Excel: صفّ لكل تقييم (الهاتف بخانة التصدير)، بنفس فلاتر الشاشة وترتيبها. */
    public function excelExport(): object
    {
        return new FeedbackSatisfactionExport($this->applySorting($this->bulkQuery()), $this->exportPersonal);
    }

    public function render()
    {
        [$from, $to] = $this->range();
        $filters = $this->filterSet();

        $rows = $this->bulkQuery()
            ->with(['office:id,name,deleted_at', 'governorate:id,name'])
            ->tap(fn ($q) => $this->applySorting($q))
            ->paginate(15);

        return view('livewire.feedback-results.satisfaction-summary',
            (new SatisfactionReport($from, $to, $filters->governorateId, $filters->officeId, Auth::user()))->all() + [
                'from' => $from,
                'to'   => $to,
                'rows' => $rows,
            ]);
    }
}
