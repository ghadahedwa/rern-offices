<?php

namespace App\Support;

/**
 * توحيد النص العربي للبحث — يوحّد أشكال الألف والياء والتاء المربوطة ويزيل المسافات.
 * (التشكيل خارج التوحيد حالياً.)
 *
 * نفس التحويلات تُطبَّق على:
 *   - كلمة البحث   → normalize()   (في PHP)
 *   - عمود القاعدة → sqlNormalize() (في SQL بـ REPLACE، للحفاظ على الـ pagination)
 */
class ArabicText
{
    /** خريطة التوحيد: شكل الحرف => الشكل الموحّد */
    protected const MAP = [
        'أ' => 'ا',
        'إ' => 'ا',
        'آ' => 'ا',
        'ٱ' => 'ا',
        'ى' => 'ي',
        'ة' => 'ه',
    ];

    /**
     * أشكال العرض (Presentation Forms-B: U+FE80–U+FEFC) ← الحرف الأصلي، بترتيب الكتلة:
     * [الحرف, عدد أشكاله]. نصٌّ منسوخ من تقرير PDF يصل بهذه الأشكال («ﺭﻭﺍﻥ» لا «روان»)
     * فلا يطابق شيئاً — بلاغ المستخدمة 2026-12-14 من بيان العاملين.
     * ⚠️ جدولٌ لا `Normalizer` (امتداد intl غير مضمون على السيرفر).
     */
    protected const PRESENTATION_FORMS = [
        ['ء', 1], ['آ', 2], ['أ', 2], ['ؤ', 2], ['إ', 2], ['ئ', 4], ['ا', 2], ['ب', 4],
        ['ة', 2], ['ت', 4], ['ث', 4], ['ج', 4], ['ح', 4], ['خ', 4], ['د', 2], ['ذ', 2],
        ['ر', 2], ['ز', 2], ['س', 4], ['ش', 4], ['ص', 4], ['ض', 4], ['ط', 4], ['ظ', 4],
        ['ع', 4], ['غ', 4], ['ف', 4], ['ق', 4], ['ك', 4], ['ل', 4], ['م', 4], ['ن', 4],
        ['ه', 4], ['و', 2], ['ى', 2], ['ي', 4], ['لآ', 2], ['لأ', 2], ['لإ', 2], ['لا', 2],
    ];

    /** @return array<string, string> شكل العرض => الحرف الأصلي */
    public static function presentationMap(): array
    {
        static $map = null;

        if ($map === null) {
            $map = [];
            $code = 0xFE80;
            foreach (self::PRESENTATION_FORMS as [$letter, $count]) {
                for ($i = 0; $i < $count; $i++) {
                    $map[mb_chr($code++, 'UTF-8')] = $letter;
                }
            }
        }

        return $map;
    }

    /** توحيد نص في PHP (لكلمة البحث). */
    public static function normalize(?string $text): string
    {
        $text = strtr((string) $text, self::presentationMap());
        $text = str_replace(array_keys(self::MAP), array_values(self::MAP), (string) $text);

        // إزالة كل المسافات
        return preg_replace('/\s+/u', '', $text) ?? '';
    }

    /** تعبير SQL يوحّد عموداً بنفس القواعد (نفس MAP + إزالة المسافات). */
    public static function sqlNormalize(string $column): string
    {
        $expr = $column;

        foreach (self::MAP as $from => $to) {
            $expr = "REPLACE({$expr}, '{$from}', '{$to}')";
        }

        // إزالة المسافات
        return "REPLACE({$expr}, ' ', '')";
    }

    /**
     * تقصير نصّ للعرض في منسدلة أو خلية ضيّقة — **القصّ عند حدّ كلمة**.
     *
     * ⚠️ أسماء المقرات تبلغ ١٣٦ حرفاً («حفظ مستغل ( الدفترخانة ومخازن … ) مكتب طنطا
     *    محافظة الغربية»)، والمنسدلة تتّسع لأطول خيار فيها فيخرج جزؤها عن الشاشة.
     * ⚠️ ولا يُقصّ بـ`mb_substr` وحدها: القصّ يقع وسط الكلمة بلا علامة قطع
     *    («توثيق كفر الدوار النموذ»)، فيُرجَع إلى آخر مسافة قبل الحدّ.
     *    والنص الكامل يبقى في `title` — التقصير للعرض لا للبيانات.
     */
    public static function shorten(?string $text, int $max = 45): string
    {
        $text = trim((string) $text);

        if ($text === '' || mb_strlen($text) <= $max) {
            return $text;
        }

        $cut       = mb_substr($text, 0, $max);
        $lastSpace = mb_strrpos($cut, ' ');

        return rtrim($lastSpace ? mb_substr($cut, 0, $lastSpace) : $cut).' …';
    }
}
