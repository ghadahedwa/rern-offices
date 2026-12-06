<?php

namespace App\Livewire\Feedback;

use App\Livewire\Feedback\Concerns\InteractsWithFeedbackGate;
use App\Models\FeedbackMessage;
use App\Rules\EgyptianNationalId;
use App\Rules\PublicFeedbackOffice;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * رسالة مواطن نصية (شكر موظف · …) — فورم واحد لكل الأنواع، وما يطلبه كل نوع
 * من FeedbackMessage::TYPES. الحماية نفسها (honeypot · سقف الـIP · قفل الأسبوع
 * لكل نوع ومقر) من InteractsWithFeedbackGate.
 */
#[Layout('components.layouts.feedback')]
class Message extends Component
{
    use InteractsWithFeedbackGate;

    /** ⚠️ مقفول: يصل من الراوت، وتغييره من المتصفح كان يحفظ الرسالة بنوعٍ آخر بقواعد نوعها. */
    #[Locked]
    public string $messageType = '';

    public string $name = '';
    public string $national_id = '';
    public string $phone = '';
    public ?int $governorate_id = null;
    public ?int $office_id = null;

    public string $employee_name = '';
    public string $body = '';

    public bool $submitted = false;

    public function mount(string $messageType): void
    {
        abort_unless(FeedbackMessage::isType($messageType), 404);

        $this->messageType = $messageType;
        $this->resumeFromCarry();

        // بلا مقر لا شيء يُنتظر: يظهر الحجب من فتح الصفحة لا بعد كتابة الفكرة.
        // بلا تسجيل رفض — فتح الصفحة ليس محاولة إرسال.
        if (! $this->requiresOffice()) {
            $this->office_id = $this->governorate_id = null;
            $this->evaluateGate(logRejection: false);
        }
    }

    protected function requiresOffice(): bool
    {
        return FeedbackMessage::needsOffice($this->messageType);
    }

    protected function confidential(): bool
    {
        return FeedbackMessage::isConfidential($this->messageType);
    }

    protected function feedbackType(): string
    {
        return $this->messageType;
    }

    #[Computed]
    public function config(): array
    {
        return FeedbackMessage::config($this->messageType);
    }

    public function identityRequired(): bool
    {
        return $this->config['identity'] === 'required';
    }

    public function updatedNationalId(): void
    {
        $this->evaluateGate();
        if (strlen($this->national_id) >= 14) {
            $this->validateOnly('national_id');
        }
    }

    public function updatedOfficeId(): void
    {
        $this->evaluateGate();
    }

    public function updatedPhone(): void
    {
        $this->evaluateGate();
    }

    /** نص الرسالة يظهر بعد اختيار المقر (إن طُلب) وما دام لم يُحجب بقاعدة التكرار. */
    #[Computed]
    public function showMessage(): bool
    {
        return ($this->office_id || ! $this->requiresOffice()) && ! $this->gateBlocked;
    }

    protected function persist(string $ip): void
    {
        // ⚠️ الفورم بلا مقر لا يحفظ مقراً ولو وصل من المتصفح (الخاصيتان عامتان)
        $withOffice = $this->requiresOffice();

        FeedbackMessage::create([
            'type'           => $this->messageType,
            'governorate_id' => $withOffice ? $this->officeGovernorateId() : null,
            'office_id'      => $withOffice ? $this->office_id : null,
            ...$this->identityAttributes(),
            'employee_name'  => $this->config['employee'] ? (trim($this->employee_name) ?: null) : null,
            'body'           => trim($this->body),
            // ⚠️ البلاغ السرّي بلا IP ولا متصفح (والبصمة فارغة من identityAttributes)
            'ip_address'     => $this->confidential() ? null : $ip,
            'user_agent'     => $this->confidential() ? null : request()->userAgent(),
        ]);
    }

    protected function rules(): array
    {
        $identity = $this->identityRequired() ? 'required' : 'nullable';
        $employee = $this->config['employee'];

        return [
            'name'           => [$identity, 'string', 'max:100'],
            'national_id'    => [$identity, new EgyptianNationalId],
            // الهاتف إلزامي في كل الأنواع (قرار 2026-12-05 مؤقتاً) — الاسم والرقم القومي بحسب النوع
            'phone'          => ['required', 'regex:/^01[0125]\d{8}$/'],
            ...($this->requiresOffice() ? [
                'governorate_id' => ['required', 'exists:governorates,id'],
                'office_id'      => ['required', new PublicFeedbackOffice],
            ] : []),
            'employee_name'  => $employee ? [$employee === 'required' ? 'required' : 'nullable', 'string', 'max:150'] : ['nullable'],
            'body'           => ['required', 'string', 'max:2000'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name'           => 'الاسم',
            'national_id'    => 'الرقم القومي',
            'phone'          => 'رقم الهاتف',
            'governorate_id' => 'المحافظة',
            'office_id'      => 'المقر',
            'employee_name'  => $this->config['employee_label'] ?? 'اسم الموظف',
            'body'           => $this->config['body_label'],
        ];
    }

    public function render()
    {
        return view('livewire.feedback.message')
            ->title(trim(implode(' ', $this->config['title'])));
    }
}
