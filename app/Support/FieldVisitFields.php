<?php

namespace App\Support;

use App\Models\FieldVisit;
use Illuminate\Validation\Rule;

/**
 * بنود الزيارة الميدانية في الفورم — يقرأ منها فورم الرابط (FieldVisit\Form) وصفحة التعديل داخل
 * النظام (الخطوة الرابعة في فورم المقر Offices\Create)، فلا تختلف قواعد التحقق ولا ما يُحفظ بين البابين.
 * الحالة: choices / staff / texts مصفوفات بمفاتيح الأعمدة، و daily_transactions نص.
 */
final class FieldVisitFields
{
    /** قوة المكتب بمفاتيحها الثمانية فارغة — `[]` تصل المتصفح مصفوفةَ JS فلا يتابع Alpine الإجمالي */
    public static function emptyStaff(): array
    {
        return array_fill_keys(array_keys(FieldVisit::STAFF), '');
    }

    /**
     * حالة الفورم من زيارة (أو فارغة بلا زيارة): البنود والمعاملات وقوة المكتب **والنصوص** —
     * الحفظ يعدّل الزيارة نفسها، فنصٌّ لا يُحمَّل يُمحى. لا الاسم ولا التاريخ.
     *
     * @return array{choices: array, texts: array, staff: array, daily_transactions: string}
     */
    public static function stateOf(?FieldVisit $visit): array
    {
        $pick = fn (array $columns) => collect($columns)
            ->mapWithKeys(fn ($c) => [$c => $visit?->{$c} === null ? null : (string) $visit->{$c}])
            ->filter(fn ($v) => $v !== null)
            ->all();

        return [
            'choices'            => $pick(array_keys(FieldVisit::CHOICES)),
            'texts'              => $pick(array_keys(FieldVisit::TEXTS)),
            'staff'              => array_replace(self::emptyStaff(), $pick(array_keys(FieldVisit::STAFF))),
            'daily_transactions' => $visit?->daily_transactions === null ? '' : (string) $visit->daily_transactions,
        ];
    }

    /** $prefix لحالةٍ داخل مصفوفة (فورم المقر: `visit.`) */
    public static function rules(string $prefix = ''): array
    {
        $rules = [$prefix.'daily_transactions' => ['required', 'integer', 'min:0', 'max:100000']];

        foreach (FieldVisit::CHOICES as $column => [, , $options]) {
            $rules[$prefix."choices.$column"] = ['required', Rule::in(array_keys($options))];
        }
        foreach (array_keys(FieldVisit::STAFF) as $column) {
            $rules[$prefix."staff.$column"] = ['required', 'integer', 'min:0', 'max:'.FieldVisit::MAX_STAFF];
        }
        foreach (array_keys(FieldVisit::TEXTS) as $column) {
            $rules[$prefix."texts.$column"] = ['nullable', 'string', 'max:3000'];
        }

        return $rules;
    }

    public static function attributes(string $prefix = ''): array
    {
        $attributes = [$prefix.'daily_transactions' => FieldVisit::DAILY_TRANSACTIONS[1]];

        foreach (FieldVisit::CHOICES as $column => [, $label]) {
            $attributes[$prefix."choices.$column"] = $label;
        }
        foreach (FieldVisit::STAFF as $column => $label) {
            $attributes[$prefix."staff.$column"] = $label;
        }
        foreach (FieldVisit::TEXTS as $column => $label) {
            $attributes[$prefix."texts.$column"] = $label;
        }

        return $attributes;
    }

    /** أعمدة البنود كما تُحفظ — بعد التحقق */
    public static function values(array $choices, string $daily, array $staff, array $texts): array
    {
        $columns = fn (array $map) => array_combine(array_keys($map), array_keys($map));

        return [
            ...array_map(fn ($c) => $choices[$c], $columns(FieldVisit::CHOICES)),
            'daily_transactions' => (int) $daily,
            ...array_map(fn ($c) => (int) $staff[$c], $columns(FieldVisit::STAFF)),
            ...array_map(fn ($c) => trim($texts[$c] ?? '') ?: null, $columns(FieldVisit::TEXTS)),
        ];
    }
}
