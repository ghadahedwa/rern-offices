<?php

namespace App\Support\Notifications;

use App\Models\AppNotification;
use App\Models\PushSubscription;
use App\Support\Notifications\Push\PushGateway;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

use function Illuminate\Support\defer;

/**
 * إشعارات الموبايل (Web Push) — رنينٌ على الجهاز لتنبيهٍ أُنشئ في الجرس. عامٌّ لا يعرف موديولاً:
 * **المنتِج يقرّر أي التنبيهات ترنّ** ثم يستدعي `push()`، والقواعد العامة هنا:
 *
 *  - **بلا مفتاحَي VAPID لا إرسال** (الميزة مطفأة لا عطل).
 *  - **ساعات الهدوء** (`webpush.quiet_from` → `quiet_to` بتوقيت القاهرة): لا رنين، والتنبيه باقٍ في الجرس.
 *  - **الإرسال بعد الرد** (`defer`): لا يُبطئ إرسال المواطن ولا كتابة الإجراء، وفشله لا يُسقطهما.
 *  - **الاشتراك المنتهي يُحذف** (أُلغي الإذن أو حُذف التطبيق — ردّ 404/410 من الخدمة).
 */
final class PushSender
{
    public static function enabled(): bool
    {
        return filled(config('webpush.public_key')) && filled(config('webpush.private_key'));
    }

    /** ساعات الهدوء بتوقيت القاهرة — نافذةٌ تعبر منتصف الليل (٢٢ → ٨) أو داخل اليوم. */
    public static function isQuiet(?CarbonInterface $at = null): bool
    {
        $hour = (int) ($at ?? now())->setTimezone(config('app.display_timezone', 'Africa/Cairo'))->format('G');
        $from = (int) config('webpush.quiet_from', 22);
        $to   = (int) config('webpush.quiet_to', 8);

        if ($from === $to) {
            return false;
        }

        return $from > $to ? ($hour >= $from || $hour < $to) : ($hour >= $from && $hour < $to);
    }

    /** يرنّ تنبيهاً على أجهزة صاحبه — بعد الرد. */
    public static function push(AppNotification $notification): void
    {
        if (! self::enabled() || self::isQuiet()) {
            return;
        }

        defer(fn () => self::deliver($notification));
    }

    /** الإرسال الفعلي (يُستدعى بعد الرد). عامٌّ للاختبار. */
    public static function deliver(AppNotification $notification): void
    {
        try {
            $subs = PushSubscription::where('user_id', $notification->user_id)->get();

            Log::info('push deliver: notification='.$notification->id.' user='.$notification->user_id.' devices='.$subs->count());

            if ($subs->isEmpty()) {
                return;
            }

            $expired = app(PushGateway::class)->deliver($subs, json_encode(self::payload($notification), JSON_UNESCAPED_UNICODE), [
                // تنبيهٌ عن الموضوع نفسه يحلّ محلّ سابقه على الشاشة لا يتراكم
                'topic' => $notification->subject_key ? substr(hash('sha256', $notification->subject_key), 0, 32) : null,
            ]);

            if ($expired !== []) {
                PushSubscription::whereIn('endpoint_hash', array_map([PushSubscription::class, 'hashOf'], $expired))->delete();
            }
        } catch (\Throwable $e) {
            // الرنين تابعٌ: فشله لا يمسّ التنبيه في الجرس
            Log::warning('push error: '.$e->getMessage());
        }
    }

    /**
     * محتوى الإشعار على الشاشة — يُبنى من اللغة عند الإرسال (كسطر الجرس) لا يُخزَّن.
     *
     * `unread` = غير المقروء عند صاحبه لحظة الإرسال — رقم أيقونة التطبيق (sw.js) حتى يُفتح النظام.
     *
     * @return array{title: string, body: string, url: string, tag: ?string, unread: int}
     */
    public static function payload(AppNotification $notification): array
    {
        $line = NotificationPresenter::line($notification);

        return [
            'title' => $line['title'],
            'body'  => (string) ($line['sub'] ?? ''),
            // الضغط يمرّ بـ notifications.open فيُعلَّم مقروءاً في الجرس ثم يفتح رابطه
            'url'   => route('notifications.open', $notification->id),
            'tag'   => $notification->subject_key,
            'unread' => AppNotification::where('user_id', $notification->user_id)->whereNull('read_at')->count(),
        ];
    }
}
