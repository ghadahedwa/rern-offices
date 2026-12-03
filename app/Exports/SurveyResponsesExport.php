<?php

namespace App\Exports;

use App\Models\User;
use App\Support\Surveys\SurveyResponsesQuery;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * ردود استبيان بورقتين: صفٌّ لكل رد بعمودٍ لكل سؤال · والبيانات طويلةً (رد × سؤال × إجابة) للجدول المحوري.
 * الاستعلام والفلاتر والنطاق من SurveyResponsesQuery — ما تعرضه الشاشة نفسه.
 */
class SurveyResponsesExport implements WithMultipleSheets
{
    public function __construct(
        protected SurveyResponsesQuery $filters,
        protected ?User $user,
    ) {}

    public function sheets(): array
    {
        $questions = $this->filters->survey->questions()->get();

        return [
            new SurveyResponsesSheet($this->filters->ordered($this->user), $this->filters->survey, $questions),
            new SurveyAnswersSheet($this->filters->query($this->user)->select('survey_responses.id'), $this->filters->survey, $questions),
        ];
    }
}
