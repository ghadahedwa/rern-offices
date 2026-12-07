<?php

namespace App\Exports;

use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Support\LocalTime;
use App\Support\Surveys\AnswerFormatter;
use App\Support\Surveys\QuestionTypes;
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
 * صفٌّ لكل رد وعمودٌ لكل سؤال (بلا عناوين الأقسام). الرقم والنجوم والمقياس أرقامٌ خالصة يجمعها Excel،
 * والمتعدد مجموعاً في خلية، وما لم يُجَب خليةٌ فارغة.
 */
class SurveyResponsesSheet implements FromQuery, ShouldAutoSize, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithTitle
{
    use FormatsFeedbackSheet;

    protected Collection $answerable;

    public function __construct(protected Builder $query, protected Survey $survey, Collection $questions)
    {
        $this->answerable = $questions->filter(fn ($q) => QuestionTypes::isAnswerable($q->type))->values();
    }

    public function title(): string
    {
        return __('home.sv_responses_title');
    }

    public function query()
    {
        return $this->query;
    }

    public function headings(): array
    {
        return array_merge(
            [__('home.sv_col_number'), __('home.sv_col_date')],
            $this->survey->asksOffice() ? [__('home.sv_governorate'), __('home.sv_office')] : [],
            $this->survey->asks_name ? [__('home.sv_col_visitor')] : [],
            $this->survey->asks_visit_date ? [__('home.sv_col_visit_date')] : [],
            $this->survey->isPublic() ? [] : [__('home.sv_col_filler')],
            $this->answerable->pluck('label')->all(),
        );
    }

    /** @param  SurveyResponse  $response */
    public function map($response): array
    {
        $answers = $this->answerable->map(function ($question) use ($response) {
            $rows = $response->answers->where('question_id', $question->id)->values();
            if ($rows->isEmpty()) {
                return null;
            }
            // الأرقام أرقام — «4 / 5» نصٌّ لا يُجمع
            return QuestionTypes::column($question->type) === 'value_number'
                ? (float) $rows->first()->value_number
                : AnswerFormatter::text($question, $rows);
        })->all();

        return array_merge(
            [$response->id, LocalTime::stamp($response->created_at)],
            $this->survey->asksOffice() ? [$response->governorate?->name, $response->office?->name ?? __('home.fv_office_deleted')] : [],
            $this->survey->asks_name ? [$response->respondent_name] : [],
            $this->survey->asks_visit_date ? [$response->visited_on?->format('Y-m-d')] : [],
            $this->survey->isPublic() ? [] : [$response->user?->name],
            $answers,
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
