<?php

namespace App\Support\Surveys;

use App\Models\SurveyAnswer;
use App\Models\SurveyQuestion;
use Illuminate\Support\Collection;

/**
 * إجابة سؤالٍ كما تُقرأ — **المصدر الواحد** لصفّ التفاصيل والـExcel والـPDF، فلا تُكتب الإجابة بثلاث صيغ.
 * الخيار باسمه (لا مفتاحه) · المتعدد مجموعاً بـ«، » · النجوم «4 من 5» · الرقم بلا «.00» · التاريخ Y-m-d.
 */
class AnswerFormatter
{
    /**
     * صفوف إجابة سؤالٍ واحد في رد → نصٌّ للعرض، أو null إن لم يُجَب.
     *
     * @param  Collection<int, SurveyAnswer>  $rows
     */
    public static function text(SurveyQuestion $question, Collection $rows): ?string
    {
        if ($rows->isEmpty()) {
            return null;
        }

        return match ($question->type) {
            QuestionTypes::SINGLE, QuestionTypes::DROPDOWN, QuestionTypes::MULTI => $rows
                ->map(fn ($row) => $question->optionLabel($row->value_text))->implode('، '),
            // «4 من 5» لا «4 / 5»: الشرطة المائلة بين رقمين داخل سطرٍ عربي تنقلب «5 / 4» (في الشاشة والـPDF)
            QuestionTypes::STARS  => __('home.sv_n_of', ['n' => self::number($rows->first()->value_number), 'max' => QuestionTypes::STARS_MAX]),
            QuestionTypes::SCALE  => __('home.sv_n_of', ['n' => self::number($rows->first()->value_number), 'max' => QuestionTypes::SCALE_MAX]),
            default               => self::single($question, $rows->first()),
        };
    }

    /** قيمة صفٍّ واحد (لورقة البيانات الطويلة) — الأرقام أرقامٌ خالصة ليجمعها Excel */
    public static function single(SurveyQuestion $question, SurveyAnswer $row): string|float|null
    {
        return match (QuestionTypes::column($question->type)) {
            'value_number' => $row->value_number === null ? null : (float) $row->value_number,
            'value_date'   => $row->value_date?->format('Y-m-d'),
            default        => QuestionTypes::hasOptions($question->type) ? $question->optionLabel($row->value_text) : $row->value_text,
        };
    }

    /** 12.00 → 12 · 12.50 → 12.5 */
    public static function number(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $formatted = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }
}
