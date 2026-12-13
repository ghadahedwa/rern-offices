<?php

namespace App\Support\Notifications\Push;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** الإرسال الحقيقي بمكتبة minishlink/web-push (تشفير الرسالة وتوقيع VAPID). */
final class WebPushGateway implements PushGateway
{
    public function deliver(iterable $subscriptions, string $payload, array $options = []): array
    {
        $webPush = new WebPush(
            ['VAPID' => [
                'subject'    => config('webpush.subject'),
                'publicKey'  => config('webpush.public_key'),
                'privateKey' => config('webpush.private_key'),
            ]],
            ['TTL' => (int) config('webpush.ttl', 86400)],
            new Client(['timeout' => (int) config('webpush.timeout', 10)]),
        );

        foreach ($subscriptions as $sub) {
            $webPush->queueNotification(new Subscription(
                $sub->endpoint, $sub->public_key, $sub->auth_token, $sub->content_encoding ?: 'aes128gcm',
            ), $payload, $options);
        }

        $expired = [];

        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                $expired[] = $report->getEndpoint();
            } elseif (! $report->isSuccess()) {
                // فشلٌ عابر (شبكة · خدمة الإشعارات) — يُسجَّل ولا يُحذف الاشتراك
                Log::warning('push failed: '.mb_substr($report->getReason(), 0, 200));
            }
        }

        return $expired;
    }
}
