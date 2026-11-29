<?php

namespace App\Livewire\FieldVisit;

use App\Models\FieldVisit;
use App\Models\Governorate;
use App\Models\Office;
use App\Rules\EgyptianNationalId;
use App\Support\ArabicText;
use App\Support\FieldVisitLink;
use App\Support\LocalTime;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * فورم البحث الميداني العام — يفتح بالرابط السرّي بلا حساب (FieldVisitLink)، ويُملأ من
 * الموبايل في المقر. البنود من FieldVisit (المصدر الواحد).
 *
 * ⚠️ الرابط يُفحص في mount **وعند الإرسال**: قد يوقفه السوبر أدمن أو يغيّره والفورم مفتوح.
 * ⚠️ المحافظة تُشتق من المقر عند الحفظ — لا تُحفظ كما أرسلها المتصفح.
 */
#[Layout('components.layouts.feedback')]
class Form extends Component
{
    /** محاولات الإرسال لكل IP في الساعة — صمّامٌ ضد العبث لا قفل: فرق الشبكة الواحدة تتشارك IP */
    public const IP_MAX_PER_HOUR = 40;

    #[Locked]
    public string $token = '';

    /** حقل مصيدة مخفي — لو اتملأ فهو بوت */
    public string $website = '';

    public string $name = '';
    public string $national_id = '';
    public string $phone = '';
    public string $visited_on = '';
    public ?int $governorate_id = null;
    public ?int $office_id = null;
    public string $officeSearch = '';

    /** @var array<string, string> بنود الاختيار: العمود => المفتاح */
    public array $choices = [];

    public string $daily_transactions = '';

    /** @var array<string, string> قوة المكتب: العمود => العدد */
    public array $staff = [];

    /** @var array<string, string> النصوص الحرّة */
    public array $texts = [];

    public bool $submitted = false;

    public function mount(string $token): void
    {
        abort_unless(FieldVisitLink::accepts($token), 404);

        $this->token = $token;
        $this->visited_on = $this->today();
    }

    /** «اليوم» بتوقيت القاهرة — `now()` بـUTC يعطي الأمس بين ١٢ و٣ فجراً */
    private function today(): string
    {
        return LocalTime::at(now())->format('Y-m-d');
    }

    public function isOpen(): bool
    {
        return FieldVisitLink::accepts($this->token) && FieldVisitLink::isActive();
    }

    public function updatedGovernorateId(): void
    {
        $this->office_id = null;
        $this->officeSearch = '';
    }

    #[Computed]
    public function governorates()
    {
        return Governorate::orderBy('order')->orderBy('name')->get(['id', 'name']);
    }

    /** مقرات المحافظة المختارة ببحثٍ في السيرفر — والمختار يبقى في القائمة ولو لم يطابق */
    #[Computed]
    public function offices()
    {
        if (! $this->governorate_id) {
            return collect();
        }

        $term = ArabicText::normalize($this->officeSearch);

        return Office::where('governorate_id', $this->governorate_id)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw(ArabicText::sqlNormalize('name').' LIKE ?', ['%'.$term.'%'])
                ->when($this->office_id, fn ($s) => $s->orWhere('id', $this->office_id))))
            ->orderBy('name')->get(['id', 'name']);
    }

    /** نوع المقر المختار (البند ٣) — يُعرض ولا يُكتب */
    #[Computed]
    public function officeType(): ?string
    {
        return $this->office_id
            ? Office::whereKey($this->office_id)->with('officeType:id,name')->first()?->officeType?->name
            : null;
    }

    public function submit(): void
    {
        if (trim($this->website) !== '') {
            $this->submitted = true;   // بوت: «تم» بلا حفظ حتى لا يعرف أنه انكشف

            return;
        }

        if (! $this->isOpen()) {
            $this->addError('link', __('home.fv_link_closed'));

            return;
        }

        $this->validate($this->rules(), attributes: $this->validationAttributes());

        $key = 'field-visit:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, self::IP_MAX_PER_HOUR)) {
            $this->addError('link', __('home.fv_rate_limited'));

            return;
        }
        RateLimiter::hit($key, 3600);

        $office = Office::findOrFail($this->office_id);

        FieldVisit::create([
            'governorate_id'      => $office->governorate_id,
            'office_id'           => $office->id,
            'visited_on'          => $this->visited_on,
            'visitor_name'        => trim($this->name),
            'visitor_national_id' => $this->national_id,
            'visitor_phone'       => $this->phone,
            ...array_map(fn ($c) => $this->choices[$c], array_combine(array_keys(FieldVisit::CHOICES), array_keys(FieldVisit::CHOICES))),
            'daily_transactions'  => (int) $this->daily_transactions,
            ...array_map(fn ($c) => (int) $this->staff[$c], array_combine(array_keys(FieldVisit::STAFF), array_keys(FieldVisit::STAFF))),
            ...array_map(fn ($c) => trim($this->texts[$c] ?? '') ?: null, array_combine(array_keys(FieldVisit::TEXTS), array_keys(FieldVisit::TEXTS))),
            'ip_address'          => request()->ip(),
            'user_agent'          => mb_substr((string) request()->userAgent(), 0, 255),
        ]);

        $this->submitted = true;
    }

    /** «تقرير لمقر آخر» — الهوية والمحافظة والتاريخ تبقى (المستشار يزور كذا مقر في اليوم) */
    public function another(): void
    {
        $this->reset('office_id', 'officeSearch', 'choices', 'daily_transactions', 'staff', 'texts', 'submitted');
        $this->resetValidation();
    }

    protected function rules(): array
    {
        $rules = [
            'name'               => ['required', 'string', 'max:100'],
            'national_id'        => ['required', new EgyptianNationalId],
            'phone'              => ['required', 'regex:/^01[0125]\d{8}$/'],
            'visited_on'         => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today(), 'after_or_equal:2026-01-01'],
            'governorate_id'     => ['required', 'exists:governorates,id'],
            // المقر داخل المحافظة المختارة — رقمٌ مدسوس من محافظةٍ أخرى يُرفض
            'office_id'          => ['required', Rule::exists('offices', 'id')->where('governorate_id', $this->governorate_id)],
            'daily_transactions' => ['required', 'integer', 'min:0', 'max:100000'],
        ];

        foreach (FieldVisit::CHOICES as $column => [, , $options]) {
            $rules["choices.$column"] = ['required', Rule::in(array_keys($options))];
        }
        foreach (array_keys(FieldVisit::STAFF) as $column) {
            $rules["staff.$column"] = ['required', 'integer', 'min:0', 'max:'.FieldVisit::MAX_STAFF];
        }
        foreach (array_keys(FieldVisit::TEXTS) as $column) {
            $rules["texts.$column"] = ['nullable', 'string', 'max:3000'];
        }

        return $rules;
    }

    protected function validationAttributes(): array
    {
        $attributes = [
            'name'               => __('home.fv_name'),
            'national_id'        => __('home.fv_national_id'),
            'phone'              => __('home.fv_phone'),
            'visited_on'         => __('home.fv_visited_on'),
            'governorate_id'     => __('home.fv_governorate'),
            'office_id'          => __('home.fv_office'),
            'daily_transactions' => FieldVisit::DAILY_TRANSACTIONS[1],
        ];

        foreach (FieldVisit::CHOICES as $column => [, $label]) {
            $attributes["choices.$column"] = $label;
        }
        foreach (FieldVisit::STAFF as $column => $label) {
            $attributes["staff.$column"] = $label;
        }
        foreach (FieldVisit::TEXTS as $column => $label) {
            $attributes["texts.$column"] = $label;
        }

        return $attributes;
    }

    public function render()
    {
        return view('livewire.field-visit.form')
            ->layoutData(['brandUrl' => route('field-visit.form', $this->token)])
            ->title(__('home.fv_form_title'));
    }
}
