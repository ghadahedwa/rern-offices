<?php

namespace App\Livewire\Surveys;

use App\Exports\SurveyResponsesExport;
use App\Livewire\Concerns\WithPerPage;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\Survey;
use App\Support\ArabicText;
use App\Support\OfficeScope;
use App\Support\Surveys\SurveyResponsesQuery;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

/**
 * ردود استبيان (المرحلة ب): جدولٌ بصفّ تفاصيل تحت كل رد · فلاتر المحافظة والمقر والفترة والبحث في الرابط ·
 * Excel بورقتين · PDF. الاستعلام من `SurveyResponsesQuery` (الشاشة والملفّان معاً).
 *
 * ⚠️ الحارس `Survey::canViewResponses` في mount **وفي التصدير** (طلبٌ مستقل)، والنطاق في الاستعلام.
 */
#[Layout('layouts.app')]
#[Title('ردود الاستبيان')]
class Responses extends Component
{
    use WithPagination, WithPerPage;

    #[Locked]
    public int $surveyId;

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

    /** الرد المفتوح صفّ تفاصيله تحت سطره */
    public ?int $expanded = null;

    public function mount(Survey $survey): void
    {
        abort_if($survey->isDraft(), 404);
        abort_unless($survey->canViewResponses(Auth::user()), 403);

        $this->surveyId = $survey->id;
    }

    #[Computed]
    public function survey(): Survey
    {
        return Survey::findOrFail($this->surveyId);
    }

    #[Computed]
    public function questions()
    {
        return $this->survey->questions()->get();
    }

    public function toggle(int $id): void
    {
        $this->expanded = $this->expanded === $id ? null : $id;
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

    public function filters(): SurveyResponsesQuery
    {
        return SurveyResponsesQuery::fromInput($this->survey, [
            'q' => $this->search, 'gov' => $this->governorate, 'office' => $this->office,
            'from' => $this->from, 'to' => $this->to,
        ]);
    }

    /** محافظات المستخدم (السوبر أدمن: الكل) — قائمة الفلتر لا تسرّب ما ليس له */
    public function governorateOptions()
    {
        $user = Auth::user();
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

        return OfficeScope::apply(Office::query(), Auth::user())
            ->where('governorate_id', (int) $this->governorate)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw(ArabicText::sqlNormalize('name').' LIKE ?', ['%'.$term.'%'])
                ->when(ctype_digit($this->office), fn ($s) => $s->orWhere('id', (int) $this->office))))
            ->orderBy('name')->get(['id', 'name']);
    }

    public function exportExcel()
    {
        // ⚠️ يُعاد الفحص: الصلاحية قد تُسحب والصفحة مفتوحة
        abort_unless($this->survey->canViewResponses(Auth::user()), 403);

        return Excel::download(
            new SurveyResponsesExport($this->filters(), Auth::user()),
            'survey-'.$this->surveyId.'-responses-'.now()->format('Ymd').'.xlsx',
        );
    }

    public function render()
    {
        $user    = Auth::user();
        $filters = $this->filters();

        return view('livewire.surveys.responses', [
            'responses' => $filters->ordered($user)->paginate($this->perPage()),
            'total'     => $filters->query($user)->count(),
            'filtered'  => $filters->isFiltered(),
            'pdfUrl'    => route('surveys.responses.pdf', ['survey' => $this->surveyId] + $filters->toQueryString()),
            'canManage' => Survey::canManage($user),
        ]);
    }
}
