<?php

/*
 * إشعارات الموبايل (Web Push) — فوق مركز التنبيهات: التنبيه يُنشأ في الجرس دائماً،
 * ويرنّ على الجهاز ما اختاره المنتِج (OpinionNotifications::pushes) خارج ساعات الهدوء.
 *
 * ⚠️ المفتاحان لكل بيئة (محلي · سيرفر) — يُولَّدان مرة بـ VAPID::createVapidKeys().
 *    تغييرهما يُبطل كل اشتراكات الأجهزة (يلزم تفعيلٌ جديد من كل مستخدم).
 *    بلا مفتاحين: لا إرسال ولا اشتراك (الميزة مطفأة لا عطل).
 */
return [
    'public_key'  => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),

    // هوية المُرسِل لخدمات الإشعارات (Google · Apple) — رابط الموقع لا بريد شخصي
    'subject' => env('VAPID_SUBJECT', env('APP_URL', 'https://rern-online.com')),

    // ساعات الهدوء بتوقيت القاهرة: لا رنين من quiet_from حتى quiet_to (التنبيه يبقى في الجرس).
    // ⚠️ مطفأة (القيمتان متساويتان) بقرار المستخدمة 2026-12-13: «في أي وقت». تُشغَّل من .env (مثلاً ٢٢ و٨) بلا كود.
    // درجة الاستعجال (very-low · low · normal · high): high يوصل والموبايل في السكون
    'urgency' => env('WEBPUSH_URGENCY', 'high'),

    'quiet_from' => (int) env('WEBPUSH_QUIET_FROM', 0),
    'quiet_to'   => (int) env('WEBPUSH_QUIET_TO', 0),

    // كم تحتفظ خدمة الإشعارات بالرسالة لجهازٍ مغلق (ثوانٍ) — يومٌ: بلاغٌ أقدم منه في الجرس
    'ttl' => 86400,

    // مهلة طلب الإرسال لخدمة الإشعارات (ثوانٍ)
    'timeout' => 10,

    // خدمات الإشعارات المعروفة وحدها تُقبل عناوين اشتراكها — السيرفر يرسل إلى العنوان المحفوظ،
    // فعنوانٌ حرّ من المتصفح كان سيجعله يطلب أي رابط (داخلياً كان أو خارجياً)
    'allowed_hosts' => [
        'fcm.googleapis.com',
        'android.googleapis.com',
        'push.apple.com',
        'push.services.mozilla.com',
        'notify.windows.com',
    ],
];
