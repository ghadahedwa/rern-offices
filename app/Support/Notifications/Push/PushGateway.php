<?php

namespace App\Support\Notifications\Push;

use App\Models\PushSubscription;

/**
 * القناة إلى خدمات الإشعارات (Google · Apple · Mozilla · Microsoft). واجهةٌ لتُستبدل في الاختبارات —
 * الاختبار لا يطلب خدمةً خارجية.
 */
interface PushGateway
{
    /**
     * يرسل الرسالة إلى الأجهزة ويُرجع عناوين الاشتراكات المنتهية (أُلغي إذنها أو حُذف التطبيق) لتُحذف.
     *
     * @param  iterable<PushSubscription>  $subscriptions
     * @return array<int, string> endpoints منتهية
     */
    public function deliver(iterable $subscriptions, string $payload, array $options = []): array;
}
