<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;

/**
 * رابط فورم البحث الميداني — الحساب الوحيد الذي يحمله القائم بالزيارة (طلب العميل: «اللي معاه
 * اللينك هو اللي هيقدر يخش»). الرمز في الرابط سرٌّ طويل لا `/field-visit` مكشوف، ويُدار من
 * شاشة الزيارات (سوبر أدمن): إيقاف · تشغيل · تغيير (القديم يتوقف فوراً إن تسرّب).
 */
class FieldVisitLink
{
    public const KEY_TOKEN  = 'field_visit.token';
    public const KEY_ACTIVE = 'field_visit.active';

    public const TOKEN_LENGTH = 24;

    /** راوت الفورم العام — رابط احتياجات المقرات (OfficeNeedsLink) يرثه بمفاتيحه وراوته */
    public const ROUTE = 'field-visit.form';

    /** الرمز الحالي — يُنشأ أول مرة يطلبه السوبر أدمن */
    public static function token(?User $by = null): string
    {
        $token = SystemSettings::get(static::KEY_TOKEN);

        if (! $token) {
            $token = static::regenerate($by);
        }

        return $token;
    }

    public static function isActive(): bool
    {
        // بلا قيمة = مفتوح: الرابط يُنشأ مفتوحاً، والإيقاف قرارٌ صريح
        return SystemSettings::get(static::KEY_ACTIVE) !== '0';
    }

    /** هل يفتح هذا الرمز الفورم الآن؟ المقارنة بزمنٍ ثابت (hash_equals) */
    public static function accepts(?string $token): bool
    {
        $current = SystemSettings::get(static::KEY_TOKEN);

        return $current && is_string($token) && hash_equals($current, $token);
    }

    public static function setActive(bool $active, User $by): void
    {
        SystemSettings::put(static::KEY_ACTIVE, $active ? '1' : '0', $by);
    }

    public static function regenerate(?User $by): string
    {
        $token = Str::random(static::TOKEN_LENGTH);
        SystemSettings::put(static::KEY_TOKEN, $token, $by);

        return $token;
    }

    public static function url(?User $by = null): string
    {
        return route(static::ROUTE, static::token($by));
    }

    /** الـQR بصيغة SVG — يُعرض في الشاشة ويُنزَّل للطباعة */
    public static function qrSvg(string $url, int $size = 320): string
    {
        $svg = (new Writer(new ImageRenderer(
            new RendererStyle($size, 1, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(39, 39, 42))),
            new SvgImageBackEnd,
        )))->writeString($url);

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }
}
