@php
    use App\Support\LocalTime;
    use App\Support\Surveys\QuestionTypes;
    $survey     = $this->survey;
    $questions  = $this->questions;
    $answerable = $questions->filter(fn ($q) => QuestionTypes::isAnswerable($q->type))->count();
    $asksOffice = $survey->asksOffice();
    $internal   = ! $survey->isPublic();
    // عمود «القائم بالزيارة»: الداخلي (المستخدم) أو من فُعِّل عليه سؤال الاسم (الرابط العام بلا حساب)
    $showWho    = $internal || $survey->asks_name;
    $cols       = 4 + ($asksOffice ? 1 : 0) + ($showWho ? 1 : 0);
    // نِسَب الأعمدة مجموعها ١٠٠٪ في كل تفريعة — فئاتٌ صريحة لا مركَّبة (Tailwind لا يرى المركَّبة)
    $w = match (true) {
        $asksOffice && $showWho => ['num' => 'w-[9%]', 'date' => 'sm:w-[20%]', 'office' => 'sm:w-[33%]', 'filler' => 'w-[20%]', 'ans' => 'w-[10%]', 'det' => 'sm:w-[8%]'],
        $asksOffice              => ['num' => 'w-[9%]', 'date' => 'sm:w-[25%]', 'office' => 'sm:w-[48%]', 'filler' => '', 'ans' => 'w-[10%]', 'det' => 'sm:w-[8%]'],
        $showWho                 => ['num' => 'w-[9%]', 'date' => 'sm:w-[40%]', 'office' => '', 'filler' => 'w-[33%]', 'ans' => 'w-[10%]', 'det' => 'sm:w-[8%]'],
        default                  => ['num' => 'w-[12%]', 'date' => 'sm:w-[62%]', 'office' => '', 'filler' => '', 'ans' => 'w-[14%]', 'det' => 'sm:w-[12%]'],
    };
@endphp

<div class="p-6 space-y-6">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4 min-w-0">
            <a href="{{ route('surveys.index') }}" wire:navigate
               class="w-8 h-8 shrink-0 rounded-lg border border-zinc-300 dark:border-zinc-600 flex items-center justify-center text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-100 transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100 truncate">{{ $survey->title }}</h1>
                <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-0.5">
                    {{ __('home.sv_responses_title') }} · {{ __('home.sv_status_'.$survey->status) }} · {{ __('home.sv_audience_'.$survey->audience) }}
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            @if($canManage)
                <a href="{{ route('surveys.edit', $survey) }}" wire:navigate
                   class="text-sm px-4 py-2 rounded-lg border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-50 dark:hover:bg-zinc-800 transition">{{ __('home.sv_open') }}</a>
            @endif
            <button type="button" wire:click="exportExcel" wire:loading.attr="disabled" wire:target="exportExcel"
                    class="text-sm px-4 py-2 rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 transition">Excel</button>
            <a href="{{ $pdfUrl }}" target="_blank"
               class="text-sm px-4 py-2 rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 transition">PDF</a>
        </div>
    </div>

    @if($asksOffice)
        @include('livewire.partials.no-governorates-notice')
    @endif

    {{-- ===== الفلاتر ===== --}}
    @php
        $lbl = 'block text-xs font-medium text-zinc-500 dark:text-zinc-400 mb-1';
        $inp = 'w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100';
    @endphp
    <x-filter-bar :active="$filtered" :per-page-options="$this->perPageOptions()" :columns="$asksOffice ? 5 : 3">
        <x-filter-input :label="__('home.search')" wire:model.live.debounce.300ms="search" :placeholder="__('home.sv_responses_search_ph')" />
        @if($asksOffice)
            @include('livewire.feedback-results.includes.search-select', [
                'label' => __('home.sv_governorate'), 'model' => 'governorate', 'search' => 'governorateSearch',
                'options' => $this->governorateOptions(), 'all' => __('home.all_governorates'),
                'placeholder' => __('home.fv_search_governorate'), 'lbl' => $lbl, 'inp' => $inp,
            ])
            @include('livewire.feedback-results.includes.search-select', [
                'label' => __('home.sv_office'), 'model' => 'office', 'search' => 'officeSearch',
                'options' => $this->officeOptions(), 'all' => __('home.fv_all_offices'),
                'disabled' => ! ctype_digit($governorate), 'disabledText' => __('home.fv_choose_governorate_first'),
                'placeholder' => __('home.fv_search_office'), 'lbl' => $lbl, 'inp' => $inp,
            ])
        @endif
        <x-filter-input :label="__('home.fv_from')" type="date" wire:model.live="from" />
        <x-filter-input :label="__('home.fv_to')" type="date" wire:model.live="to" />
    </x-filter-bar>

    <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('home.sv_responses_count', ['n' => $total]) }}</p>

    {{-- ===== الجدول ===== --}}
    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm overflow-hidden">
        <table class="w-full sm:table-fixed text-sm text-right max-sm:[&_td]:px-1.5 max-sm:[&_th]:px-1.5">
            <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs">
                <tr>
                    <th class="px-3 py-3 font-medium {{ $w['num'] }} max-sm:hidden">{{ __('home.sv_col_number') }}</th>
                    <th class="px-3 py-3 font-medium {{ $w['date'] }}">{{ $survey->asks_visit_date ? __('home.sv_col_visit_date') : __('home.sv_col_date') }}</th>
                    @if($asksOffice)
                        <th class="px-3 py-3 font-medium {{ $w['office'] }}">{{ __('home.sv_office') }}</th>
                    @endif
                    @if($showWho)
                        <th class="px-3 py-3 font-medium {{ $w['filler'] }} max-sm:hidden">{{ $survey->asks_name ? __('home.sv_col_visitor') : __('home.sv_col_filler') }}</th>
                    @endif
                    <th class="px-3 py-3 font-medium {{ $w['ans'] }} max-sm:hidden">{{ __('home.sv_col_answered') }}</th>
                    <th class="px-3 py-3 font-medium {{ $w['det'] }}">{{ __('home.fv_details') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse($responses as $response)
                    @php($open = $expanded === $response->id)
                    @php($answered = $response->answers->pluck('question_id')->unique()->count())
                    <tr wire:key="sr-{{ $response->id }}" class="align-top transition {{ $open ? 'bg-[#c9a847]/10 dark:bg-[#c9a847]/15' : 'hover:bg-zinc-50 dark:hover:bg-zinc-800/50' }}">
                        <td class="px-3 py-3 text-zinc-400 max-sm:hidden">{{ $response->id }}</td>
                        <td class="px-3 py-3 text-zinc-700 dark:text-zinc-200">
                            @if($survey->asks_visit_date)
                                <span dir="ltr" class="inline-block">{{ $response->visited_on?->format('Y-m-d') ?? '—' }}</span>
                                <p class="text-xs text-zinc-400">{{ __('home.sv_sent_at') }} <span dir="ltr" class="inline-block">{{ LocalTime::stamp($response->created_at) }}</span></p>
                            @else
                                <span dir="ltr" class="inline-block">{{ LocalTime::date($response->created_at) }}</span>
                                <span class="text-xs text-zinc-400">{{ LocalTime::time($response->created_at) }}</span>
                            @endif
                            @if($response->updated_at->gt($response->created_at->addMinute()))
                                <p class="text-xs text-zinc-400 mt-0.5">{{ __('home.sv_edited_on') }} <span dir="ltr" class="inline-block">{{ LocalTime::date($response->updated_at) }}</span></p>
                            @endif
                            {{-- على الموبايل: المستخدم وعدد الإجابات سطرٌ تحت التاريخ --}}
                            <p class="sm:hidden text-xs text-zinc-400 mt-0.5">
                                @if($showWho){{ $response->respondent_name ?: ($response->user?->name ?? '—') }} · @endif{{ __('home.sv_n_of', ['n' => $answered, 'max' => $answerable]) }}
                            </p>
                        </td>
                        @if($asksOffice)
                            <td class="px-3 py-3">
                                <p class="font-medium text-zinc-800 dark:text-zinc-100 sm:truncate" title="{{ $response->office?->name }}">{{ $response->office?->name ?? __('home.fv_office_deleted') }}</p>
                                <p class="text-xs text-zinc-400 sm:truncate">{{ $response->governorate?->name ?? '—' }}</p>
                            </td>
                        @endif
                        @if($showWho)
                            <td class="px-3 py-3 text-zinc-700 dark:text-zinc-200 truncate max-sm:hidden" title="{{ $response->respondent_name ?: $response->user?->name }}">{{ $response->respondent_name ?: ($response->user?->name ?? '—') }}</td>
                        @endif
                        <td class="px-3 py-3 text-zinc-600 dark:text-zinc-300 max-sm:hidden">{{ __('home.sv_n_of', ['n' => $answered, 'max' => $answerable]) }}</td>
                        <td class="px-3 py-3">
                            <button type="button" wire:click="toggle({{ $response->id }})" title="{{ __('home.fv_details') }}"
                                    class="inline-flex items-center justify-center w-7 h-7 rounded-md border transition
                                        {{ $open ? 'border-[#c9a847] bg-[#c9a847] text-white' : 'border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700' }}">
                                <svg class="w-4 h-4 transition-transform {{ $open ? 'rotate-180' : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>
                        </td>
                    </tr>

                    @if($open)
                        <tr wire:key="sr-details-{{ $response->id }}" class="bg-[#c9a847]/10 dark:bg-[#c9a847]/15">
                            <td colspan="{{ $cols }}" class="px-4 max-sm:px-2 pt-0 pb-5">
                                @include('livewire.surveys.response-details', ['response' => $response, 'questions' => $questions])
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="{{ $cols }}" class="px-3 py-10 text-center text-sm text-zinc-400">
                            @if($filtered)
                                {{ __('home.sv_responses_no_match') }}
                                <button type="button" wire:click="resetFilters" class="block mx-auto mt-3 text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800">{{ __('home.reset_filters') }}</button>
                            @else
                                {{ __('home.sv_responses_empty') }}
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $responses->links() }}
</div>
