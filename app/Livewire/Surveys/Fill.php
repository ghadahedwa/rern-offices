<?php

namespace App\Livewire\Surveys;

use App\Models\Governorate;
use App\Models\Office;
use App\Models\Survey;
use App\Models\SurveyQuestion;
use App\Models\SurveyResponse;
use App\Support\ArabicDigits;
use App\Support\ArabicText;
use App\Support\FeedbackDevice;
use App\Support\LocalTime;
use App\Support\OfficeScope;
use App\Support\OfficesPortal;
use App\Support\Surveys\QuestionTypes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * تعبئة استبيانٍ مبني — صفحةٌ واحدة بقالب البوابة (مجرَّب على الموبايل) للحالتين:
 *   - **عام**: `/s/{token}` بلا حساب — للمنشور العام وحده.
 *   - **داخلي**: `/surveys/{survey}/fill` خلف الدخول — للمنشور الداخلي، ولمدير الاستبيانات **معاينةً**
 *     لأي استبيان (مسودّة · عام) لا تُحفظ.
 *
 * ⚠️ الأسئلة تُقرأ من الجدول في كل طلب لا من حالة المكوّن (تمرّ بالمتصفح فتُزوَّر)، والإجابات تُفحص
 *    بقواعد نوعها (`QuestionTypes::rules`) — مفتاح خيارٍ مدسوس يُرفض.
 * ⚠️ حالة الاستبيان تُفحص عند الفتح **وعند الإرسال** (قد يُغلَق والصفحة مفتوحة).
 * ⚠️ المحافظة تُشتق من المقر عند الحفظ، و«مرة لكل مقر» يحرسها فهرسٌ فريد فوق قفل الصف.
 */
class Fill extends Component
{
    /** محاولات الإرسال لكل IP في الساعة للاستبيان العام — صمّامٌ ضد العبث (الشبكة الواحدة تتشارك IP) */
    public const IP_MAX_PER_HOUR = 40;

    #[Locked]
    public int $surveyId;

    #[Locked]
    public bool $public = false;

    /** معاينة لمدير الاستبيانات — تتحقق ولا تحفظ */
    #[Locked]
    public bool $preview = false;

    /** حقل مصيدة مخفي — لو اتملأ فهو بوت */
    public string $website = '';

    /** @var array<string, string|array> الإجابات بمفتاح `q{id}` */
    public array $answers = [];

    public ?int $governorate_id = null;
    public ?int $office_id = null;
    public string $officeSearch = '';

    /** اسم القائم بالزيارة وتاريخها — لمن فعّل الاستبيان خانتيهما (على الرد نفسه لا في الإجابات) */
    public string $respondent_name = '';
    public string $visited_on = '';

    public bool $submitted = false;

    /** رد المقر السابق الذي عُبّئ منه الفورم (تاريخه) — null إن لم يُعبَّأ */
    #[Locked]
    public ?string $prefilledOn = null;

    public function mount(?Survey $survey = null, ?string $token = null): void
    {
        if ($token !== null) {
            $survey = Survey::where('token', $token)->first();
            abort_unless($survey && $survey->isPublic() && ! $survey->isDraft(), 404);
            $this->public = true;
        } else {
            abort_unless($survey?->exists && Auth::check(), 404);
            $manager = Survey::canManage(Auth::user());
            // الداخلي لمن وُجِّه إليه (canFill — أدوار «مَن يملأ») · والمسودّة والعام عبر هذا الرابط،
            // والداخلي لمديرٍ لم يُوجَّه إليه: معاينةٌ للمدير وحده
            if ($survey->isPublic() || $survey->isDraft()) {
                abort_unless($manager, 404);
                $this->preview = true;
            } elseif (! $survey->canFill(Auth::user())) {
                abort_unless($manager, 403);
                $this->preview = true;
            }
        }

        $this->surveyId = $survey->id;
        // الداخلي يبدأ باسم المستخدم (يعدّله) والعام فارغاً · والتاريخ «اليوم» بتوقيت القاهرة (يغيّره)
        $this->respondent_name = $this->public ? '' : (string) Auth::user()?->name;
        $this->visited_on = $this->today();
        $this->resetAnswers();
    }

    /** «اليوم» بتوقيت القاهرة — `now()` بـUTC يعطي الأمس بين ١٢ و٣ فجراً */
    private function today(): string
    {
        return LocalTime::at(now())->format('Y-m-d');
    }

    #[Computed]
    public function survey(): Survey
    {
        return Survey::findOrFail($this->surveyId);
    }

    /** @return Collection<int, SurveyQuestion> */
    #[Computed]
    public function questions(): Collection
    {
        return $this->survey->questions()->get();
    }

    public function isOpen(): bool
    {
        return $this->preview || $this->survey->isPublished();
    }

    private function resetAnswers(): void
    {
        $this->answers = [];
        foreach ($this->questions as $question) {
            if (QuestionTypes::isAnswerable($question->type)) {
                $this->answers['q'.$question->id] = $question->type === QuestionTypes::MULTI ? [] : '';
            }
        }
    }

    // ── المحافظة والمقر ──

    #[Computed]
    public function governorates()
    {
        return Governorate::query()
            ->when(! $this->public, fn ($q) => $q->whereIn('id', $this->scopedOffices()->select('offices.governorate_id')))
            ->orderBy('order')->orderBy('name')->get(['id', 'name']);
    }

    /** مقرات المحافظة المختارة ببحثٍ في السيرفر — والمختار يبقى في القائمة ولو لم يطابق */
    #[Computed]
    public function offices()
    {
        if (! $this->governorate_id) {
            return collect();
        }

        $term = ArabicText::normalize($this->officeSearch);

        return $this->scopedOffices()
            ->where('offices.governorate_id', $this->governorate_id)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw(ArabicText::sqlNormalize('offices.name').' LIKE ?', ['%'.$term.'%'])
                ->when($this->office_id, fn ($s) => $s->orWhere('offices.id', $this->office_id))))
            ->orderBy('offices.name')->get(['offices.id', 'offices.name']);
    }

    /** العام: كل المقرات · الداخلي: نطاق المستخدم (محافظاته وقيد دوره) */
    private function scopedOffices()
    {
        $query = Office::query();

        return $this->public ? $query : OfficeScope::apply($query, Auth::user());
    }

    public function updatedGovernorateId(): void
    {
        $this->office_id = null;
        $this->officeSearch = '';
        $this->prefillFromOffice();
    }

    public function updatedOfficeId(): void
    {
        $this->prefillFromOffice();
    }

    /**
     * «مرة لكل مقر»: اختيار المقر يحمّل رده السابق (أياً كان كاتبه) فيعدّل ما تغيّر، والإرسال يكتب فوقه.
     * مقرٌّ بلا رد يُفرغ ما عُبّئ **من ردّ مقرٍّ قبله** — وما كتبه المستخدم بنفسه قبل اختيار المقر يبقى.
     */
    private function prefillFromOffice(): void
    {
        if ($this->survey->dedupe !== Survey::DEDUPE_OFFICE) {
            return;
        }

        $response = $this->office_id
            ? SurveyResponse::where('survey_id', $this->surveyId)->where('office_key', $this->office_id)->with('answers')->first()
            : null;

        if ($response || $this->prefilledOn !== null) {
            $this->resetAnswers();
        }
        $this->prefilledOn = $response ? LocalTime::date($response->updated_at) : null;

        if ($response) {
            foreach ($this->questions as $question) {
                $key = 'q'.$question->id;
                if (! array_key_exists($key, $this->answers)) {
                    continue;
                }
                $rows = $response->answers->where('question_id', $question->id);
                $this->answers[$key] = match (true) {
                    $question->type === QuestionTypes::MULTI => $rows->pluck('value_text')->values()->all(),
                    $rows->isEmpty() => '',
                    default => $this->answerString($question, $rows->first()),
                };
            }
        }
        $this->resetValidation();
    }

    private function answerString(SurveyQuestion $question, $row): string
    {
        return match (QuestionTypes::column($question->type)) {
            'value_number' => $row->value_number === null ? '' : rtrim(rtrim((string) $row->value_number, '0'), '.'),
            'value_date'   => $row->value_date?->format('Y-m-d') ?? '',
            default        => (string) $row->value_text,
        };
    }

    // ── منع التكرار ──

    /** سبق إرسالٌ من هذا الجهاز (العام) أو هذا المستخدم (الداخلي) والاستبيان «مرة بالجهاز»؟ */
    public function alreadySubmitted(): bool
    {
        if ($this->preview || $this->survey->dedupe !== Survey::DEDUPE_DEVICE) {
            return false;
        }

        return SurveyResponse::where('survey_id', $this->surveyId)
            ->when($this->public,
                fn ($q) => $q->where('device_token', app(FeedbackDevice::class)->token()),
                fn ($q) => $q->where('user_id', Auth::id()))
            ->exists();
    }

    // ── الإرسال ──

    public function submit(): void
    {
        if (trim($this->website) !== '') {
            $this->submitted = true;   // بوت: «تم» بلا حفظ حتى لا يعرف أنه انكشف

            return;
        }

        if (! $this->isOpen()) {
            $this->addError('form', __('home.sv_fill_closed_error'));

            return;
        }

        // ⚠️ يُعاد الفحص: دورٌ سُحب أو أدوار «مَن يملأ» تغيّرت والصفحة مفتوحة
        if (! $this->public && ! $this->preview && ! $this->survey->canFill(Auth::user())) {
            $this->addError('form', __('home.sv_fill_not_for_you'));

            return;
        }

        if ($this->alreadySubmitted()) {
            $this->addError('form', __('home.sv_fill_already'));

            return;
        }

        $this->normalizeAnswers();
        $this->validate($this->rules(), [], $this->attributes());

        if ($this->preview) {
            $this->submitted = true;

            return;
        }

        if ($this->public) {
            $key = 'survey:'.$this->surveyId.':'.request()->ip();
            if (RateLimiter::tooManyAttempts($key, self::IP_MAX_PER_HOUR)) {
                $this->addError('form', __('home.sv_fill_rate_limited'));

                return;
            }
            RateLimiter::hit($key, 3600);
        }

        $this->persist();
        $this->submitted = true;
    }

    /** الأرقام العربية تُوحَّد قبل التحقق، والمسافات تُقصّ */
    private function normalizeAnswers(): void
    {
        foreach ($this->questions as $question) {
            $key = 'q'.$question->id;
            if (! array_key_exists($key, $this->answers)) {
                continue;
            }
            $value = $this->answers[$key];
            if ($question->type === QuestionTypes::MULTI) {
                $this->answers[$key] = is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
            } elseif (is_string($value) || is_numeric($value)) {
                $value = trim((string) $value);
                $this->answers[$key] = in_array($question->type, [QuestionTypes::NUMBER, QuestionTypes::STARS, QuestionTypes::SCALE], true)
                    ? ArabicDigits::toLatin($value) : $value;
                // الرقم المتروك فارغاً = صفر (يُحفظ ٠ لا «لم يُجَب») — النجوم والمقياس اختياراتٌ لا أعداد
                if ($question->type === QuestionTypes::NUMBER && $this->answers[$key] === '') {
                    $this->answers[$key] = '0';
                }
            } else {
                $this->answers[$key] = '';
            }
        }
    }

    protected function rules(): array
    {
        $rules = ['answers' => ['array']];

        foreach ($this->questions as $question) {
            if (! QuestionTypes::isAnswerable($question->type)) {
                continue;
            }
            $definition = ['type' => $question->type, 'required' => $question->required, 'options' => $question->options, 'settings' => $question->settings];
            $rules['answers.q'.$question->id] = QuestionTypes::rules($definition);
            if ($question->type === QuestionTypes::MULTI) {
                $rules['answers.q'.$question->id.'.*'] = QuestionTypes::itemRules($definition);
            }
        }

        if ($this->survey->asks_name) {
            $rules['respondent_name'] = ['required', 'string', 'max:100'];
        }
        if ($this->survey->asks_visit_date) {
            // يومٌ لا مستقبلي (بتوقيت القاهرة) ولا قديمٌ بلا معنى
            $rules['visited_on'] = ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today(), 'after_or_equal:2020-01-01'];
        }

        if ($this->survey->asksOffice()) {
            $rules['governorate_id'] = ['required', 'integer'];
            // المقر داخل المحافظة المختارة **ونطاق المستخدم** — رقمٌ مدسوس يُرفض
            $rules['office_id'] = ['required', 'integer', function ($attribute, $value, $fail) {
                $ok = $this->scopedOffices()->whereKey($value)->where('offices.governorate_id', $this->governorate_id)->exists();
                if (! $ok) {
                    $fail(__('home.sv_fill_bad_office'));
                }
            }];
        }

        return $rules;
    }

    protected function attributes(): array
    {
        $attributes = [
            'governorate_id'  => __('home.sv_governorate'),
            'office_id'       => __('home.sv_office'),
            'respondent_name' => __('home.sv_name_question'),
            'visited_on'      => __('home.sv_visit_date_question'),
        ];
        foreach ($this->questions as $question) {
            $attributes['answers.q'.$question->id] = $question->label;
            $attributes['answers.q'.$question->id.'.*'] = $question->label;
        }

        return $attributes;
    }

    private function persist(): void
    {
        $survey = $this->survey;
        $office = $survey->asksOffice() ? Office::findOrFail($this->office_id) : null;
        $perOffice = $survey->dedupe === Survey::DEDUPE_OFFICE;

        DB::transaction(function () use ($survey, $office, $perOffice) {
            $response = $perOffice
                ? SurveyResponse::where('survey_id', $survey->id)->where('office_key', $office->id)->lockForUpdate()->first()
                : null;
            $response ??= new SurveyResponse(['survey_id' => $survey->id]);

            $response->fill([
                'governorate_id' => $office?->governorate_id,
                'office_id'      => $office?->id,
                'office_key'     => $perOffice ? $office->id : null,
                'user_id'        => $this->public ? null : Auth::id(),
                // الاسم والتاريخ كما كتبهما آخر مَن أرسل (التعديل يكتب فوق الأول) — NULL لما لم يُفعَّل
                'respondent_name' => $survey->asks_name ? trim($this->respondent_name) : null,
                'visited_on'      => $survey->asks_visit_date ? $this->visited_on : null,
                'device_token'   => $this->public ? app(FeedbackDevice::class)->token() : null,
                'ip_address'     => request()->ip(),
                'user_agent'     => mb_substr((string) request()->userAgent(), 0, 255),
            ])->save();

            // التعديل (مرة لكل مقر) يكتب الإجابات من جديد — ما مُحي في الفورم يُمحى
            $response->answers()->delete();

            $rows = [];
            $now = now();
            foreach ($this->questions as $question) {
                $value = $this->answers['q'.$question->id] ?? null;
                if (! QuestionTypes::isAnswerable($question->type) || QuestionTypes::isEmpty($value)) {
                    continue;
                }
                $values = $question->type === QuestionTypes::MULTI ? array_values(array_unique($value)) : [$value];
                $column = QuestionTypes::column($question->type);
                foreach ($values as $single) {
                    $rows[] = [
                        'response_id'  => $response->id,
                        'question_id'  => $question->id,
                        'value_text'   => $column === 'value_text' ? (string) $single : null,
                        'value_number' => $column === 'value_number' ? $single : null,
                        'value_date'   => $column === 'value_date' ? $single : null,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ];
                }
            }
            if ($rows) {
                DB::table('survey_answers')->insert($rows);
            }
        });
    }

    /**
     * رابط الرجوع إلى «بوابة المقرات» — للاستبيان العام المعلَّم `in_portal` **والبوابة مفتوحة** (يُقرأ من الجدول في كل طلب).
     * استبيانٌ لم يُعلَّم أو بوابةٌ موقوفة: لا رابط (والاستبيان يعمل بلينكه الخاص كما هو).
     */
    public function portalUrl(): ?string
    {
        return $this->public && $this->survey->in_portal ? OfficesPortal::url() : null;
    }

    /** «رد آخر» — المحافظة تبقى */
    public function another(): void
    {
        $this->reset('office_id', 'officeSearch', 'submitted', 'prefilledOn');
        $this->resetAnswers();
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.surveys.fill')
            ->layout('components.layouts.feedback', [
                // الداخلي يرجع شعاره إلى «استبيانات مطلوبة منك» (والمعاينة إلى صفحة البناء)
                'brandUrl' => match (true) {
                    $this->public  => route('surveys.public', $this->survey->token),
                    $this->preview => route('surveys.edit', $this->survey),
                    default        => route('my-surveys'),
                },
                // الداخلي والمعاينة يقودان إلى صفحةٍ بقالب النظام — تحميلٌ كامل لا wire:navigate
                'brandNavigate' => $this->public,
                'title'    => $this->survey->title,
            ]);
    }
}
