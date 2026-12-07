<?php

namespace App\Support\Surveys;

/**
 * أنواع أسئلة منشئ الاستبيانات — **المصدر الواحد**: صفحة البناء (القائمة وما يُطلب لكل نوع) ·
 * صفحة التعبئة (الرسم وقواعد التحقق) · الحفظ (العمود الذي تقع فيه الإجابة) · الردود لاحقاً.
 *
 * القائمة ثابتة في الكود والأسئلة نفسها بيانات: نوعٌ جديد (رفع صورة · شبكة) يُضاف هنا مرةً
 * فيصير متاحاً لكل الاستبيانات، ولا يمسّ القديمة.
 *
 * column: عمود الإجابة في survey_answers · options: يُكتب له خيارات · answerable: له إجابة أصلاً
 */
class QuestionTypes
{
    public const TEXT     = 'text';
    public const TEXTAREA = 'textarea';
    public const NUMBER   = 'number';
    public const DATE     = 'date';
    public const SINGLE   = 'single';
    public const DROPDOWN = 'dropdown';
    public const MULTI    = 'multi';
    public const STARS    = 'stars';
    public const SCALE    = 'scale';
    public const SECTION  = 'section';

    /** بترتيب أزرار «إضافة سؤال» */
    public const TYPES = [
        self::TEXT     => ['icon' => '✎',  'column' => 'value_text',   'options' => false, 'answerable' => true],
        self::TEXTAREA => ['icon' => '¶',  'column' => 'value_text',   'options' => false, 'answerable' => true],
        self::NUMBER   => ['icon' => '#',  'column' => 'value_number', 'options' => false, 'answerable' => true],
        self::DATE     => ['icon' => '📅', 'column' => 'value_date',   'options' => false, 'answerable' => true],
        self::SINGLE   => ['icon' => '◉',  'column' => 'value_text',   'options' => true,  'answerable' => true],
        self::DROPDOWN => ['icon' => '▾',  'column' => 'value_text',   'options' => true,  'answerable' => true],
        self::MULTI    => ['icon' => '☑',  'column' => 'value_text',   'options' => true,  'answerable' => true],
        self::STARS    => ['icon' => '★',  'column' => 'value_number', 'options' => false, 'answerable' => true],
        self::SCALE    => ['icon' => '⓪',  'column' => 'value_number', 'options' => false, 'answerable' => true],
        self::SECTION  => ['icon' => '▬',  'column' => null,           'options' => false, 'answerable' => false],
    ];

    public const MAX_TEXT     = 500;
    public const MAX_TEXTAREA = 5000;
    public const STARS_MAX    = 5;
    public const SCALE_MAX    = 10;
    /** حدّ الرقم المخزَّن (decimal 15,2) */
    public const NUMBER_LIMIT = 9999999999999;

    public static function keys(): array
    {
        return array_keys(self::TYPES);
    }

    public static function exists(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    public static function label(string $type): string
    {
        return __('home.sv_type_'.$type);
    }

    public static function icon(string $type): string
    {
        return self::TYPES[$type]['icon'] ?? '';
    }

    public static function hasOptions(string $type): bool
    {
        return self::TYPES[$type]['options'] ?? false;
    }

    public static function isAnswerable(string $type): bool
    {
        return self::TYPES[$type]['answerable'] ?? false;
    }

    /**
     * هل يُعلَّم السؤال «إجباري»؟ — العنوان لا إجابة له، و**الرقم المتروك فارغاً يُحسب صفراً** (قرار المستخدمة
     * 2026-12-07، كالشئون المالية) فلا معنى لإلزامه: يُحفظ ٠ مكان الفراغ.
     */
    public static function canBeRequired(string $type): bool
    {
        return self::isAnswerable($type) && $type !== self::NUMBER;
    }

    public static function column(string $type): ?string
    {
        return self::TYPES[$type]['column'] ?? null;
    }

    /**
     * قواعد التحقق لإجابة سؤال في صفحة التعبئة — والخيارات من السؤال نفسه (قائمة بيضاء):
     * مفتاحٌ مدسوس من المتصفح يُرفض.
     *
     * @param  array{type: string, required: bool, options: ?array, settings: ?array}  $question
     */
    public static function rules(array $question): array
    {
        $required = $question['required'] ? 'required' : 'nullable';
        $keys = array_column($question['options'] ?? [], 'key');

        return match ($question['type']) {
            self::TEXT     => [$required, 'string', 'max:'.self::MAX_TEXT],
            self::TEXTAREA => [$required, 'string', 'max:'.self::MAX_TEXTAREA],
            self::NUMBER   => array_merge([$required, 'numeric'],
                isset($question['settings']['min']) ? ['min:'.$question['settings']['min']] : ['min:-'.self::NUMBER_LIMIT],
                isset($question['settings']['max']) ? ['max:'.$question['settings']['max']] : ['max:'.self::NUMBER_LIMIT]),
            self::DATE     => [$required, 'date_format:Y-m-d'],
            self::SINGLE, self::DROPDOWN => [$required, 'string', 'in:'.implode(',', $keys)],
            self::MULTI    => [$question['required'] ? 'required' : 'nullable', 'array', $question['required'] ? 'min:1' : 'min:0'],
            self::STARS    => [$required, 'integer', 'between:1,'.self::STARS_MAX],
            self::SCALE    => [$required, 'integer', 'between:0,'.self::SCALE_MAX],
            default        => [],
        };
    }

    /** قاعدة كل عنصرٍ في الاختيار المتعدد */
    public static function itemRules(array $question): array
    {
        return ['string', 'distinct', 'in:'.implode(',', array_column($question['options'] ?? [], 'key'))];
    }

    /** الإجابة فارغة؟ — ⚠️ الصفر قيمة صحيحة في المقياس والرقم، فلا فحص «فارغ» بالقيمة الحقيقية */
    public static function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
