<div class="p-6 space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.fr_rejected') }}</h1>
        <span class="text-xs text-zinc-400">{{ __('home.fr_rejected_retention_note', ['days' => $retentionDays]) }}</span>
    </div>

    {{-- ملخص الأسباب --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach(\App\Livewire\FeedbackResults\RejectedAttempts::REASONS as $reasonKey)
            <button type="button" wire:click="$set('reason', '{{ $reason === $reasonKey ? '' : $reasonKey }}')"
                    class="text-right rounded-xl border bg-white dark:bg-zinc-900 shadow-sm p-5 transition
                        {{ $reason === $reasonKey ? 'border-[#c9a847] ring-1 ring-[#c9a847]/40' : 'border-zinc-200 dark:border-zinc-700 hover:border-zinc-300 dark:hover:border-zinc-600' }}">
                <p class="text-xs text-zinc-400 dark:text-zinc-500 mb-1">{{ __('home.fr_reason_'.$reasonKey) }}</p>
                <p class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ $reasonCounts[$reasonKey] ?? 0 }}</p>
            </button>
        @endforeach
    </div>

    @include('livewire.feedback-results.includes.filters')

    {{-- Search + type filter --}}
    <div class="flex flex-wrap items-end gap-4">
        <div class="max-w-sm flex-1 min-w-50">
            <input wire:model.live.debounce.300ms="search" type="text"
                   placeholder="{{ __('home.fr_search_placeholder_plain') }}"
                   class="w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]" />
        </div>
        {{-- التسمية فوق القائمة (دليل التصميم)، والمختار ذهبي كمنسدلتي المحافظة والمقر --}}
        <div class="w-48">
            <label class="block text-xs font-medium text-zinc-500 dark:text-zinc-400 mb-1">{{ __('home.fr_type') }}</label>
            <select wire:model.live="type"
                    @class([
                        'w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#c9a847]',
                        'border-[#c9a847] bg-[#c9a847]/5 text-[#b8962e] font-semibold' => $type !== '',
                        'border-zinc-300 dark:border-zinc-600 bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100' => $type === '',
                    ])>
                <option value="">{{ __('home.fr_all_types_any') }}</option>
                @foreach($types as $t)
                    <option value="{{ $t }}">{{ __('home.fr_type_'.$t) }}</option>
                @endforeach
            </select>
        </div>
        @include('livewire.feedback-results.includes.export-bar')
    </div>

    @php $pageIds = $attempts->pluck('id')->all(); @endphp
    @include('livewire.feedback-results.includes.bulk-bar', ['pageIds' => $pageIds, 'total' => $attempts->total()])

    {{-- Table --}}
    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm">
        {{-- نفس مبدأ باقي شاشات الموديول: نِسَب مئوية مجموعها ١٠٠٪ + min-w --}}
        {{-- على الموبايل: بلا min-w-140 ولا أعمدة ثابتة — التاريخ والمواطن سطران تحت المقر بدل عموديهما --}}
        <table class="w-full sm:min-w-140 sm:table-fixed text-sm text-right max-sm:[&_th]:px-1.5 max-sm:[&_td]:px-1.5">
            <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs uppercase">
                <tr>
                    @include('livewire.feedback-results.includes.bulk-th', ['pageIds' => $pageIds])
                    <th class="px-3 py-3 font-medium w-[4%] hidden 2xl:table-cell">#</th>
                    {{-- على الموبايل: السبب (والنوع والتاريخ تحته) والمقر (والرقم والهاتف تحته) --}}
                    <th class="px-3 py-3 font-medium w-[11%] max-sm:hidden">{{ __('home.fr_date') }}</th>
                    <th class="px-3 py-3 font-medium w-[9%] max-sm:hidden">{{ __('home.fr_type') }}</th>
                    <th class="px-3 py-3 font-medium sm:w-[20%]">{{ __('home.fr_reason') }}</th>
                    <th class="px-3 py-3 font-medium sm:w-[24%]">{{ __('home.fr_office') }}</th>
                    <th class="px-3 py-3 font-medium w-[14%] max-sm:hidden">{{ __('home.fr_citizen') }}</th>
                    <th class="px-3 py-3 font-medium w-[14%] hidden xl:table-cell">{{ __('home.fr_ip') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                @forelse($attempts as $attempt)
                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800 transition">
                        @include('livewire.feedback-results.includes.bulk-td', ['rowId' => $attempt->id])
                        <td class="px-3 py-3 text-zinc-500 hidden 2xl:table-cell">{{ $attempts->firstItem() + $loop->index }}</td>
                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300 whitespace-nowrap max-sm:hidden">
                            {{ \App\Support\LocalTime::date($attempt->created_at) }}
                            <span class="block text-xs text-zinc-400">{{ \App\Support\LocalTime::time($attempt->created_at) }}</span>
                        </td>
                        <td class="px-3 py-3 text-zinc-600 dark:text-zinc-300 max-sm:hidden">{{ __('home.fr_type_'.$attempt->type) }}</td>
                        <td class="px-3 py-3">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-50 text-red-600 dark:bg-red-900/20 dark:text-red-400">
                                {{ __('home.fr_reason_'.$attempt->reason) }}
                            </span>
                            <div class="sm:hidden mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.fr_type_'.$attempt->type) }} · <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($attempt->created_at) }}</span> {{ \App\Support\LocalTime::time($attempt->created_at) }}</div>
                            {{-- سبب المطابقة: الهوية المعروضة هي المكتوبة في المحاولة، وقد يكون الحجب بمفتاح آخر (البصمة) --}}
                            @if($attempt->matchedKeys())
                                <span class="block mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ __('home.fr_match_by') }}
                                    {{ collect($attempt->matchedKeys())->map(fn ($key) => __('home.fr_match_'.$key))->join(' · ') }}
                                </span>
                                @if($attempt->matched_at)
                                    @php
                                        $matchLabel = __('home.fr_match_with', [
                                            'type' => __('home.fr_type_'.$attempt->type),
                                            'at'   => \App\Support\LocalTime::stamp($attempt->matched_at),
                                        ]);
                                        $matchRoute = ['rating' => 'feedback-results.ratings', 'suggestion' => 'feedback-results.suggestions', 'digital' => 'feedback-results.digital'][$attempt->type] ?? null;
                                        $matchParams = [];
                                        if (! $matchRoute && \App\Models\FeedbackMessage::isType($attempt->type)) {
                                            $matchRoute = 'feedback-results.messages';
                                            $matchParams = ['messageType' => $attempt->type];
                                        }
                                    @endphp
                                    @if($matchRoute && $attempt->office)
                                        <a href="{{ route($matchRoute, $matchParams + ['gov' => $attempt->office->governorate_id, 'office' => $attempt->office_id]) }}" wire:navigate
                                           class="block text-xs text-[#c9a847] hover:underline">{{ $matchLabel }}</a>
                                    @else
                                        <span class="block text-xs text-zinc-400">{{ $matchLabel }}</span>
                                    @endif
                                @endif
                            @endif
                        </td>
                        <td class="px-3 py-3 text-zinc-800 dark:text-zinc-100">
                            @if($attempt->office)
                                {{-- المحافظة بجانب المقر في العمود نفسه — لا تُقصّ مع اسم المقر الطويل --}}
                                <span class="flex max-sm:flex-wrap items-center gap-1.5 min-w-0" title="{{ $attempt->office->name }} — {{ $attempt->office->governorate?->name }}">
                                    <span class="sm:truncate">{{ $attempt->office->name }}</span>
                                    @if($attempt->office->trashed())<span class="inline-block align-middle ms-1 px-1.5 py-0.5 rounded text-[11px] font-medium bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400">{{ __('home.fr_deleted_office') }}</span> @endif
                                    @if($attempt->office->governorate)
                                        <span class="shrink-0 text-xs text-zinc-400">· {{ $attempt->office->governorate->name }}</span>
                                    @endif
                                </span>
                            @else
                                <span class="block truncate">{{ __('home.fr_deleted_office') }}</span>
                            @endif
                            <div class="sm:hidden mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $attempt->national_id ?? '—' }} · {{ $attempt->phone ?? '—' }}</div>
                        </td>
                        <td class="px-3 py-3 text-zinc-600 dark:text-zinc-300 text-xs max-sm:hidden">
                            <span class="block">{{ $attempt->national_id ?? '—' }}</span>
                            <span class="block text-zinc-400">{{ $attempt->phone ?? '—' }}</span>
                        </td>
                        <td class="px-3 py-3 text-zinc-500 text-xs hidden xl:table-cell" title="{{ $attempt->user_agent }}">
                            <span class="block truncate">{{ $attempt->ip_address ?? '—' }}</span>
                        </td>
                    </tr>
                @empty
                    @include('livewire.feedback-results.includes.empty-row', ['colspan' => $this->canDelete() ? 8 : 7, 'empty' => __('home.fr_no_rejected')])
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $attempts->links() }}</div>

    @include('livewire.partials.delete-modal')

</div>
