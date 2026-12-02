<?php

namespace App\Support;

/**
 * رابط استبيان «احتياجات المقرات» (طلب م. محمد عبده 2026-12-02: «استبيان تاني بلينك تاني») —
 * سلوك رابط البحث الميداني نفسه (سرٌّ طويل · إيقاف · تغيير · QR) بمفاتيح وراوت مستقلين:
 * إيقاف أحدهما أو تغييره لا يمسّ الآخر.
 */
class OfficeNeedsLink extends FieldVisitLink
{
    public const KEY_TOKEN  = 'office_needs.token';
    public const KEY_ACTIVE = 'office_needs.active';

    public const ROUTE = 'office-needs.form';
}
