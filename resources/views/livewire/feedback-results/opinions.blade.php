<div class="p-6 space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.fr_opinions') }}</h1>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('home.fr_opinions_hint') }}</p>
        </div>
        <span class="text-sm text-zinc-500 dark:text-zinc-400">{{ $rows->total() }}</span>
    </div>

    {{-- التابات: لكل مصدر نصٍّ حر تاب (ما يفتحه المستخدم منها فقط) --}}
    <div class="flex flex-wrap gap-1.5" role="tablist">
        @foreach($tabs as $tab)
            <button type="button" role="tab" wire:key="op-tab-{{ $tab }}" wire:click="$set('type', '{{ $tab }}')"
                    class="px-3.5 py-2 rounded-lg border text-sm font-medium transition {{ $active === $tab
                        ? 'border-[#c9a847] bg-[#c9a847] text-white'
                        : 'border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700' }}">
                {{ \App\Support\FeedbackResults\OpinionsQuery::tabLabel($tab) }}
                @if($n = ($newCounts[$tab] ?? 0))
                    <span title="{{ __('home.fr_new_count_title') }}" class="ms-1 inline-flex items-center justify-center min-w-5 px-1.5 rounded-full text-xs font-semibold bg-amber-500 text-white">{{ $n }}</span>
                @endif
            </button>
        @endforeach
    </div>

    @include('livewire.feedback-results.includes.filters')


    {{-- البحث + التصدير --}}
    <div class="flex flex-wrap items-center gap-3">
        <div class="max-w-sm flex-1 min-w-50">
            <input wire:model.live.debounce.300ms="search" type="text"
                   placeholder="{{ __('home.fr_search_placeholder') }}"
                   class="w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]" />
        </div>
        {{-- فلتر الحالة على الموبايل: قائمة منسدلة — سبعة أزرار أعرض من الشاشة فيختفي آخرها (قياس 2026-12-13) --}}
        <select wire:model.live="status" aria-label="{{ __('home.fr_action_status') }}"
                class="sm:hidden w-full border rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]
                    {{ $status !== '' ? 'border-[#c9a847]' : 'border-zinc-300 dark:border-zinc-600' }}">
            @foreach(['' => __('home.fr_action_status').': '.__('home.fr_identity_all')] + collect(\App\Support\FeedbackResults\OpinionsQuery::STATUS_FILTERS)->mapWithKeys(fn ($key) => [$key => __('home.fr_status_'.$key)])->all() as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </select>
        {{-- فلتر الحالة: سبعة خيارات ظاهرة (قطعة ٤ في دليل التصميم) — من الشاشة الصغيرة فما فوق --}}
        <div class="max-sm:hidden flex max-w-full overflow-x-auto rounded-lg border border-zinc-300 dark:border-zinc-600 text-sm" role="group" aria-label="{{ __('home.fr_action_status') }}">
            @foreach(['' => __('home.fr_identity_all')] + collect(\App\Support\FeedbackResults\OpinionsQuery::STATUS_FILTERS)->mapWithKeys(fn ($key) => [$key => __('home.fr_status_'.$key)])->all() as $key => $label)
                <button type="button" wire:click="$set('status', '{{ $key }}')"
                        class="px-3 py-2 font-medium whitespace-nowrap shrink-0 transition {{ $loop->first ? '' : 'border-r border-zinc-300 dark:border-zinc-600' }}
                            {{ $status === $key ? 'bg-[#c9a847] text-white' : 'bg-white dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
        {{-- رابط صفحة التقرير: بجوار فلتر الحالة (مكان من يبحث عن الإجراءات) وبسهمٍ يدلّ أنه يفتح صفحة أخرى --}}
        <a href="{{ route('feedback-results.opinions.actions') }}" wire:navigate
           class="inline-flex items-center gap-1.5 text-sm px-3 py-2 rounded-lg border border-[#c9a847] text-[#c9a847] font-medium hover:bg-[#c9a847]/10 transition whitespace-nowrap">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            {{ __('home.fr_ar_link') }}
            <svg class="w-3.5 h-3.5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </a>
        @include('livewire.feedback-results.includes.export-bar', ['neutral' => true])
    </div>
    @if($this->canExport())
        <p class="-mt-3 text-xs text-zinc-500 dark:text-zinc-400 flex items-start gap-1.5">
            <svg class="w-4 h-4 mt-px shrink-0 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            {{ __('home.fr_ar_files_hint') }}
        </p>
    @endif

    {{-- Table: نِسَب مئوية مجموعها ١٠٠٪ من الشاشة الصغيرة فما فوق، وعلى الموبايل التاريخ والمواطن تحت المقر --}}
    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm">
        <table class="w-full sm:min-w-140 sm:table-fixed text-sm text-right max-sm:[&_th]:px-1.5 max-sm:[&_td]:px-1.5">
            <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs uppercase">
                <tr>
                    <th class="px-3 py-3 font-medium w-[10%] max-sm:hidden">
                        <button type="button" wire:click="toggleSort" class="inline-flex items-center gap-1 hover:text-[#c9a847] transition">
                            {{ __('home.fr_date') }}
                            <svg class="w-3 h-3 {{ $sortDir === 'asc' ? 'rotate-180' : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </button>
                    </th>
                    <th class="px-3 py-3 font-medium w-[8%]">{{ __('home.fr_type') }}</th>
                    <th class="px-3 py-3 font-medium sm:w-[20%]">{{ __('home.fr_office') }}</th>
                    <th class="px-3 py-3 font-medium w-[16%] max-sm:hidden">{{ __('home.fr_citizen') }}</th>
                    <th class="px-3 py-3 font-medium w-[34%] max-sm:hidden">{{ __('home.fr_opinion_text') }}</th>
                    <th class="px-3 py-3 font-medium w-[12%] max-sm:hidden">{{ __('home.fr_action_status') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                @forelse($rows as $row)
                    @php
                        $anonymous = \App\Support\FeedbackResults\OpinionsQuery::isAnonymous($row);
                        $rowTopics = $row->kind === 'suggestion' ? ($topics[$row->id] ?? '') : '';
                    @endphp
                    <tr wire:key="op-{{ $row->kind }}-{{ $row->id }}" class="align-top hover:bg-zinc-50 dark:hover:bg-zinc-800 transition">
                        <td class="px-3 py-3 text-zinc-600 dark:text-zinc-300 whitespace-nowrap max-sm:hidden">
                            {{ \App\Support\LocalTime::date($row->created_at) }}
                            <span class="block text-xs text-zinc-400">{{ \App\Support\LocalTime::time($row->created_at) }}</span>
                        </td>
                        <td class="px-3 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium whitespace-nowrap
                                {{ $row->kind === 'rating' ? 'bg-[#c9a847]/15 text-[#b8962e] dark:text-[#c9a847]' : 'bg-sky-100 dark:bg-sky-900/40 text-sky-700 dark:text-sky-300' }}">
                                {{ \App\Support\FeedbackResults\OpinionsQuery::kindLabel($row->kind) }}
                            </span>
                            @if($row->overall_rating !== null)
                                <span class="block mt-1 text-xs text-zinc-500 dark:text-zinc-400 whitespace-nowrap">★ {{ (int) $row->overall_rating }}/5</span>
                            @endif
                        </td>
                        <td class="px-3 py-3">
                            <span class="block font-medium text-zinc-800 dark:text-zinc-100 sm:truncate" title="{{ $row->office_name }}">
                                @if(\App\Support\FeedbackResults\OpinionsQuery::officeState($row) === 'none'){{ __('home.fr_no_office_chosen') }}@elseif($row->office_name === null)<span class="inline-block px-1.5 py-0.5 rounded text-[11px] font-medium bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">{{ __('home.fr_deleted_office_archived') }}</span>@else{{ $row->office_name }}@if($row->office_deleted_at)<span class="inline-block align-middle ms-1 px-1.5 py-0.5 rounded text-[11px] font-medium bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400">{{ __('home.fr_deleted_office') }}</span> @endif @endif
                            </span>
                            <span class="block text-xs text-zinc-400 sm:truncate">{{ $row->governorate_name ?? '—' }}</span>
                            <div class="sm:hidden mt-1 text-xs text-zinc-500 dark:text-zinc-400"><span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($row->created_at) }}</span> {{ \App\Support\LocalTime::time($row->created_at) }}</div>
                            <div class="sm:hidden mt-1">@include('livewire.feedback-results.includes.opinion-citizen')</div>
                            <div class="sm:hidden mt-2">@include('livewire.feedback-results.includes.opinion-text')</div>
                            <div class="sm:hidden mt-2">@include('livewire.feedback-results.includes.opinion-status-badge')</div>
                        </td>
                        <td class="px-3 py-3 max-sm:hidden">
                            @include('livewire.feedback-results.includes.opinion-citizen')
                        </td>
                        <td class="px-3 py-3 max-sm:hidden">
                            @include('livewire.feedback-results.includes.opinion-text')
                        </td>
                        <td class="px-3 py-3 max-sm:hidden">
                            @include('livewire.feedback-results.includes.opinion-status-badge')
                        </td>
                    </tr>
                    @if($openKey === $row->kind.':'.$row->id)
                        <tr wire:key="op-d-{{ $row->kind }}-{{ $row->id }}" class="bg-[#fdf9ec] dark:bg-zinc-800/60">
                            <td colspan="6" class="px-3 py-4">
                                @include('livewire.feedback-results.includes.opinion-actions-panel')
                            </td>
                        </tr>
                    @endif
                @empty
                    @include('livewire.feedback-results.includes.empty-row', ['colspan' => 6, 'empty' => __('home.fr_no_opinions')])
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $rows->links() }}</div>

</div>
