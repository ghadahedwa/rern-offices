<?php

namespace App\Support;

use App\Models\Office;

/**
 * بوابة المقرات: الكروت (استبيانٌ لكل كارت) والانتقال بين الاستبيانين بالاسم والمحافظة والمقر.
 *
 * ⚠️ كل كارت يتبع لينك استبيانه: الموقوف لا يظهر في البوابة ولا يُنتقل إليه.
 * ⚠️ «داخلٌ من البوابة» = رمز البوابة الصحيح في الـsession، مكتوباً عند فتحها وهي مفتوحة — لا معامل في الرابط:
 * زرّ الانتقال يكشف لينك الاستبيان الآخر، فمَن معه لينك استبيانٍ واحد لا يصل إلى الثاني.
 * ⚠️ الهوية المنقولة في الـsession لا في الرابط، وتُقرأ مرة واحدة (نمط `resume=1` في بوابة المواطن).
 */
class OfficesPortal
{
    public const SESSION_TOKEN = 'offices_portal.token';
    public const SESSION_CARRY = 'offices_portal.carry';

    /** الكروت بترتيبها: المفتاح => كلاس لينكه */
    public const SURVEYS = [
        'field-visit'  => FieldVisitLink::class,
        'office-needs' => OfficeNeedsLink::class,
    ];

    /** يُستدعى من صفحة البوابة بعد قبول رمزها */
    public static function enter(string $token): void
    {
        session([self::SESSION_TOKEN => $token]);
    }

    /** هل دخل هذا المتصفح من البوابة، وهي ما زالت مفتوحة بالرمز نفسه؟ */
    public static function isOpen(): bool
    {
        return OfficesPortalLink::accepts(session(self::SESSION_TOKEN)) && OfficesPortalLink::isActive();
    }

    /**
     * رابط الرجوع للبوابة — لكل مَن فتح استبياناً والبوابة مفتوحة، **ولو دخل باللينك القديم** (قرار المستخدمة
     * 2026-12-03، فيصل حامل لينك استبيانٍ واحد إلى الآخر عبر البوابة). زرّ الانتقال وحده يبقى لمن دخل منها.
     */
    public static function url(): ?string
    {
        return OfficesPortalLink::isActive() ? OfficesPortalLink::url() : null;
    }

    public static function surveyOpen(string $key): bool
    {
        $link = self::SURVEYS[$key] ?? null;

        return $link !== null && $link::isActive();
    }

    /** @return list<string> مفاتيح الاستبيانات المفتوحة — كروت البوابة */
    public static function openSurveys(): array
    {
        return array_values(array_filter(array_keys(self::SURVEYS), fn ($key) => self::surveyOpen($key)));
    }

    public static function surveyUrl(string $key): string
    {
        return (self::SURVEYS[$key])::url();
    }

    /**
     * الاستبيانات **المبنية** (منشئ الاستبيانات) التي علّمها المدير «يظهر في بوابة المقرات» — كروتٌ بعد الكارتين الثابتين،
     * الأحدث نشراً أولاً. كارتها يتبع حالة استبيانها (Survey::scopeInPortal) لا لينكاً من FieldVisitLink.
     * ⚠️ لا تدخل `SURVEYS` ولا الانتقال بالاسم والمقر (`carry`): ذاك مصمَّمٌ لاستبيانين بعينهما.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Survey>
     */
    public static function builtSurveys(): \Illuminate\Support\Collection
    {
        return \App\Models\Survey::inPortal()->orderByDesc('published_at')->orderByDesc('id')->get(['id', 'title', 'intro', 'token']);
    }

    /** هل يظهر زرّ الانتقال إلى الاستبيان الآخر؟ */
    public static function canCarryTo(string $key): bool
    {
        return self::isOpen() && self::surveyOpen($key);
    }

    /** يحفظ الاسم والمقر للاستبيان الآخر ويُرجع رابطه — null إن لم يُسمح بالانتقال */
    public static function carry(string $to, string $name, int $officeId): ?string
    {
        if (! self::canCarryTo($to)) {
            return null;
        }

        session([self::SESSION_CARRY => ['to' => $to, 'name' => $name, 'office_id' => $officeId]]);

        return self::surveyUrl($to).'?resume=1';
    }

    /**
     * ما نُقل لهذا الاستبيان: الاسم والمقر (والمحافظة من المقر نفسه) — يُمسح بعد قراءة واحدة.
     *
     * @return array{name: string, office: Office}|null
     */
    public static function pullCarry(string $key): ?array
    {
        $carry = session()->pull(self::SESSION_CARRY);

        if (! self::isOpen() || ! is_array($carry) || ($carry['to'] ?? null) !== $key) {
            return null;
        }

        $office = Office::find($carry['office_id'] ?? null);

        return $office ? ['name' => (string) ($carry['name'] ?? ''), 'office' => $office] : null;
    }
}
