<?php

namespace App\Livewire\Feedback;

use App\Livewire\Feedback\Concerns\InteractsWithFeedbackGate;
use App\Models\FeedbackSatisfaction;
use App\Rules\PublicFeedbackOffice;
use App\Services\FeedbackGate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * «مدى رضائك بشكل عام» — عشر نجوم + المحافظة والمقر والهاتف (إلزامية بقرار المستخدمة 2026-12-09).
 *
 * الحماية كباقي فورمات البوابة (trait InteractsWithFeedbackGate): honeypot · سقف الـIP في الدقيقة ·
 * سقف اليوم لكل (IP + مقر) · قفل أسبوع لكل مقر بالهاتف أو بصمة الجهاز.
 *
 * ⚠️ الدرجة تصل من المتصفح فتُفحص بقائمة السلّم، والمقر بـPublicFeedbackOffice، والمحافظة تُشتق من المقر.
 */
#[Layout('components.layouts.feedback')]
class Satisfaction extends Component
{
    use InteractsWithFeedbackGate;

    /* الهوية: لا اسم ولا رقم قومي — الخانتان تبقيان فارغتين ولا تُحفظان (identityPolicy = none) */
    public string $name = '';
    public string $national_id = '';
    public string $phone = '';
    public ?int $governorate_id = null;
    public ?int $office_id = null;

    /** الدرجة المختارة (١–١٠) — null قبل الاختيار. */
    public ?int $score = null;

    public bool $submitted = false;

    public function mount(): void
    {
        $this->resumeFromCarry();
    }

    protected function feedbackType(): string
    {
        return FeedbackGate::TYPE_SATISFACTION;
    }

    /** الهاتف إلزامي، والاسم والرقم القومي لا يظهران. */
    protected function identityPolicy(): array
    {
        return ['name' => 'none', 'national_id' => 'none', 'phone' => 'required'];
    }

    public function updatedOfficeId(): void
    {
        $this->evaluateGate();
    }

    public function updatedPhone(): void
    {
        $this->evaluateGate();
    }

    protected function rules(): array
    {
        return [
            ...$this->identityRules(),
            'governorate_id' => ['required', 'exists:governorates,id'],
            'office_id'      => ['required', new PublicFeedbackOffice],
            'score'          => ['required', 'integer', 'between:'.FeedbackSatisfaction::MIN.','.FeedbackSatisfaction::MAX],
        ];
    }

    protected function messages(): array
    {
        return $this->identityMessages() + [
            'score.required' => 'اختر عدد النجوم أولاً.',
            'score.between'  => 'اختر عدد النجوم أولاً.',
            'score.integer'  => 'اختر عدد النجوم أولاً.',
        ];
    }

    protected function validationAttributes(): array
    {
        return ['phone' => 'رقم الهاتف', 'governorate_id' => 'المحافظة', 'office_id' => 'المقر', 'score' => 'عدد النجوم'];
    }

    protected function persist(string $ip): void
    {
        FeedbackSatisfaction::create([
            'score'          => $this->score,
            'governorate_id' => $this->officeGovernorateId(),
            'office_id'      => $this->office_id,
            'phone'          => $this->identityValue('phone') ?: null,
            'device_token'   => $this->gateDeviceToken() ?: null,
            'ip_address'     => $ip,
            'user_agent'     => request()->userAgent(),
        ]);
    }

    public function render()
    {
        return view('livewire.feedback.satisfaction', ['labels' => FeedbackSatisfaction::LABELS])
            ->title('مدى رضائك بشكل عام');
    }
}
