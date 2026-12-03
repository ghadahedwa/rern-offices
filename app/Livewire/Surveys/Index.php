<?php

namespace App\Livewire\Surveys;

use App\Models\Survey;
use App\Support\ArabicText;
use App\Support\Surveys\SurveyResponsesQuery;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * قائمة الاستبيانات (إدارة النظام) — صاحب `surveys.manage`.
 * الحذف للمسودّة وحدها (لا ردود لها)، والمنشور يُنسخ منه استبيانٌ جديد ولا يُعدَّل.
 */
#[Layout('layouts.app')]
#[Title('الاستبيانات')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public bool $showDelete = false;
    public ?int $deletingId = null;
    public string $deletingLabel = '';
    public string $deletingWarning = '';

    public function mount(): void
    {
        // المدير يبني، وصاحب الردود يطالع استبيانات أدواره — والإجراءات (نسخ · حذف) للمدير وحده بـguard()
        abort_unless(Survey::canOpenList(Auth::user()), 403);
    }

    /** الحارس في كل إجراء لا في `mount` وحدها — النداء يصل في طلب مستقل */
    private function guard(): void
    {
        abort_unless(Survey::canManage(Auth::user()), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function duplicate(int $id): void
    {
        $this->guard();

        $copy = Survey::findOrFail($id)->duplicate(Auth::user());

        Flux::toast(variant: 'success', text: __('home.sv_copied'));
        $this->redirect(route('surveys.edit', $copy), navigate: true);
    }

    public function askDelete(int $id): void
    {
        $this->guard();

        $survey = Survey::findOrFail($id);
        if (! $survey->isDraft()) {
            return;
        }

        $this->deletingId      = $survey->id;
        $this->deletingLabel   = $survey->title;
        $this->deletingWarning = __('home.sv_delete_warning');
        $this->showDelete      = true;
    }

    public function deleteRow(): void
    {
        $this->guard();

        // ⚠️ لا يُنفَّذ إجراءٌ لم يُطلب تأكيده — النداء يصل بلا مودال
        if (! $this->showDelete || ! $this->deletingId) {
            return;
        }

        $survey = Survey::findOrFail($this->deletingId);
        // ⚠️ المسودّة وحدها — المنشور والمغلق لهما ردود، والفحص هنا لا في القالب
        abort_unless($survey->isDraft(), 403);
        $survey->delete();

        $this->reset('deletingId', 'deletingLabel', 'deletingWarning', 'showDelete');
        Flux::toast(variant: 'success', text: __('home.sv_deleted'));
    }

    public function render()
    {
        $user    = Auth::user();
        $manager = Survey::canManage($user);

        $surveys = Survey::query()
            // غير المدير يرى ما أُسند لأدواره وحده
            ->when(! $manager, fn ($q) => $q->responsesViewableBy($user))
            ->withCount(['questions', 'responses'])
            ->withMax('responses', 'created_at')
            ->when($this->search, fn ($q) => $q->whereRaw(
                ArabicText::sqlNormalize('title').' LIKE ?',
                ['%'.ArabicText::normalize($this->search).'%']
            ))
            ->orderByRaw("CASE status WHEN 'published' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")
            ->latest('id')
            ->paginate(25);

        // ⚠️ العدد للسوبر أدمن كما هو، ولغيره بنطاقه (SurveyResponsesQuery) — العدد الكلّي يكشف ردود محافظاتٍ ليست له
        if (! $user->hasRole('super-admin')) {
            $surveys->getCollection()->each(function (Survey $survey) use ($user) {
                $survey->responses_count = $survey->isDraft() ? 0
                    : SurveyResponsesQuery::fromInput($survey, [])->query($user)->count();
            });
        }

        return view('livewire.surveys.index', ['surveys' => $surveys, 'manager' => $manager]);
    }
}
