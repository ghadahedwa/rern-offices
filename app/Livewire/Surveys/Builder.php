<?php

namespace App\Livewire\Surveys;

use App\Models\Survey;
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
 * ⚠️ المنشور والمغلق **مقفولان**: كل إجراءٍ يغيّر الأسئلة أو الإعدادات يمرّ بـ`guardEditable()` —
 *    الزرّ المخفي لا يمنع نداءً يصل من المتصفح. التعديل بعد النشر = «نسخة جديدة».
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
        $this->roleIds     = $survey->roles()->pluck('roles.id')->map(fn ($id) => (string) $id)->all();
        $this->fillerRoleIds = $survey->fillerRoles()->pluck('roles.id')->map(fn ($id) => (string) $id)->all();

        foreach ($survey->questions as $question) {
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

    /** المسودّة (أو الجديد) وحدها تُعدَّل */
    public function isEditable(): bool
    {
        return ! $this->survey || $this->survey->isDraft();
    }

    private function guardEditable(): void
    {
        $this->guard();
        abort_unless($this->isEditable(), 403);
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

    // ── الأسئلة ──

    public function addQuestion(string $type): void
    {
        $this->guardEditable();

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
    }

    public function edit(string $uid): void
    {
        $this->editing = $this->indexOf($uid) === null ? null : $uid;
    }

    public function doneEditing(): void
    {
        $this->editing = null;
    }

    public function removeQuestion(string $uid): void
    {
        $this->guardEditable();

        $index = $this->indexOf($uid);
        if ($index === null) {
            return;
        }
        array_splice($this->questions, $index, 1);
        if ($this->editing === $uid) {
            $this->editing = null;
        }
        $this->resetValidation();
    }

    public function duplicateQuestion(string $uid): void
    {
        $this->guardEditable();

        $index = $this->indexOf($uid);
        if ($index === null || count($this->questions) >= self::MAX_QUESTIONS) {
            return;
        }
        $copy = ['uid' => 'q'.$this->nextUid++, 'id' => null] + $this->questions[$index];
        array_splice($this->questions, $index + 1, 0, [$copy]);
        $this->editing = $copy['uid'];
        $this->resetValidation();
    }

    public function move(string $uid, int $direction): void
    {
        $this->guardEditable();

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
        $this->guardEditable();

        $index = $this->indexOf($uid);
        if ($index === null || ! QuestionTypes::hasOptions($this->questions[$index]['type'])
            || count($this->questions[$index]['options']) >= self::MAX_OPTIONS) {
            return;
        }

        $this->questions[$index]['options'][] = ['key' => $this->nextOptionKey($this->questions[$index]['options']), 'label' => ''];
    }

    public function removeOption(string $uid, int $optionIndex): void
    {
        $this->guardEditable();

        $index = $this->indexOf($uid);
        if ($index === null || ! isset($this->questions[$index]['options'][$optionIndex])) {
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
            throw $e;
        }

        if ($publishing) {
            $answerable = collect($this->questions)->filter(fn ($q) => QuestionTypes::isAnswerable($q['type']));
            if ($answerable->isEmpty()) {
                throw ValidationException::withMessages(['questions' => __('home.sv_err_no_questions')]);
            }
        }
    }

    /** يكتب الإعدادات والأسئلة كما في الشاشة — ما حُذف من الشاشة يُحذف، والترتيب من موضعه */
    private function persist(): Survey
    {
        return DB::transaction(function () {
            $attributes = [
                'title'       => trim($this->title),
                'intro'       => trim($this->intro) === '' ? null : trim($this->intro),
                'audience'    => $this->audience,
                'dedupe'      => $this->dedupe,
                // «مرة لكل مقر» تستلزم سؤال المقر
                'asks_office' => $this->asks_office || $this->dedupe === Survey::DEDUPE_OFFICE,
                'asks_name' => $this->asks_name,
                'asks_visit_date' => $this->asks_visit_date,
            ];

            $survey = $this->surveyId
                ? tap(Survey::lockForUpdate()->findOrFail($this->surveyId))->update($attributes)
                : Survey::create($attributes + ['status' => Survey::STATUS_DRAFT, 'created_by' => Auth::id()]);

            // ⚠️ يُعاد الفحص تحت القفل: نُشر من تبويبٍ آخر والصفحة مفتوحة
            abort_unless($survey->isDraft(), 403);

            $survey->roles()->sync(array_map('intval', $this->roleIds));
            // «مَن يملأ» للداخلي وحده — العام يملؤه حامل الرابط، فلا تبقى أدوارٌ لا معنى لها
            $survey->fillerRoles()->sync($this->audience === Survey::AUDIENCE_INTERNAL ? array_map('intval', $this->fillerRoleIds) : []);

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
                $model ? $model->update($data) : $model = $survey->questions()->create($data);
                $keptIds[] = $model->id;
            }

            $survey->questions()->whereNotIn('id', $keptIds)->delete();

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
