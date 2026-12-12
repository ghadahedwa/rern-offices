<?php

namespace App\Exports;

use App\Models\Survey;
use App\Models\SurveyAnswer;
use App\Support\LocalTime;
use App\Support\Surveys\AnswerFormatter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * البيانات طويلةً: صفٌّ لكل (رد × سؤال × إجابة) — والاختيار المتعدد صفٌّ لكل خيار. الشكل الصالح لجدول محوري.
 * ⚠️ الردود من استعلام الشاشة نفسه (subquery بمعرّفاتها) — فلا تخرج إجابة ردٍّ خارج الفلتر أو النطاق.
 */
class SurveyAnswersSheet implements FromQuery, ShouldAutoSize, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithTitle
{
    use FormatsFeedbackSheet;

    protected Collection $questionsById;

    public function __construct(protected Builder $responseIds, protected Survey $survey, Collection $questions)
    {
        $this->questionsById = $questions->keyBy('id');
    }

    public function title(): string
    {
        return __('home.sv_data_sheet');
    }

    public function query()
    {
        // ترتيبٌ ثابت — FromQuery يقطّع بـskip/take، وبلا ترتيب يتكرّر صفٌّ ويسقط آخر
        return SurveyAnswer::query()
            ->whereIn('response_id', $this->responseIds)
            ->with('response.office:id,name,deleted_at', 'response.governorate:id,name')
            ->orderBy('response_id')->orderBy('id');
    }

    public function headings(): array
    {
        return array_merge(
            [__('home.sv_col_number'), __('home.sv_col_date')],
            $this->survey->asksOffice() ? [__('home.sv_governorate'), __('home.sv_office')] : [],
            $this->survey->asks_name ? [__('home.sv_col_visitor')] : [],
            $this->survey->asks_visit_date ? [__('home.sv_col_visit_date')] : [],
            [__('home.sv_col_question'), __('home.sv_col_answer')],
        );
    }

    /** @param  SurveyAnswer  $answer */
    public function map($answer): array
    {
        $question = $this->questionsById->get($answer->question_id);
        $response = $answer->response;

        return array_merge(
            [$response->id, LocalTime::stamp($response->created_at)],
            $this->survey->asksOffice() ? [$response->governorate?->name, $response->office?->name ?? __('home.fv_office_deleted')] : [],
            $this->survey->asks_name ? [$response->respondent_name] : [],
            $this->survey->asks_visit_date ? [$response->visited_on?->format('Y-m-d')] : [],
            [$question?->label, $question ? AnswerFormatter::single($question, $answer) : null],
        );
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $this->styleSheet($event->sheet->getDelegate(), Coordinate::stringFromColumnIndex(count($this->headings())));
            },
        ];
    }
}
