<?php

namespace App\Livewire\Surveys;

use App\Models\Survey;
use App\Models\SurveyAnswer;
use App\Models\SurveyQuestion;
use App\Support\ArabicDigits;
use App\Support\FieldVisitLink;
use App\Support\Surveys\QuestionTypes;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Role;

/**
 * بناء الاستبيان (إنشاء وتعديل بالمكوّن نفسه): الإعدادات يميناً والأسئلة في المنتصف، والسؤال يُعدَّل
 * في مكانه. الأسئلة تعيش في حالة المكوّن وتُكتب كلها عند «حفظ المسودّة» أو «نشر».
 *
 * ⚠️ **الإعدادات** (العنوان · الجمهور · التكرار · البيانات الثلاث · الأدوار) تُعدَّل في المسودّة وحدها (`guardEditable()`).
 * ⚠️ **الأسئلة بعد النشر** (طلب المستخدمة 2026-12-07 «اللي عايزة أضيفه مش أشيله»): القاعدة **بالسؤال لا بالاستبيان** —
 *    السؤال **الذي عليه إجابات** لا يُحذف ولا يتغيّر نصّه ولا نوعه ولا إجباريّته ولا حدّاه ولا خياراته الموجودة، ويقبل
 *    **ترتيباً وخياراً جديداً** فقط؛ وما لا إجابة عليه حرٌّ كالمسودّة. أضف سؤالاً · أضف خياراً · رتّب · أضف عنوان قسم.
 *    والقاعدة **تُطبَّق في `persist()` من الجدول لا من المتصفح** (الزرّ المخفي لا يمنع نداءً يصل) — ما يُدسّ يُتجاهل بصمت
 *    فلا يضيع شيء. لتعديل المقفول: «نسخة جديدة».
 * ⚠️ الأنواع والقواعد من `QuestionTypes` وحده.
 */
#[Layout('layouts.app')]
#[Title('بناء الاستبيان')]
class Builder extends Component
{
    public const MAX_QUESTIONS = 100;
    public const MAX_OPTIONS = 50;

    #[Locked]
    public ?int $surveyId = null;

    public string $title = '';
    public string $intro = '';
    public string $audience = Survey::AUDIENCE_INTERNAL;
    /** الافتراضي «مرة لكل مقر» (طلب المستخدمة 2026-12-07) — كالزيارة الميدانية؛ وهو يفرض سؤال المحافظة والمقر */
    public string $dedupe = Survey::DEDUPE_OFFICE;
    /** الافتراضي مفعَّل مع «مرة لكل مقر» (كالزيارة الميدانية) — ويتبادلان التعديل: انظر toggleOffice/setDedupe */
    public bool $asks_office = true;
    public bool $asks_name = false;
    public bool $asks_visit_date = false;
    /** يظهر كارتاً في بوابة المقرات — للعام وحده، ومفتاحُ ظهورٍ يُحفظ فوراً حتى بعد النشر (togglePortal) */
    public bool $in_portal = false;

    /** @var list<int|string> الأدوار التي ترى الردود */
    public array $roleIds = [];

    /** @var list<int|string> الأدوار التي يُطلب منها ملء الاستبيان الداخلي — الفارغ = الكل */
    public array $fillerRoleIds = [];

    /**
     * @var list<array{uid: string, id: ?int, type: string, label: string, help: string, required: bool,
     *                  options: list<array{key: string, label: string}>, min: string, max: string}>
     */
    public array $questions = [];

    /** نافذة تأكيد النشر */
    public bool $confirmingPublish = false;

    /** حالة السؤال المفتوح عند فتحه — يرجع إليها «إلغاء» (يكتبها الخادم وحده) */
    #[Locked]
    public ?array $editingSnapshot = null;

    /** المفتوح سؤالٌ أُضيف أو نُسخ لتوّه ولم يُغلق بعد — «إلغاء» يحذفه بدل أن يرجعه */
    #[Locked]
    public bool $editingIsNew = false;

    /** سؤالٌ عليه إجابات ينتظر تأكيد السوبر أدمن لحذفه (uid) */
    #[Locked]
    public ?string $deletingUid = null;

    /** السؤال المفتوح للتعديل (uid) */
    public ?string $editing = null;

    #[Locked]
    public int $nextUid = 1;

    public function mount(?Survey $survey = null): void
    {
        $this->guard();

        if (! $survey?->exists) {
            return;
        }

        $this->surveyId    = $survey->id;
        $this->title       = $survey->title;
        $this->intro       = (string) $survey->intro;
        $this->audience    = $survey->audience;
        $this->dedupe      = $survey->dedupe;
        $this->asks_office = $survey->asks_office;
        $this->asks_name = $survey->asks_name;
        $this->asks_visit_date = $survey->asks_visit_date;
        $this->in_portal = $survey->in_portal;
        $this->roleIds     = $survey->roles()->pluck('roles.id')->map(fn ($id) => (string) $id)->all();
        $this->fillerRoleIds = $survey->fillerRoles()->pluck('roles.id')->map(fn ($id) => (string) $id)->all();

        $this->loadQuestions($survey);
    }

    /** أسئلة الاستبيان من الجدول إلى الحالة (عند الفتح، وبعد حفظ التعديلات ليُرى المحفوظ فعلاً لا ما وصل من المتصفح) */
    private function loadQuestions(Survey $survey): void
    {
        $this->questions = [];

        foreach ($survey->questions()->get() as $question) {
            $this->questions[] = [
                'uid'      => 'q'.$this->nextUid++,
                'id'       => $question->id,
                'type'     => $question->type,
                'label'    => $question->label,
                'help'     => (string) $question->help,
                'required' => $question->required,
                'options'  => $question->options ?? [],
                'min'      => isset($question->settings['min']) ? (string) $question->settings['min'] : '',
                'max'      => isset($question->settings['max']) ? (string) $question->settings['max'] : '',
            ];
        }
    }

    private function guard(): void
    {
        abort_unless(Survey::canManage(Auth::user()), 403);
    }

    #[Computed]
    public function survey(): ?Survey
    {
        return $this->surveyId ? Survey::find($this->surveyId) : null;
    }

    /** المسودّة (أو الجديد) وحدها تُعدَّل **إعداداتها** */
    public function isEditable(): bool
    {
        return ! $this->survey || $this->survey->isDraft();
    }

    /** منشورٌ أو مغلق: تُقبل إضافة الأسئلة والخيارات والترتيب فقط (لا الإعدادات) */
    public function isAdditive(): bool
    {
        return (bool) $this->survey && ! $this->survey->isDraft();
    }

    private function guardEditable(): void
    {
        $this->guard();
        abort_unless($this->isEditable(), 403);
    }

    /** معرّفات الأسئلة التي عليها إجابات — **من الجدول في كل طلب**؛ هي المقفولة بعد النشر */
    #[Computed]
    public function answeredIds(): array
    {
        return $this->surveyId ? $this->answeredIdsFor($this->surveyId) : [];
    }

    private function answeredIdsFor(int $surveyId): array
    {
        return SurveyAnswer::query()
            ->whereIn('question_id', SurveyQuestion::where('survey_id', $surveyId)->select('id'))
            ->distinct()->pluck('question_id')->map(fn ($id) => (int) $id)->all();
    }

    /** مفاتيح الخيارات المحفوظة لكل سؤال — الخيار المحفوظ في سؤالٍ مقفول لا يُحذف ولا يُعدَّل */
    #[Computed]
    public function savedOptionKeys(): array
    {
        if (! $this->surveyId) {
            return [];
        }

        return SurveyQuestion::where('survey_id', $this->surveyId)->get(['id', 'options'])
            ->mapWithKeys(fn ($q) => [$q->id => array_column($q->options ?? [], 'key')])->all();
    }

    /** السؤال المعروض (بمعرّفه المحفوظ) مقفولٌ؟ — لا يُسأل عنه في المسودّة (لا ردود) */
    public function questionLocked(?int $questionId): bool
    {
        return $questionId !== null && in_array($questionId, $this->answeredIds, true);
    }

    #[Computed]
    public function roles()
    {
        return Role::where('name', '!=', 'super-admin')->orderBy('name')->get(['id', 'name']);
    }

    // ── المحافظة والمقر ومنع التكرار: يتبادلان التعديل بلا مفتاحٍ مقفول ──
    // (طلب المستخدمة 2026-12-07: المفتاح المقفول «إجباري مع مرة لكل مقر» لبسٌ — لا يُفكّ إلا بتغيير التكرار)

    /** قفل المحافظة والمقر وهو «مرة لكل مقر» يُرجع التكرار إلى «بلا قفل» — لا مقر ليُقفل عليه */
    public function toggleOffice(): void
    {
        $this->guardEditable();

        $this->asks_office = ! $this->asks_office;
        if (! $this->asks_office && $this->dedupe === Survey::DEDUPE_OFFICE) {
            $this->dedupe = Survey::DEDUPE_NONE;
        }
    }

    /** اختيار «مرة لكل مقر» يفعّل المحافظة والمقر — القيمة تصل من المتصفح فتُفحص بالقائمة البيضاء */
    public function setDedupe(string $value): void
    {
        $this->guardEditable();

        if (! in_array($value, Survey::DEDUPES, true)) {
            return;
        }

        $this->dedupe = $value;
        if ($value === Survey::DEDUPE_OFFICE) {
            $this->asks_office = true;
        }
    }

    /**
     * «يظهر في بوابة المقرات»: في المسودّة حالةٌ تُحفظ مع المسودّة، وفي المنشور/المغلق **مفتاحُ ظهورٍ لا إعدادُ بنية** فيُحفظ فوراً
     * (إعدادات الاستبيان الأخرى مقفولة). ⚠️ الجمهور يُقرأ من الجدول لا من الحالة — خاصيةٌ عامة يمرّ بها المتصفح فتُزوَّر،
     * فلا يُفعَّل لاستبيانٍ داخلي بتزوير `audience`.
     */
    public function togglePortal(): void
    {
        $this->guard();

        if ($this->isAdditive()) {
            $survey = Survey::findOrFail($this->surveyId);
            if (! $survey->isPublic()) {
                return;
            }
            $survey->update(['in_portal' => ! $survey->in_portal]);
            $this->in_portal = $survey->in_portal;
            unset($this->survey);
            Flux::toast(variant: 'success', text: $survey->in_portal ? __('home.sv_portal_on') : __('home.sv_portal_off'));

            return;
        }

        if ($this->audience === Survey::AUDIENCE_PUBLIC) {
            $this->in_portal = ! $this->in_portal;
        }
    }

    // ── الأسئلة ──

    public function addQuestion(string $type): void
    {
        $this->guard();

        if (! QuestionTypes::exists($type) || count($this->questions) >= self::MAX_QUESTIONS) {
            return;
        }

        $uid = 'q'.$this->nextUid++;
        $this->questions[] = [
            'uid'      => $uid,
            'id'       => null,
            'type'     => $type,
            'label'    => '',
            'help'     => '',
            'required' => false,
            'options'  => QuestionTypes::hasOptions($type)
                ? [['key' => 'o1', 'label' => ''], ['key' => 'o2', 'label' => '']]
                : [],
            'min'      => '',
            'max'      => '',
        ];
        $this->editing = $uid;
        $this->editingSnapshot = null;
        $this->editingIsNew = true;
    }

    public function edit(string $uid): void
    {
        // فتح سؤالٍ آخر دون «تم» على المفتوح = إلغاؤه (لا يبقى تعديلٌ لم يُؤكَّد)
        if ($this->editing !== null && $this->editing !== $uid) {
            $this->cancelEditing();
        }

        $index = $this->indexOf($uid);
        $this->editing = $index === null ? null : $uid;
        $this->editingSnapshot = $index === null ? null : $this->questions[$index];
        $this->editingIsNew = false;
    }

    /** «إلغاء»: السؤال الجديد/المنسوخ يُحذف، وغيره يرجع لما كان عند فتحه */
    public function cancelEditing(): void
    {
        $index = $this->editing === null ? null : $this->indexOf($this->editing);

        if ($index !== null) {
            if ($this->editingIsNew) {
                array_splice($this->questions, $index, 1);
            } elseif ($this->editingSnapshot !== null && ($this->editingSnapshot['uid'] ?? null) === $this->editing) {
                $this->questions[$index] = $this->editingSnapshot;
            }
        }

        $this->editing = null;
        $this->editingSnapshot = null;
        $this->editingIsNew = false;
        $this->resetValidation();
    }

    /** «تم»: لا تُغلق البطاقة وعنوانها (أو أحد خياراتها) فارغ — تظهر الرسالة وتبقى مفتوحة */
    public function doneEditing(): void
    {
        $index = $this->editing === null ? null : $this->indexOf($this->editing);

        if ($index !== null) {
            $question = $this->questions[$index];
            $rules = ["questions.$index.label" => ['required', 'string', 'max:500']];
            if (QuestionTypes::hasOptions($question['type'] ?? '')) {
                $rules["questions.$index.options.*.label"] = ['required', 'string', 'max:200', 'distinct'];
            }
            $attributes = [
                "questions.$index.label"                => __('home.sv_attr_label', ['n' => $index + 1]),
                "questions.$index.options.*.label"      => __('home.sv_attr_option', ['n' => $index + 1]),
            ];

            try {
                $this->validate($rules, [], $attributes);
            } catch (ValidationException $e) {
                Flux::toast(variant: 'warning', text: __('home.sv_done_incomplete'));

                throw $e;
            }
        }

        $this->editing = null;
        $this->editingSnapshot = null;
        $this->editingIsNew = false;
    }

    public function removeQuestion(string $uid): void
    {
        $this->guard();

        $index = $this->indexOf($uid);
        if ($index === null) {
            return;
        }

        // سؤالٌ عليه إجابات لا يُحذف من هنا (وإلا ضاعت) — حذفه للسوبر أدمن وحده بالتأكيد (confirmRemoveAnswered)
        if ($this->questionLocked($this->questions[$index]['id'] ?? null)) {
            if (Auth::user()?->hasRole('super-admin')) {
                $this->deletingUid = $uid;
            } else {
                Flux::toast(variant: 'warning', text: __('home.sv_q_locked_delete'));
            }

            return;
        }

        array_splice($this->questions, $index, 1);
        if ($this->editing === $uid) {
            $this->editing = null;
        }
        $this->resetValidation();
    }

    /** عدد الإجابات التي ستُحذف مع السؤال المنتظر تأكيد حذفه (للنافذة) */
    #[Computed]
    public function deletingAnswersCount(): int
    {
        $index = $this->deletingUid === null ? null : $this->indexOf($this->deletingUid);
        $id = $index === null ? null : ($this->questions[$index]['id'] ?? null);

        return $id ? SurveyAnswer::where('question_id', $id)->count() : 0;
    }

    /**
     * حذف سؤالٍ عليه إجابات — للسوبر أدمن وحده، ويُحذف السؤال وإجاباته **فوراً ونهائياً** (الحذف يتتالى في الجدول).
     * ⚠️ السوبر أدمن يُفحص هنا من جديد، والسؤال يُقرأ مقصوراً على أسئلة هذا الاستبيان.
     */
    public function confirmRemoveAnswered(): void
    {
        $this->guard();
        abort_unless(Auth::user()?->hasRole('super-admin'), 403);

        $uid = $this->deletingUid;
        $this->deletingUid = null;
        $index = $uid === null ? null : $this->indexOf($uid);
        $id = $index === null ? null : ($this->questions[$index]['id'] ?? null);
        if (! $id || ! $this->surveyId) {
            return;
        }

        DB::transaction(function () use ($id) {
            Survey::lockForUpdate()->findOrFail($this->surveyId)->questions()->whereKey($id)->delete();
        });

        array_splice($this->questions, $index, 1);
        if ($this->editing === $uid) {
            $this->editing = null;
        }
        unset($this->answeredIds, $this->savedOptionKeys, $this->deletingAnswersCount);
        $this->resetValidation();
        Flux::toast(variant: 'success', text: __('home.sv_q_deleted_with_answers'));
    }

    public function cancelRemoveAnswered(): void
    {
        $this->deletingUid = null;
    }

    public function duplicateQuestion(string $uid): void
    {
        $this->guard();

        $index = $this->indexOf($uid);
        if ($index === null || count($this->questions) >= self::MAX_QUESTIONS) {
            return;
        }
        // النسخة تأخذ النوع والخيارات والإجبارية وحدها — العنوان والشرح فارغان ليكتب لها الباني ما يخصّها
        $copy = ['uid' => 'q'.$this->nextUid++, 'id' => null, 'label' => '', 'help' => ''] + $this->questions[$index];
        array_splice($this->questions, $index + 1, 0, [$copy]);
        $this->editing = $copy['uid'];
        $this->editingSnapshot = null;
        $this->editingIsNew = true;
        $this->resetValidation();
    }

    public function move(string $uid, int $direction): void
    {
        $this->guard();

        $index = $this->indexOf($uid);
        $target = $index === null ? null : $index + ($direction < 0 ? -1 : 1);
        if ($target === null || $target < 0 || $target >= count($this->questions)) {
            return;
        }
        [$this->questions[$index], $this->questions[$target]] = [$this->questions[$target], $this->questions[$index]];
        $this->resetValidation();
    }

    public function addOption(string $uid): void
    {
        $this->guard();

        $index = $this->indexOf($uid);
        if ($index === null || ! QuestionTypes::hasOptions($this->questions[$index]['type'])
            || count($this->questions[$index]['options']) >= self::MAX_OPTIONS) {
            return;
        }

        $this->questions[$index]['options'][] = ['key' => $this->nextOptionKey($this->questions[$index]['options']), 'label' => ''];
    }

    public function removeOption(string $uid, int $optionIndex): void
    {
        $this->guard();

        $index = $this->indexOf($uid);
        if ($index === null || ! isset($this->questions[$index]['options'][$optionIndex])) {
            return;
        }

        // خيارٌ محفوظٌ في سؤالٍ عليه إجابات لا يُحذف — يُحذف ما أُضيف ولم يُحفظ بعد
        $question = $this->questions[$index];
        $savedKeys = $this->savedOptionKeys[$question['id'] ?? 0] ?? [];
        if ($this->questionLocked($question['id'] ?? null) && in_array($question['options'][$optionIndex]['key'] ?? null, $savedKeys, true)) {
            return;
        }

        array_splice($this->questions[$index]['options'], $optionIndex, 1);
        $this->resetValidation();
    }

    /** مفتاحٌ لم يُستعمل في السؤال — المفاتيح لا يُعاد استعمالها فلا يرث خيارٌ جديد معنى محذوف */
    private function nextOptionKey(array $options): string
    {
        $max = 0;
        foreach ($options as $option) {
            if (preg_match('/^o(\d+)$/', (string) ($option['key'] ?? ''), $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return 'o'.($max + 1);
    }

    private function indexOf(string $uid): ?int
    {
        foreach ($this->questions as $i => $question) {
            if (($question['uid'] ?? null) === $uid) {
                return $i;
            }
        }

        return null;
    }

    // ── الحفظ والنشر ──

    public function saveDraft(): void
    {
        $this->guardEditable();

        $this->validateSurvey(publishing: false);
        $isNew = ! $this->surveyId;
        $survey = $this->persist();

        Flux::toast(variant: 'success', text: __('home.sv_saved'));

        if ($isNew) {
            $this->redirect(route('surveys.edit', $survey), navigate: true);

            return;
        }
        $this->editing = null;
    }

    /**
     * «حفظ التعديلات» على استبيانٍ منشورٍ أو مغلق: يُكتب فيه ما تسمح به قاعدة المقفول (انظر persist) —
     * الإعدادات والحالة لا تُمسّ.
     */
    public function saveChanges(): void
    {
        $this->guard();
        abort_unless($this->isAdditive(), 403);

        $this->validateSurvey(publishing: true);
        $this->persist(additive: true);

        // يُعاد تحميل المحفوظ فعلاً: ما دُسّ من المتصفح على سؤالٍ مقفول لا يبقى معروضاً كأنه حُفظ
        $this->loadQuestions(Survey::findOrFail($this->surveyId));
        unset($this->answeredIds, $this->savedOptionKeys);
        $this->editing = null;

        Flux::toast(variant: 'success', text: __('home.sv_changes_saved'));
    }

    public function publish(): void
    {
        $this->guardEditable();

        $this->confirmingPublish = false;
        $this->validateSurvey(publishing: true);

        $survey = DB::transaction(function () {
            $survey = $this->persist();
            $survey->update([
                'status'       => Survey::STATUS_PUBLISHED,
                'published_at' => now(),
                'token'        => $survey->isPublic() ? ($survey->token ?: Survey::newToken()) : $survey->token,
            ]);

            return $survey;
        });

        Flux::toast(variant: 'success', text: __('home.sv_published'));
        $this->redirect(route('surveys.edit', $survey), navigate: true);
    }

    public function close(): void
    {
        $this->guard();

        $survey = $this->survey;
        abort_unless($survey?->isPublished(), 403);
        $survey->update(['status' => Survey::STATUS_CLOSED, 'closed_at' => now()]);
        unset($this->survey);

        Flux::toast(variant: 'success', text: __('home.sv_closed_toast'));
    }

    public function reopen(): void
    {
        $this->guard();

        $survey = $this->survey;
        abort_unless($survey?->isClosed(), 403);
        $survey->update(['status' => Survey::STATUS_PUBLISHED, 'closed_at' => null]);
        unset($this->survey);

        Flux::toast(variant: 'success', text: __('home.sv_reopened_toast'));
    }

    public function newCopy(): void
    {
        $this->guard();

        abort_unless($this->survey && ! $this->survey->isDraft(), 403);
        $copy = $this->survey->duplicate(Auth::user());

        Flux::toast(variant: 'success', text: __('home.sv_copied'));
        $this->redirect(route('surveys.edit', $copy), navigate: true);
    }

    /**
     * المسودّة تُحفظ ناقصةً (بلا أسئلة أو بخياراتٍ قليلة) — والنشر يشترط اكتمالها.
     * ⚠️ الأرقام العربية في حدود الرقم تُوحَّد قبل التحقق.
     */
    private function validateSurvey(bool $publishing): void
    {
        foreach ($this->questions as $i => $question) {
            $this->questions[$i]['min'] = trim(ArabicDigits::toLatin((string) ($question['min'] ?? '')));
            $this->questions[$i]['max'] = trim(ArabicDigits::toLatin((string) ($question['max'] ?? '')));
        }

        $rules = [
            'title'                  => ['required', 'string', 'max:200'],
            'intro'                  => ['nullable', 'string', 'max:3000'],
            'audience'               => ['required', Rule::in(Survey::AUDIENCES)],
            'dedupe'                 => ['required', Rule::in(Survey::DEDUPES)],
            'asks_office'            => ['boolean'],
            'asks_name'              => ['boolean'],
            'asks_visit_date'        => ['boolean'],
            'in_portal'              => ['boolean'],
            'roleIds'                => ['array'],
            'roleIds.*'              => [Rule::exists('roles', 'id')->whereNot('name', 'super-admin')],
            'fillerRoleIds'          => ['array'],
            'fillerRoleIds.*'        => [Rule::exists('roles', 'id')->whereNot('name', 'super-admin')],
            'questions'              => ['array', 'max:'.self::MAX_QUESTIONS],
            'questions.*.type'       => ['required', Rule::in(QuestionTypes::keys())],
            'questions.*.label'      => ['required', 'string', 'max:500'],
            'questions.*.help'       => ['nullable', 'string', 'max:500'],
            'questions.*.required'   => ['boolean'],
        ];

        $messages = [];
        foreach ($this->questions as $i => $question) {
            if (QuestionTypes::hasOptions($question['type'] ?? '')) {
                $rules["questions.$i.options"] = ['array', 'max:'.self::MAX_OPTIONS, ...($publishing ? ['min:2'] : [])];
                $rules["questions.$i.options.*.key"] = ['required', 'string', 'regex:/^o\d{1,3}$/', 'distinct'];
                $rules["questions.$i.options.*.label"] = ['required', 'string', 'max:200', 'distinct'];
                $messages["questions.$i.options.min"] = __('home.sv_err_min_options');
            }
            if (($question['type'] ?? '') === QuestionTypes::NUMBER) {
                $rules["questions.$i.min"] = ['nullable', 'numeric', 'between:-'.QuestionTypes::NUMBER_LIMIT.','.QuestionTypes::NUMBER_LIMIT];
                $rules["questions.$i.max"] = ['nullable', 'numeric', 'between:-'.QuestionTypes::NUMBER_LIMIT.','.QuestionTypes::NUMBER_LIMIT,
                    ...($question['min'] !== '' && is_numeric($question['min']) ? ['gte:questions.'.$i.'.min'] : [])];
            }
        }

        $attributes = ['title' => __('home.sv_f_title'), 'intro' => __('home.sv_f_intro')];
        foreach ($this->questions as $i => $question) {
            $n = $i + 1;
            $attributes["questions.$i.label"] = __('home.sv_attr_label', ['n' => $n]);
            $attributes["questions.$i.options"] = __('home.sv_attr_options', ['n' => $n]);
            $attributes["questions.$i.options.*.label"] = __('home.sv_attr_option', ['n' => $n]);
            $attributes["questions.$i.min"] = __('home.sv_attr_min', ['n' => $n]);
            $attributes["questions.$i.max"] = __('home.sv_attr_max', ['n' => $n]);
        }

        try {
            $this->validate($rules, $messages, $attributes);
        } catch (ValidationException $e) {
            // افتح أول سؤالٍ فيه خطأ — وإلا بقي الخطأ داخل سؤالٍ مطويّ لا يراه أحد
            foreach (array_keys($e->errors()) as $key) {
                if (preg_match('/^questions\.(\d+)\./', $key, $m) && isset($this->questions[(int) $m[1]])) {
                    $this->editing = $this->questions[(int) $m[1]]['uid'];
                    break;
                }
            }

            // أرقام كل الأسئلة التي بلا عنوان — المفتوح واحدٌ فقط، والباقي مطويّ فيظنّه المستخدم الوحيد
            $unlabelled = [];
            foreach (array_keys($e->errors()) as $key) {
                if (preg_match('/^questions\.(\d+)\.label$/', $key, $m)) {
                    $unlabelled[] = (int) $m[1] + 1;
                }
            }
            if ($unlabelled !== []) {
                Flux::toast(variant: 'warning', text: __('home.sv_err_unlabelled', ['list' => implode('، ', $unlabelled)]));
            }

            throw $e;
        }

        if ($publishing) {
            $answerable = collect($this->questions)->filter(fn ($q) => QuestionTypes::isAnswerable($q['type']));
            if ($answerable->isEmpty()) {
                throw ValidationException::withMessages(['questions' => __('home.sv_err_no_questions')]);
            }
        }
    }

    /**
     * يكتب الإعدادات والأسئلة كما في الشاشة — ما حُذف من الشاشة يُحذف، والترتيب من موضعه.
     *
     * `$additive` (منشورٌ أو مغلق): الإعدادات والأدوار والحالة لا تُمسّ، والأسئلة **بقاعدة المقفول**:
     * ما عليه إجابات **لا يُحذف ولا يتغيّر إلا ترتيبه وخيارٌ جديدٌ فيه** — يُقرأ ما عليه إجابات من الجدول هنا (لا من المتصفح)،
     * وما دُسّ على غيره يُتجاهل بصمت فلا يضيع شيء.
     */
    private function persist(bool $additive = false): Survey
    {
        return DB::transaction(function () use ($additive) {
            $attributes = [
                'title'       => trim($this->title),
                'intro'       => trim($this->intro) === '' ? null : trim($this->intro),
                'audience'    => $this->audience,
                'dedupe'      => $this->dedupe,
                // «مرة لكل مقر» تستلزم سؤال المقر
                'asks_office' => $this->asks_office || $this->dedupe === Survey::DEDUPE_OFFICE,
                'asks_name' => $this->asks_name,
                'asks_visit_date' => $this->asks_visit_date,
                // للاستبيان العام وحده — الداخلي بلا بوابة
                'in_portal' => $this->audience === Survey::AUDIENCE_PUBLIC && $this->in_portal,
            ];

            if ($additive) {
                $survey = Survey::lockForUpdate()->findOrFail($this->surveyId);
                // ⚠️ يُعاد الفحص تحت القفل — ولو ظلّ مسودّةً فـ`saveChanges` ليس طريقه
                abort_if($survey->isDraft(), 403);
            } else {
                $survey = $this->surveyId
                    ? tap(Survey::lockForUpdate()->findOrFail($this->surveyId))->update($attributes)
                    : Survey::create($attributes + ['status' => Survey::STATUS_DRAFT, 'created_by' => Auth::id()]);

                // ⚠️ يُعاد الفحص تحت القفل: نُشر من تبويبٍ آخر والصفحة مفتوحة
                abort_unless($survey->isDraft(), 403);

                $survey->roles()->sync(array_map('intval', $this->roleIds));
                // «مَن يملأ» للداخلي وحده — العام يملؤه حامل الرابط، فلا تبقى أدوارٌ لا معنى لها
                $survey->fillerRoles()->sync($this->audience === Survey::AUDIENCE_INTERNAL ? array_map('intval', $this->fillerRoleIds) : []);
            }

            // الأسئلة المقفولة (عليها إجابات) — من الجدول الآن، تحت القفل
            $answered = array_flip($survey->exists ? $this->answeredIdsFor($survey->id) : []);

            $keptIds = [];
            foreach (array_values($this->questions) as $position => $question) {
                $type = $question['type'];
                $data = [
                    'position' => $position + 1,
                    'type'     => $type,
                    'label'    => trim($question['label']),
                    'help'     => trim((string) $question['help']) === '' ? null : trim($question['help']),
                    'required' => QuestionTypes::canBeRequired($type) && (bool) $question['required'],
                    'options'  => QuestionTypes::hasOptions($type)
                        ? array_values(array_map(fn ($o) => ['key' => $o['key'], 'label' => trim($o['label'])], $question['options']))
                        : null,
                    'settings' => $type === QuestionTypes::NUMBER ? $this->numberSettings($question) : null,
                ];

                // معرّفٌ من المتصفح يُقرأ **مقصوراً على أسئلة هذا الاستبيان** — سؤال استبيانٍ آخر لا يُمسّ
                $model = $question['id'] ? $survey->questions()->whereKey($question['id'])->first() : null;

                if ($model && isset($answered[$model->id])) {
                    // مقفول: الترتيب + العنوان والشرح + مسمّيات الخيارات + الخيارات الجديدة
                    // (نوعه وإجباريّته وحدّاه ومفاتيح خياراته من الجدول — الإجابة تحفظ المفتاح فيبقى معناها)
                    $options = $model->options;
                    if (QuestionTypes::hasOptions($model->type) && is_array($options)) {
                        $known = array_column($options, 'key');
                        // ⚠️ من الخيارات المرسَلة خاماً لا من `$data`: النوع المرسَل قد يكون مدسوساً فيُسقطها
                        $sent = array_values(array_map(fn ($o) => ['key' => $o['key'], 'label' => trim($o['label'])], $question['options'] ?? []));
                        // مسمّى الخيار الموجود يتغيّر (الفارغ يُتجاهل)
                        $newLabels = [];
                        foreach ($sent as $option) {
                            if ($option['label'] !== '') {
                                $newLabels[$option['key']] = $option['label'];
                            }
                        }
                        $options = array_map(fn ($o) => ['key' => $o['key'], 'label' => $newLabels[$o['key']] ?? $o['label']], $options);
                        foreach ($sent as $option) {
                            if (! in_array($option['key'], $known, true) && count($options) < self::MAX_OPTIONS) {
                                $options[] = $option;
                                $known[] = $option['key'];
                            }
                        }
                    }
                    $model->update([
                        'position' => $position + 1,
                        'options'  => $options,
                        // العنوان لا يُفرَّغ (الفارغ يُترك كما هو)، والشرح يجوز تفريغه
                        'label'    => $data['label'] !== '' ? $data['label'] : $model->label,
                        'help'     => $data['help'],
                    ]);
                } else {
                    $model ? $model->update($data) : $model = $survey->questions()->create($data);
                }
                $keptIds[] = $model->id;
            }

            // ⚠️ ما عليه إجابات لا يُحذف أبداً — ولو غاب من القائمة المرسَلة (نداءٌ مدسوس)
            $survey->questions()->whereNotIn('id', array_merge($keptIds, array_keys($answered)))->delete();

            $this->surveyId = $survey->id;
            unset($this->survey);

            // المعرّفات الجديدة تُكتب في الحالة فلا يُنشأ السؤال مرتين في الحفظ التالي
            foreach (array_keys($this->questions) as $i) {
                $this->questions[$i]['id'] = $keptIds[$i];
            }

            return $survey;
        });
    }

    /** حدّا الرقم — الفارغ لا يُحفظ، وبلا حدّين = null */
    private function numberSettings(array $question): ?array
    {
        $settings = [];
        foreach (['min', 'max'] as $bound) {
            if ($question[$bound] !== '') {
                $settings[$bound] = (float) $question[$bound];
            }
        }

        return $settings ?: null;
    }

    /** الرابط العام وQR للمنشور — الداخلي رابطه خلف الدخول */
    #[Computed]
    public function shareLink(): ?array
    {
        $survey = $this->survey;
        if (! $survey || $survey->isDraft()) {
            return null;
        }
        $url = $survey->fillUrl();

        return ['url' => $url, 'qr' => $survey->isPublic() ? FieldVisitLink::qrSvg($url, 220) : null];
    }

    public function render()
    {
        return view('livewire.surveys.builder');
    }
}
