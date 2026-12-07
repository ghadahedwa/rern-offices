{{-- صفّ تفاصيل الرد تحت سطره: كل سؤال بإجابته، والمتروك «—»، وعناوين الأقسام فواصل. --}}
@php
    use App\Support\Surveys\AnswerFormatter;
    use App\Support\Surveys\QuestionTypes;
    $number = 0;
@endphp

<div class="rounded-lg border border-[#c9a847]/30 bg-white dark:bg-zinc-900 p-5 max-sm:p-3 shadow-sm">
    @if($survey->asks_name || $survey->asks_visit_date)
        <div class="flex flex-wrap items-center gap-x-6 gap-y-1 rounded-md bg-zinc-50 dark:bg-zinc-800/60 px-3 py-2 text-sm mb-4">
            @if($survey->asks_name)<span><span class="text-zinc-400">{{ __('home.sv_name_question') }}:</span> <b class="text-zinc-800 dark:text-zinc-100">{{ $response->respondent_name ?: '—' }}</b></span>@endif
            @if($survey->asks_visit_date)<span><span class="text-zinc-400">{{ __('home.sv_visit_date_question') }}:</span> <b class="text-zinc-800 dark:text-zinc-100" dir="ltr">{{ $response->visited_on?->format('Y-m-d') ?? '—' }}</b></span>@endif
        </div>
    @endif
    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4">
        @foreach($questions as $question)
            @if($question->type === QuestionTypes::SECTION)
                <div class="md:col-span-2 flex items-center gap-2 pt-2" wire:key="rd-{{ $response->id }}-{{ $question->id }}">
                    <div class="w-1 h-4 bg-[#c9a847] rounded-full"></div>
                    <span class="text-sm font-semibold text-zinc-600 dark:text-zinc-300">{{ $question->label }}</span>
                </div>
                @continue
            @endif
            @php($number++)
            @php($answer = AnswerFormatter::text($question, $response->answers->where('question_id', $question->id)->values()))
            <div class="{{ $question->type === QuestionTypes::TEXTAREA ? 'md:col-span-2' : '' }}" wire:key="rd-{{ $response->id }}-{{ $question->id }}">
                <p class="text-xs text-zinc-400 dark:text-zinc-500 mb-0.5">{{ $number }}. {{ $question->label }}</p>
                <p class="text-sm whitespace-pre-line {{ $answer === null ? 'text-zinc-400' : 'text-zinc-800 dark:text-zinc-100' }}">{{ $answer ?? '—' }}</p>
            </div>
        @endforeach
    </div>
</div>
