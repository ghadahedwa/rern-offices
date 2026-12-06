<?php

namespace App\Support;

/**
 * رابط «بوابة المقرات» (طلب المستخدمة 2026-12-03): لينكٌ واحد للمستشار يفتح كارتَي البحث الميداني
 * واحتياجات المقرات — بدل لينكين. سلوك الرابطين نفسه (سرٌّ طويل · إيقاف · تغيير · QR) بمفاتيح وراوت مستقلين.
 * ⚠️ إيقاف البوابة لا يمسّ الاستبيانين: يبقيان بلينكيهما الأصليين، وكل كارت يتبع لينكه (OfficesPortal).
 */
class OfficesPortalLink extends FieldVisitLink
{
    public const KEY_TOKEN  = 'offices_portal.token';
    public const KEY_ACTIVE = 'offices_portal.active';

    public const ROUTE = 'offices-portal';
}
