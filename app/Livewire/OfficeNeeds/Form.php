<?php

namespace App\Livewire\OfficeNeeds;

use App\Livewire\OfficesPortal\Concerns\JoinsOfficesPortal;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeNeed;
use App\Support\ArabicDigits;
use App\Support\ArabicText;
use App\Support\LocalTime;
use App\Support\OfficeNeedsLink;
use App\Support\OfficesPortal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * استبيان احتياجات المقرات العام — يفتح برابطه السرّي بلا حساب (OfficeNeedsLink)، على نمط فورم البحث الميداني.
 * الخانات الخمس الأولى إجبارية والباقي اختياري، و**صفٌّ واحد للمقر**: الإرسال يعدّل ما سبق.
 *
 * ⚠️ الرابط يُفحص في mount **وعند الإرسال** (قد يُوقَف والفورم مفتوح).
 * ⚠️ المحافظة تُشتق من المقر عند الحفظ — لا تُحفظ كما أرسلها المتصفح.
 */
#[Layout('components.layouts.feedback')]
class Form extends Component
{
    use JoinsOfficesPortal;

    /** محاولات الإرسال لكل IP في الساعة — صمّامٌ ضد العبث (فرق الشبكة الواحدة تتشارك IP) */
    public const IP_MAX_PER_HOUR = 40;

    #[Locked]
    public string $token = '';

    /** حقل مصيدة مخفي — لو اتملأ فهو بوت */
    public string $website = '';

    public string $name = '';
    public string $reported_on = '';
    public ?int $governorate_id = null;
    public ?int $office_id = null;
    public string $officeSearch = '';
    public string $address = '';

    /** @var array<string, bool> الاحتياجات الإنشائية: العمود => معلَّم */
    public array $construction = [];

    /**
     * @var array<string, string> الأثاث والأجهزة: العمود => العدد — بمفاتيحها كلها فارغة، ومقرٌّ بلا استبيان
     * يُرجعها فارغة. بلا إجمالي للمجموعة (طلب م. محمد 2026-12-03): أصنافٌ مختلفة لا تُجمع.
     */
    public array $counts = [];

    public string $notes = '';

    public bool $submitted = false;

    /** الاستبيان السابق الذي عُبّئ منه الفورم (تاريخه · كاتبه) لشريط «راجعها» — null إن لم يُعبَّأ */
    #[Locked]
    public ?array $prefilledFrom = null;

    public function mount(string $token): void
    {
        abort_unless(OfficeNeedsLink::accepts($token), 404);

        $this->token = $token;
        $this->reported_on = $this->today();
        $this->fillFrom(null);
        $this->resumeFromPortal();
    }

    protected function portalSurvey(): string
    {
        return 'office-needs';
    }

    protected function portalOther(): string
    {
        return 'field-visit';
    }

    /** «اليوم» بتوقيت القاهرة — `now()` بـUTC يعطي الأمس بين ١٢ و٣ فجراً */
    private function today(): string
    {
        return LocalTime::at(now())->format('Y-m-d');
    }

    public function isOpen(): bool
    {
        return OfficeNeedsLink::accepts($this->token) && OfficeNeedsLink::isActive();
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
     * اختيار المقر يحمل استبيانه (واحدٌ للمقر) أياً كان كاتبه — فيعدّل ما تغيّر وحده، والإرسال يكتب فوقه.
     * العنوان من الاستبيان، وإلا من بيانات المقر. لا الاسم ولا التاريخ.
     * مقرٌّ بلا استبيان يُفرغ ما عُبّئ من مقرٍّ قبله.
     */
    private function prefillFromOffice(): void
    {
        $office = $this->office_id ? Office::find($this->office_id) : null;
        $need = $office ? OfficeNeed::where('office_id', $office->id)->first() : null;

        $this->fillFrom($need);
        $this->address = $need?->address ?? trim((string) $office?->address);
        $this->prefilledFrom = $need ? ['date' => $need->reported_on->format('Y-m-d'), 'name' => $need->requester_name] : null;
        $this->resetValidation();
    }

    private function fillFrom(?OfficeNeed $need): void
    {
        $this->construction = array_map(fn ($column) => (bool) $need?->{$column}, array_combine(array_keys(OfficeNeed::CONSTRUCTION), array_keys(OfficeNeed::CONSTRUCTION)));
        $this->counts = [];
        foreach (OfficeNeed::countColumns() as $column) {
            $this->counts[$column] = $need?->{$column} !== null ? (string) $need->{$column} : '';
        }
        $this->notes = (string) $need?->notes;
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

    public function submit(): void
    {
        if (trim($this->website) !== '') {
            $this->submitted = true;   // بوت: «تم» بلا حفظ حتى لا يعرف أنه انكشف

            return;
        }

        if (! $this->isOpen()) {
            $this->addError('link', __('home.nd_link_closed'));

            return;
        }

        // الأرقام العربية تُوحَّد قبل التحقق — oninput يحوّلها في المتصفح، والطلب قد يصل بغيره
        $this->counts = array_map(fn ($v) => trim(ArabicDigits::toLatin((string) $v)), $this->counts);

        $this->validate($this->rules(), attributes: $this->validationAttributes());

        $key = 'office-needs:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, self::IP_MAX_PER_HOUR)) {
            $this->addError('link', __('home.nd_rate_limited'));

            return;
        }
        RateLimiter::hit($key, 3600);

        $office = Office::findOrFail($this->office_id);

        // استبيانٌ واحد للمقر («يحتفظ فقط بأحدث نسخة»): الإرسال لمقرٍّ له استبيان يكتب فوقه —
        // والفهرس الفريد على office_id حارسُ التزامن.
        DB::transaction(function () use ($office) {
            $need = OfficeNeed::where('office_id', $office->id)->lockForUpdate()->first() ?? new OfficeNeed;
            $need->fill($this->attributesFor($office))->save();
        });

        $this->submitted = true;
    }

    private function attributesFor(Office $office): array
    {
        $values = [];
        foreach (array_keys(OfficeNeed::CONSTRUCTION) as $column) {
            $values[$column] = (bool) ($this->construction[$column] ?? false);
        }
        foreach (OfficeNeed::countColumns() as $column) {
            $value = $this->counts[$column] ?? '';
            $values[$column] = $value === '' ? null : (int) $value;
        }

        return [
            'governorate_id' => $office->governorate_id,
            'office_id'      => $office->id,
            'requester_name' => trim($this->name),
            'reported_on'    => $this->reported_on,
            'address'        => trim($this->address),
            ...$values,
            'notes'          => trim($this->notes) === '' ? null : trim($this->notes),
            'ip_address'     => request()->ip(),
            'user_agent'     => mb_substr((string) request()->userAgent(), 0, 255),
        ];
    }

    /** «استبيان لمقر آخر» — الاسم والمحافظة والتاريخ تبقى */
    public function another(): void
    {
        $this->reset('office_id', 'officeSearch', 'address', 'submitted', 'prefilledFrom');
        $this->fillFrom(null);
        $this->resetValidation();
    }

    protected function rules(): array
    {
        $rules = [
            'name'           => ['required', 'string', 'max:100'],
            'reported_on'    => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today(), 'after_or_equal:2026-01-01'],
            'governorate_id' => ['required', 'exists:governorates,id'],
            // المقر داخل المحافظة المختارة — رقمٌ مدسوس من محافظةٍ أخرى يُرفض
            'office_id'      => ['required', Rule::exists('offices', 'id')->where('governorate_id', $this->governorate_id)],
            'address'        => ['required', 'string', 'max:500'],
            'construction'   => ['array'],
            'notes'          => ['nullable', 'string', 'max:3000'],
        ];

        foreach (array_keys(OfficeNeed::CONSTRUCTION) as $column) {
            $rules['construction.'.$column] = ['boolean'];
        }
        foreach (OfficeNeed::countColumns() as $column) {
            $rules['counts.'.$column] = ['nullable', 'integer', 'min:0', 'max:'.OfficeNeed::MAX_COUNT];
        }

        return $rules;
    }

    protected function validationAttributes(): array
    {
        $attributes = [
            'name'           => __('home.nd_name'),
            'reported_on'    => __('home.nd_reported_on'),
            'governorate_id' => __('home.nd_governorate'),
            'office_id'      => __('home.nd_office'),
            'address'        => __('home.nd_address'),
            'notes'          => __('home.nd_notes'),
        ];
        foreach (OfficeNeed::FURNITURE + OfficeNeed::DEVICES + OfficeNeed::SUPPLIES as $column => $label) {
            $attributes['counts.'.$column] = $label;
        }

        return $attributes;
    }

    public function render()
    {
        return view('livewire.office-needs.form')
            ->layoutData(['brandUrl' => OfficesPortal::url() ?? route('office-needs.form', $this->token)])
            ->title(__('home.nd_form_title'));
    }
}
