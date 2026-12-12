<div class="p-6 space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <a href="{{ route('feedback-results.opinions') }}" wire:navigate
               class="w-8 h-8 rounded-lg border border-zinc-300 dark:border-zinc-600 flex items-center justify-center text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-700 transition">
                <svg class="w-4 h-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.fr_ar_title') }}</h1>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('home.fr_ar_hint') }}</p>
            </div>
        </div>
    </div>

    @include('livewire.feedback-results.includes.filters')

    <div class="flex flex-wrap items-center gap-3">
        @include('livewire.feedback-results.includes.export-bar')
    </div>

    {{-- الملخص: لكل تاب آراؤه بحالتها ونسبة المنتهي (الجديد كهرماني · قيد الإجراء أزرق · المنتهي أخضر) --}}
    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm">
        <table class="w-full text-sm text-right">
            <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs">
                <tr>
                    <th class="px-3 py-3 font-medium">{{ __('home.fr_type') }}</th>
                    <th class="px-3 py-3 font-medium text-center">{{ __('home.fr_status_new') }}</th>
                    <th class="px-3 py-3 font-medium text-center">{{ __('home.fr_status_in_progress') }}</th>
                    <th class="px-3 py-3 font-medium text-center">{{ __('home.fr_status_done') }}</th>
                    <th class="px-3 py-3 font-medium text-center">{{ __('home.fr_ar_total') }}</th>
                    <th class="px-3 py-3 font-medium text-center">{{ __('home.fr_ar_done_rate') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach($summary as $tab => $r)
                    <tr wire:key="ar-sum-{{ $tab }}" class="{{ $active === $tab ? 'bg-[#c9a847]/5' : '' }}">
                        <td class="px-3 py-2.5">
                            <button type="button" wire:click="$set('type', '{{ $tab }}')" class="font-medium text-zinc-700 dark:text-zinc-200 hover:text-[#c9a847] transition">
                                {{ \App\Support\FeedbackResults\OpinionsQuery::tabLabel($tab) }}
                            </button>
                        </td>
                        <td class="px-3 py-2.5 text-center {{ $r['new'] ? 'text-amber-600 font-semibold' : 'text-zinc-300 dark:text-zinc-600' }}">{{ $r['new'] }}</td>
                        <td class="px-3 py-2.5 text-center {{ $r['in_progress'] ? 'text-blue-600 font-semibold' : 'text-zinc-300 dark:text-zinc-600' }}">{{ $r['in_progress'] }}</td>
                        <td class="px-3 py-2.5 text-center {{ $r['done'] ? 'text-green-600 font-semibold' : 'text-zinc-300 dark:text-zinc-600' }}">{{ $r['done'] }}</td>
                        <td class="px-3 py-2.5 text-center text-zinc-700 dark:text-zinc-200">{{ $r['total'] }}</td>
                        <td class="px-3 py-2.5 text-center text-zinc-700 dark:text-zinc-200">{{ $r['rate'] !== null ? $r['rate'].'%' : '—' }}</td>
                    </tr>
                @endforeach
                <tr class="bg-zinc-50 dark:bg-zinc-800 font-semibold">
                    <td class="px-3 py-2.5">{{ __('home.fr_ar_total') }}</td>
                    <td class="px-3 py-2.5 text-center">{{ $totals['new'] }}</td>
                    <td class="px-3 py-2.5 text-center">{{ $totals['in_progress'] }}</td>
                    <td class="px-3 py-2.5 text-center">{{ $totals['done'] }}</td>
                    <td class="px-3 py-2.5 text-center">{{ $totals['total'] }}</td>
                    <td class="px-3 py-2.5 text-center">{{ $totals['rate'] !== null ? $totals['rate'].'%' : '—' }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    {{-- نصوص الإجراءات لتابٍ واحد --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400">
            {{ __('home.fr_actions_log') }} — {{ \App\Support\FeedbackResults\OpinionsQuery::tabLabel($active) }}
        </h2>
        <div class="flex rounded-lg border border-zinc-300 dark:border-zinc-600 overflow-hidden text-sm" role="group">
            @foreach(['' => __('home.fr_identity_all'), 'in_progress' => __('home.fr_status_in_progress'), 'done' => __('home.fr_status_done')] as $key => $label)
                <button type="button" wire:click="$set('status', '{{ $key }}')"
                        class="px-3 py-2 font-medium transition {{ $loop->first ? '' : 'border-r border-zinc-300 dark:border-zinc-600' }}
                            {{ $status === $key ? 'bg-[#c9a847] text-white' : 'bg-white dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    <div class="space-y-3">
        @forelse($rows as $row)
            <div wire:key="ar-row-{{ $row->kind }}-{{ $row->id }}" class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-4 space-y-3">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                    <span class="px-2 py-0.5 rounded-full font-semibold {{ $row->action_status === 'done' ? 'bg-green-100 text-green-700' : 'bg-blue-100 text-blue-700' }}">{{ __('home.fr_status_'.$row->action_status) }}</span>
                    <span>{{ \App\Support\FeedbackResults\OpinionsQuery::officeLabel($row) }}</span>
                    @if($row->governorate_name)<span>· {{ $row->governorate_name }}</span>@endif
                    <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($row->created_at) }}</span>
                </div>
                <p class="text-sm text-zinc-800 dark:text-zinc-100 whitespace-pre-line">{{ \App\Support\FeedbackResults\OpinionsQuery::opinionWithEmployee($row) ?? '—' }}</p>
                <div class="border-t border-zinc-100 dark:border-zinc-800 pt-3 space-y-2">
                    @foreach($row->actions as $action)
                        <div wire:key="ar-act-{{ $action->id }}" class="text-sm text-zinc-600 dark:text-zinc-300">
                            <span class="whitespace-pre-line">{{ $action->body }}</span>
                            <span class="block text-xs text-zinc-400">{{ $action->user?->name ?? '—' }} · <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($action->created_at) }}</span> {{ \App\Support\LocalTime::time($action->created_at) }} · {{ __('home.fr_status_'.$action->status_after) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 p-8 text-center text-sm text-zinc-500">{{ __('home.fr_ar_none') }}</div>
        @endforelse
    </div>

    <div>{{ $rows->links() }}</div>

    {{-- keepalive --}}
    <div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" class="hidden"></div>
</div>
