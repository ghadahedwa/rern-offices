<?php

namespace App\Services;

use App\Models\FeedbackDigitalRating;
use App\Models\FeedbackMessage;
use App\Models\FeedbackRating;
use App\Models\FeedbackRejectedAttempt;
use App\Models\FeedbackSatisfaction;
use App\Models\FeedbackSuggestion;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * بوابة حماية بوابة رأي المواطن — مشتركة بين الفورمات الثلاثة (التقييم · المقترحات · المنصات الرقمية).
 * تفحص: التكرار (هوية أو بصمة جهاز خلال المدة) + سقف الـIP اليومي لكل مقر
 * + صمّام البوتات (IP في الدقيقة)، وتسجّل المرفوض.
 * الـ honeypot يُفحص داخل المكوّن (حقل مخفي). الحفظ يتم في المكوّن.
 */
class FeedbackGate
{
    public const TYPE_RATING = 'rating';
    public const TYPE_SUGGESTION = 'suggestion';
    public const TYPE_DIGITAL = 'digital';
    public const TYPE_SATISFACTION = 'satisfaction';

    /** أنواع الفورمات — والرسائل النصية بعدها من FeedbackMessage::types() (انظر types()). */
    public const TYPES = [self::TYPE_RATING, self::TYPE_SUGGESTION, self::TYPE_DIGITAL, self::TYPE_SATISFACTION];

    /** كل الأنواع — تقرؤها شاشة المحاولات المرفوضة في فلترها. */
    public static function types(): array
    {
        return [...self::TYPES, ...FeedbackMessage::types()];
    }

    /**
     * جدول كل نوع. ⚠️ **النوع المجهول استثناء لا سقوط إلى التقييمات** — كان الكود
     * `suggestion ? … : Rating` فصار الفورم الثالث يُفحص تكراره على جدول التقييمات
     * صامتاً: يُحجب مَن قيّم الخدمة، ولا يُحجب مَن كرّر تقييم المنصات.
     *
     * @return class-string<\Illuminate\Database\Eloquent\Model>
     */
    public function modelFor(string $type): string
    {
        return match ($type) {
            self::TYPE_RATING     => FeedbackRating::class,
            self::TYPE_SUGGESTION => FeedbackSuggestion::class,
            self::TYPE_DIGITAL    => FeedbackDigitalRating::class,
            self::TYPE_SATISFACTION => FeedbackSatisfaction::class,
            default              => FeedbackMessage::isType($type)
                ? FeedbackMessage::class
                : throw new \InvalidArgumentException("نوع رأي غير معروف: {$type}"),
        };
    }

    /**
     * استعلام صفوف النوع وحده. ⚠️ الرسائل أنواعٌ في جدولٍ واحد، فبلا `ofType` كان
     * مَن شكر موظفاً يُحجب عن الإبلاغ عن مشكلة في المقر نفسه.
     */
    private function queryFor(string $type): \Illuminate\Database\Eloquent\Builder
    {
        $model = $this->modelFor($type);

        return $model === FeedbackMessage::class
            ? FeedbackMessage::query()->ofType($type)
            : $model::query();
    }

    /**
     * لو وُجد إرسال سابق بنفس (الرقم القومي أو الهاتف أو بصمة الجهاز) + المقر
     * خلال المدة، تُرجع تاريخ السماح القادم (آخر إرسال + المدة)، وإلا null.
     *
     * الهوية صارت اختيارية، فالمفاتيح الثلاثة اختيارية هنا ويُبنى الشرط من
     * الموجود منها وحده. الهاتف معرّف شخصي (المواطن يُدخل رقمه هو حتى على جهاز
     * غيره)، وبصمة الجهاز مفتاح المجهول.
     *
     * ⚠️ **بلا مفتاح واحد على الأقل تُرجع null فوراً** — لا تُبنى مجموعة شرطٍ
     * فارغة: `where(fn ($q) => …)` بلا شروط تطابق **كل** الصفوف، فيصير أول
     * تقييم للمقر حاجزاً لكل المواطنين بعده.
     */
    public function duplicateRetryDate(string $type, ?string $nationalId, ?string $phone, ?string $deviceToken, ?int $officeId): ?CarbonInterface
    {
        return $this->duplicateMatch($type, $nationalId, $phone, $deviceToken, $officeId)['retry'] ?? null;
    }

    /**
     * مثل duplicateRetryDate ومعه **سبب المطابقة** لسجل الرفض: بأي مفتاح طابق ومع أي رأي.
     *
     * ⚠️ الرفض يسجّل الهوية المكتوبة في المحاولة، وقد لا تكون هي هوية الرأي السابق
     * (المطابقة بالبصمة وحدها). بلا هذا السبب يبحث المدير بالرقم فلا يجد رأياً فيظنّ خللاً.
     *
     * ⚠️ `$officeId = null` لنوعٍ بلا مقر (فكرة التطوير): القفل على صفوفه بلا مقر —
     * فكرة واحدة في الأسبوع أياً كان موضوعها، لا قفلٌ لكل مقر.
     *
     * @return array{retry: CarbonInterface, match: array{matched_by: string, matched_id: int, matched_at: CarbonInterface}}|null
     */
    public function duplicateMatch(string $type, ?string $nationalId, ?string $phone, ?string $deviceToken, ?int $officeId): ?array
    {
        $keys = array_filter([
            'national_id'  => (string) $nationalId,
            'phone'        => (string) $phone,
            'device_token' => (string) $deviceToken,
        ], fn ($value) => $value !== '');

        if ($keys === []) {
            return null;
        }

        $windowDays = (int) config('feedback.window_days', 7);

        // withTrashed: الصف المحذوف إدارياً (سلة المحذوفات) يظل حارساً للنافذة.
        // بدونها يصير حذف رأي عبثي من شاشة النتائج إذناً لصاحبه بإعادة إرساله فوراً.
        $last = $this->queryFor($type)
            ->withTrashed()
            ->when($officeId === null,
                fn ($q) => $q->whereNull('office_id'),
                fn ($q) => $q->where('office_id', $officeId))
            ->where(function ($q) use ($keys) {
                foreach ($keys as $column => $value) {
                    $q->orWhere($column, $value);
                }
            })
            ->where('created_at', '>=', now()->subDays($windowDays))
            ->latest('created_at')
            ->first();

        if (! $last) {
            return null;
        }

        $matchedBy = array_keys(array_filter($keys, fn ($value, $column) => (string) $last->{$column} === $value, ARRAY_FILTER_USE_BOTH));

        return [
            'retry' => $last->created_at->copy()->addDays($windowDays),
            'match' => [
                'matched_by' => implode(',', $matchedBy),
                'matched_id' => $last->getKey(),
                'matched_at' => $last->created_at,
            ],
        ];
    }

    /**
     * قفل «رضاك عن الخدمة»: تاريخ السماح القادم لهذا الجهاز، أو null.
     *
     * جدوله بلا هوية ولا مقر، فلا يمرّ بـduplicateMatch (أعمدته غير موجودة فيه).
     * ⚠️ بلا رمز جهاز يُرجع null فوراً — شرطٌ فارغ يطابق كل الصفوف فيحجب الجميع.
     */
    public function satisfactionRetryDate(?string $deviceToken): ?CarbonInterface
    {
        if ((string) $deviceToken === '') {
            return null;
        }

        $windowDays = (int) config('feedback.window_days', 7);

        $last = FeedbackSatisfaction::query()
            ->where('device_token', $deviceToken)
            ->where('created_at', '>=', now()->subDays($windowDays))
            ->latest('created_at')
            ->first();

        return $last?->created_at->copy()->addDays($windowDays);
    }

    /** سقف الإرسال اليومي من خط إنترنت واحد لهذا الكارت — العدّاد في الذاكرة المؤقتة، لا IP محفوظ. */
    public function satisfactionIpCapExceeded(string $ip): bool
    {
        return RateLimiter::tooManyAttempts(
            'feedback:satisfaction:'.$ip,
            (int) config('feedback.ip_max_per_day_per_office', 30),
        );
    }

    public function hitSatisfactionIpCap(string $ip): void
    {
        RateLimiter::hit('feedback:satisfaction:'.$ip, 86400);
    }

    /** هل تجاوز هذا الـ IP الحد المسموح في الدقيقة؟ (صمّام بوتات) */
    public function ipThrottled(string $ip): bool
    {
        return RateLimiter::tooManyAttempts(
            $this->ipKey($ip),
            (int) config('feedback.ip_max_per_minute', 10),
        );
    }

    /** يحتسب محاولة على هذا الـ IP (نافذة دقيقة). */
    public function hitIp(string $ip): void
    {
        RateLimiter::hit($this->ipKey($ip), 60);
    }

    /**
     * سقف الآراء من خط إنترنت واحد لمقر واحد في اليوم.
     *
     * السور الخارجي حين تُمسح الكوكيز أو يُفتح متصفح آخر: بصمة الجهاز تتغيّر،
     * والـIP أثبت نسبياً. ⚠️ وهو **حدّ خشن لا قفل**: شركات المحمول تجمع آلاف
     * المشتركين على IP واحد (CGNAT)، فالسقف مرتفع عمداً حتى لا يُحجب مواطن
     * عادي — يوقف السيل لا التكرار المفرد.
     *
     * ⚠️ **يُطبَّق على كل إرسال، المُعرَّف والمجهول معاً.** الرقم القومي والهاتف
     * غير موثَّقين: لو استُثني المُعرَّف لتخطّى السقفَ مَن يكتب هاتفاً مختلَقاً
     * في كل مرة — وهو بالضبط مَن وُضع السقف له.
     */
    public function officeIpCapExceeded(string $ip, ?int $officeId): bool
    {
        return RateLimiter::tooManyAttempts(
            $this->officeIpKey($ip, $officeId),
            (int) config('feedback.ip_max_per_day_per_office', 30),
        );
    }

    /** يحتسب إرسالاً ناجحاً على (IP + مقر) — نافذة يوم. */
    public function hitOfficeIpCap(string $ip, ?int $officeId): void
    {
        RateLimiter::hit($this->officeIpKey($ip, $officeId), 86400);
    }

    /**
     * يسجّل محاولة مرفوضة دون احتسابها في النتائج.
     *
     * @param  array{matched_by?: string, matched_id?: int, matched_at?: CarbonInterface}  $match  لرفض التكرار (من duplicateMatch)
     *
     * ⚠️ النوع السرّي (البلاغ عن سلوك) يُسجَّل رفضه **بلا IP ولا متصفح** — وإلا صار سجلّ
     * المرفوضات طريقاً إلى جهاز المُبلِّغ (والبصمة يمرّرها المكوّن فارغةً أصلاً).
     */
    public function logRejection(string $type, string $reason, ?string $nationalId, ?string $phone, ?int $officeId, Request $request, ?string $deviceToken = null, array $match = []): void
    {
        // «رضاك عن الخدمة» بلا هوية بتصميمه: لا IP ولا متصفح ولا بصمة مع رفضه (الورقة: لا يُخزَّن IP خاماً)
        $confidential = $type === self::TYPE_SATISFACTION
            || (FeedbackMessage::isType($type) && FeedbackMessage::isConfidential($type));

        FeedbackRejectedAttempt::create([
            'type'         => $type,
            'national_id'  => $nationalId ?: null,
            'phone'        => $phone ?: null,
            'device_token' => $confidential ? null : ($deviceToken ?: null),
            'office_id'    => $officeId,
            'reason'       => $reason,
            'matched_by'   => ($match['matched_by'] ?? '') ?: null,
            'matched_id'   => $match['matched_id'] ?? null,
            'matched_at'   => $match['matched_at'] ?? null,
            'ip_address'   => $confidential ? null : $request->ip(),
            'user_agent'   => $confidential ? null : $request->userAgent(),
        ]);
    }

    private function ipKey(string $ip): string
    {
        return 'feedback:'.$ip;
    }

    /** المقر الغائب (نوعٌ بلا مقر) سقفٌ واحد للخط نفسه: «0». */
    private function officeIpKey(string $ip, ?int $officeId): string
    {
        return 'feedback:office:'.$ip.':'.($officeId ?? 0);
    }
}
