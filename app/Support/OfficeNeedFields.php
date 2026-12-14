<?php

namespace App\Support;

use App\Models\OfficeNeed;

/**
 * بنود استبيان الاحتياجات في الفورم — يقرأ منها فورم الرابط (OfficeNeeds\Form) وخطوة «احتياجات المقر»
 * في فورم المقر (Offices\Concerns\EditsOfficeNeed)، فلا تختلف قواعد التحقق ولا ما يُحفظ بين البابين
 * (نمط FieldVisitFields). الحالة: construction [عمود => bool] · counts [عمود => نص] · notes نص.
 */
final class OfficeNeedFields
{
    /**
     * حالة الفورم من استبيان (أو فارغة بلا استبيان) — الأعداد بمفاتيحها كلها (`[]` لا يتابعه Alpine).
     * لا الاسم ولا التاريخ ولا العنوان.
     *
     * @return array{construction: array<string, bool>, counts: array<string, string>, notes: string}
     */
    public static function stateOf(?OfficeNeed $need): array
    {
        $construction = [];
        foreach (array_keys(OfficeNeed::CONSTRUCTION) as $column) {
            $construction[$column] = (bool) $need?->{$column};
        }
        $counts = [];
        foreach (OfficeNeed::countColumns() as $column) {
            $counts[$column] = $need?->{$column} !== null ? (string) $need->{$column} : '';
        }

        return ['construction' => $construction, 'counts' => $counts, 'notes' => (string) $need?->notes];
    }

    /** الأرقام العربية تُوحَّد قبل التحقق — oninput يحوّلها في المتصفح، والطلب قد يصل بغيره */
    public static function normalizeCounts(array $counts): array
    {
        return array_map(fn ($v) => trim(ArabicDigits::toLatin((string) $v)), $counts);
    }

    /** البنود وحدها (الاحتياجات · الأعداد · الملاحظات) — $prefix لحالةٍ داخل مصفوفة (فورم المقر: `need.`) */
    public static function rules(string $prefix = ''): array
    {
        $rules = [
            $prefix.'construction' => ['array'],
            $prefix.'notes'        => ['nullable', 'string', 'max:3000'],
        ];
        foreach (array_keys(OfficeNeed::CONSTRUCTION) as $column) {
            $rules[$prefix.'construction.'.$column] = ['boolean'];
        }
        foreach (OfficeNeed::countColumns() as $column) {
            $rules[$prefix.'counts.'.$column] = ['nullable', 'integer', 'min:0', 'max:'.OfficeNeed::MAX_COUNT];
        }

        return $rules;
    }

    public static function attributes(string $prefix = ''): array
    {
        $attributes = [$prefix.'notes' => __('home.nd_notes')];
        foreach (OfficeNeed::FURNITURE + OfficeNeed::DEVICES + OfficeNeed::SUPPLIES as $column => $label) {
            $attributes[$prefix.'counts.'.$column] = $label;
        }

        return $attributes;
    }

    /** أعمدة البنود كما تُحفظ — بعد التحقق. الفارغ «لم يُطلب» (null) */
    public static function values(array $construction, array $counts, string $notes): array
    {
        $values = [];
        foreach (array_keys(OfficeNeed::CONSTRUCTION) as $column) {
            $values[$column] = (bool) ($construction[$column] ?? false);
        }
        foreach (OfficeNeed::countColumns() as $column) {
            $value = $counts[$column] ?? '';
            $values[$column] = $value === '' ? null : (int) $value;
        }
        $values['notes'] = trim($notes) === '' ? null : trim($notes);

        return $values;
    }
}
