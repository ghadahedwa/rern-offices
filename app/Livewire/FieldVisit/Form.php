<?php

namespace App\Livewire\FieldVisit;

use App\Models\FieldVisit;
use App\Models\Governorate;
use App\Models\Office;
use App\Support\ArabicText;
use App\Support\FieldVisitLink;
use App\Support\LocalTime;
use Illuminate\Support\Facades\DB;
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

    /** آخر زيارة عُبّئ منها الفورم (تاريخها · القائم بها) لشريط «راجعها» — null إن لم يُعبَّأ */
    #[Locked]
    public ?array $prefilledFrom = null;

    public function mount(string $token): void
    {
        abort_unless(FieldVisitLink::accepts($token), 404);

        $this->token = $token;
        $this->visited_on = $this->today();
        $this->staff = $this->emptyStaff();
    }

    /**
     * قوة المكتب بمفاتيحها الثمانية فارغة — لا مصفوفة فارغة: `[]` تصل المتصفح مصفوفةَ JS فلا يتابع
     * Alpine المفاتيح التي تُضاف إليها بالكتابة، فيبقى الإجمالي صفراً (بلاغ المستخدمة 2026-11-29).
     */
    private function emptyStaff(): array
    {
        return array_fill_keys(array_keys(FieldVisit::STAFF), '');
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
        $this->prefillFromLastVisit();
    }

    public function updatedOfficeId(): void
    {
        $this->prefillFromLastVisit();
    }

    /**
     * طلب العميل 2026-11-29: اختيار المقر يحمل **زيارته** (واحدةٌ للمقر)، أياً كان كاتبها — فيعدّل
     * المفتش ما تغيّر وحده. البنود والمعاملات وقوة المكتب **والنصوص** (الإرسال يعدّل الزيارة نفسها،
     * فنصٌّ لا يُحمَّل يُمحى بالحفظ)؛ لا الاسم ولا التاريخ.
     * مقرٌّ بلا زيارة سابقة (أو لا مقر) يُفرغ ما عُبّئ من مقرٍّ قبله — لا تبقى إجابات مقرٍّ على غيره.
     */
    private function prefillFromLastVisit(): void
    {
        $last = $this->office_id
            ? FieldVisit::where('office_id', $this->office_id)->orderByDesc('visited_on')->orderByDesc('id')->first()
            : null;

        $pick = fn (array $columns) => collect($columns)
            ->mapWithKeys(fn ($c) => [$c => $last?->{$c} === null ? null : (string) $last->{$c}])
            ->filter(fn ($v) => $v !== null)
            ->all();

        $this->choices            = $pick(array_keys(FieldVisit::CHOICES));
        $this->texts              = $pick(array_keys(FieldVisit::TEXTS));
        $this->staff              = array_replace($this->emptyStaff(), $pick(array_keys(FieldVisit::STAFF)));
        $this->daily_transactions = $last?->daily_transactions === null ? '' : (string) $last->daily_transactions;
        $this->prefilledFrom      = $last ? ['date' => $last->visited_on->format('Y-m-d'), 'name' => $last->visitor_name] : null;
        $this->resetValidation();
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

        // زيارةٌ واحدة للمقر (قرار المستخدمة 2026-12-01): الإرسال لمقرٍّ له زيارة يعدّلها ولا يضيف ثانية —
        // كانت التصحيحات تُرسَل زياراتٍ جديدة (٦٩ زيارة لـ٥٥ مقراً). والفهرس الفريد على office_id حارسُ التزامن.
        DB::transaction(function () use ($office) {
            $visit = FieldVisit::where('office_id', $office->id)->lockForUpdate()->first() ?? new FieldVisit;
            $visit->fill($this->attributesFor($office))->save();
        });

        $this->submitted = true;
    }

    /** ما يُحفظ من الفورم — للزيارة الجديدة وللتعديل معاً */
    private function attributesFor(Office $office): array
    {
        return [
            'governorate_id'      => $office->governorate_id,
            'office_id'           => $office->id,
            'visited_on'          => $this->visited_on,
            'visitor_name'        => trim($this->name),
            ...array_map(fn ($c) => $this->choices[$c], array_combine(array_keys(FieldVisit::CHOICES), array_keys(FieldVisit::CHOICES))),
            'daily_transactions'  => (int) $this->daily_transactions,
            ...array_map(fn ($c) => (int) $this->staff[$c], array_combine(array_keys(FieldVisit::STAFF), array_keys(FieldVisit::STAFF))),
            ...array_map(fn ($c) => trim($this->texts[$c] ?? '') ?: null, array_combine(array_keys(FieldVisit::TEXTS), array_keys(FieldVisit::TEXTS))),
            'ip_address'          => request()->ip(),
            'user_agent'          => mb_substr((string) request()->userAgent(), 0, 255),
        ];
    }

    /** «تقرير لمقر آخر» — الهوية والمحافظة والتاريخ تبقى (المستشار يزور كذا مقر في اليوم) */
    public function another(): void
    {
        $this->reset('office_id', 'officeSearch', 'choices', 'daily_transactions', 'texts', 'submitted', 'prefilledFrom');
        $this->staff = $this->emptyStaff();
        $this->resetValidation();
    }

    protected function rules(): array
    {
        $rules = [
            'name'               => ['required', 'string', 'max:100'],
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
