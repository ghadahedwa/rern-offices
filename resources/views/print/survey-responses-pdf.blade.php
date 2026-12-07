<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>{{ $survey->title }}</title>
<style>
    body { font-family: khalidart, dejavusans, sans-serif; direction: rtl; font-size: 11px; color: #1a1a1a; }
    .head { text-align: center; border-bottom: 3px solid #c9a847; padding-bottom: 8px; margin-bottom: 12px; }
    .head h1 { font-size: 17px; color: #1a1a1a; }
    .head p { font-size: 10px; color: #666; margin-top: 3px; }
    .warn { background-color: #fef3c7; color: #92400e; padding: 6px 10px; margin-bottom: 10px; font-size: 10px; }
    .resp { font-size: 11px; font-weight: bold; color: #444; border-right: 4px solid #c9a847; padding-right: 7px; margin: 14px 0 5px; }
    .resp span { font-weight: normal; color: #888; font-size: 10px; }
    table.t { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    table.t td { border: 1px solid #ddd; padding: 4px 6px; font-size: 10px; vertical-align: top; }
    table.t td.q { width: 42%; color: #555; background-color: #faf7ee; }
    table.t td.sec { background-color: #f1ead2; font-weight: bold; color: #444; }
    td.none { color: #aaa; }
    .foot { text-align: center; color: #aaa; font-size: 9px; margin-top: 10px; }
</style>
</head>
<body>
@php
    use App\Support\LocalTime;
    use App\Support\Surveys\AnswerFormatter;
    use App\Support\Surveys\QuestionTypes;
    $period = ($describe['from'] ?? null) || ($describe['to'] ?? null)
        ? ($describe['from'] ?? '…').' — '.($describe['to'] ?? '…') : __('home.fv_all_time');
@endphp

<div class="head">
    <h1>{{ $survey->title }}</h1>
    <p>
        @isset($describe['governorate']){{ $describe['governorate'] }} · @endisset
        @isset($describe['office']){{ $describe['office'] }} · @endisset
        {{ __('home.fv_period') }}: {{ $period }} · {{ __('home.sv_responses_count', ['n' => $total]) }}
    </p>
</div>

@if($truncated)
    <div class="warn">{{ __('home.sv_pdf_truncated', ['max' => \App\Http\Controllers\SurveyResponsesPdfController::MAX_ROWS, 'total' => $total]) }}</div>
@endif

@if($total === 0)
    <p style="text-align:center;color:#888;margin-top:30px">{{ __('home.sv_responses_empty') }}</p>
@endif

@foreach($responses as $response)
    <div class="resp">
        {{ __('home.sv_col_number') }} {{ $response->id }}
        <span>
            · {{ LocalTime::stamp($response->created_at) }}
            @if($survey->asks_name) · {{ $response->respondent_name ?: '—' }}@endif
            @if($survey->asks_visit_date) · {{ __('home.sv_visit_date_question') }} {{ $response->visited_on?->format('Y-m-d') ?? '—' }}@endif
            @if($survey->asksOffice()) · {{ $response->office?->name ?? __('home.fv_office_deleted') }} ({{ $response->governorate?->name ?? '—' }})@endif
            @if(! $survey->isPublic() && $response->user) · {{ $response->user->name }}@endif
        </span>
    </div>
    <table class="t">
        @php($number = 0)
        @foreach($questions as $question)
            @if($question->type === QuestionTypes::SECTION)
                <tr><td class="sec" colspan="2">{{ $question->label }}</td></tr>
                @continue
            @endif
            @php($number++)
            @php($answer = AnswerFormatter::text($question, $response->answers->where('question_id', $question->id)->values()))
            <tr>
                <td class="q">{{ $number }}. {{ $question->label }}</td>
                <td class="{{ $answer === null ? 'none' : '' }}">{!! nl2br(e($answer ?? '—')) !!}</td>
            </tr>
        @endforeach
    </table>
@endforeach

<div class="foot">{{ LocalTime::stamp(now()) }}</div>
</body>
</html>
