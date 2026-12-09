<?php

namespace App\Livewire\Feedback;

use App\Models\FeedbackSatisfaction;
use App\Services\FeedbackGate;
use App\Support\FeedbackDevice;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * «رضاك عن الخدمة» — عشر نجوم بلا اسم ولا رقم قومي ولا هاتف ولا مقر.
 *
 * الحماية بلا هوية: رمز الجهاز (FeedbackDevice) يقفل تقييماً واحداً كل `window_days`،
 * وسقط الـIP اليومي صمّامٌ خشن، وhoneypot. والـIP لا يُحفظ مع التقييم ولا مع رفضه.
 *
 * ⚠️ الدرجة تصل من المتصفح فتُفحص بقائمة السلّم، لا بما أرسله العميل.
 */
#[Layout('components.layouts.feedback')]
class Satisfaction extends Component
{
    /** الدرجة المختارة (١–١٠) — null قبل الاختيار. */
    public ?int $score = null;

    /** حقل مصيدة مخفي — لو اتملأ فهو بوت. */
    public string $website = '';

    public bool $submitted = false;

    /** محجوب بقاعدة التكرار؟ */
    public bool $blocked = false;

    public string $retryDate = '';

    public function mount(): void
    {
        // يُصدر رمز الجهاز مع تحميل الصفحة (قبل أي تفاعل)، ويُظهر الحجب من أول فتح بلا تسجيل رفض.
        $this->evaluate(logRejection: false);
    }

    public function submit(): void
    {
        $gate = app(FeedbackGate::class);
        $ip = (string) request()->ip();

        // 1) honeypot — بوت: «شكراً» بلا حفظ حتى لا يعرف أنه انكشف
        if (trim($this->website) !== '') {
            $gate->logRejection(FeedbackGate::TYPE_SATISFACTION, 'honeypot', null, null, null, request());
            $this->submitted = true;

            return;
        }

        $this->validate(
            ['score' => ['required', 'integer', 'between:'.FeedbackSatisfaction::MIN.','.FeedbackSatisfaction::MAX]],
            ['score.required' => 'اختر درجة من النجوم أولاً.', 'score.between' => 'اختر درجة من النجوم أولاً.', 'score.integer' => 'اختر درجة من النجوم أولاً.'],
        );

        // 2) صمّام البوتات (IP في الدقيقة)
        if ($gate->ipThrottled($ip)) {
            $gate->logRejection(FeedbackGate::TYPE_SATISFACTION, 'rate_limit', null, null, null, request());
            $this->addError('gate', 'تم استقبال عدد كبير من المحاولات من جهازك، برجاء المحاولة بعد قليل.');

            return;
        }
        $gate->hitIp($ip);

        // 3) سقف اليوم من خط واحد
        if ($gate->satisfactionIpCapExceeded($ip)) {
            $gate->logRejection(FeedbackGate::TYPE_SATISFACTION, 'ip_daily_cap', null, null, null, request());
            $this->addError('gate', 'تم استقبال عدد كبير من التقييمات من نفس شبكة الإنترنت اليوم، برجاء المحاولة غداً.');

            return;
        }

        // 4) قفل الجهاز
        $this->evaluate(logRejection: true);
        if ($this->blocked) {
            return;
        }

        // 5) الحفظ — ويُحتسب على السقف الناجحُ وحده
        DB::transaction(fn () => FeedbackSatisfaction::create([
            'score'        => $this->score,
            'device_token' => app(FeedbackDevice::class)->token(),
        ]));
        $gate->hitSatisfactionIpCap($ip);

        $this->submitted = true;
    }

    /**
     * فحص القفل. ⚠️ الرمز يُقرأ من الطلب (كوكي مشفَّر) لا من خاصية عامة — خصائص Livewire تُزوَّر.
     * يُسجَّل الرفض مرة واحدة عند الدخول في الحجب لا مع كل فحص.
     */
    private function evaluate(bool $logRejection): void
    {
        $wasBlocked = $this->blocked;
        $retry = app(FeedbackGate::class)->satisfactionRetryDate(app(FeedbackDevice::class)->token());

        $this->blocked = $retry !== null;
        $this->retryDate = $retry ? $this->arabicDate($retry) : '';

        if ($this->blocked && ! $wasBlocked && $logRejection) {
            app(FeedbackGate::class)->logRejection(FeedbackGate::TYPE_SATISFACTION, 'duplicate_window', null, null, null, request());
        }
    }

    private function arabicDate(\Carbon\CarbonInterface $date): string
    {
        return strtr($date->locale('ar')->translatedFormat('j F Y'), ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤',
            '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
    }

    public function render()
    {
        return view('livewire.feedback.satisfaction', ['labels' => FeedbackSatisfaction::LABELS])
            ->title('مدى رضائك بشكل عام');
    }
}
