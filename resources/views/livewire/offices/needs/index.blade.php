<div class="p-6 space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.nd_title') }}</h1>
        <div class="flex items-center gap-2">
            <button type="button" wire:click="exportExcel" wire:loading.attr="disabled" wire:target="exportExcel"
                    class="text-sm px-4 py-2 rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 transition">
                Excel
            </button>
            <a href="{{ $pdfUrl }}" target="_blank"
               class="text-sm px-4 py-2 rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 transition">
                {{ __('home.fv_pdf') }}
            </a>
        </div>
    </div>

    {{-- ===== كارت الرابط — السوبر أدمن وحده (نمط رابط البحث الميداني) ===== --}}
    @if($manageLink)
        <livewire:offices.offices-portal-card />

        <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5 flex flex-col sm:flex-row gap-5 sm:items-center">
            <div class="flex-1 min-w-0 space-y-2">
                <div class="flex items-center gap-2">
                    <span class="font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.nd_link_title') }}</span>
                    @if($linkActive)
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400">{{ __('home.fv_link_open') }}</span>
                    @else
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400">{{ __('home.fv_link_closed_badge') }}</span>
                    @endif
                </div>
                <div x-data="{ copied: false }" class="flex items-center gap-2 max-w-full">
                    <code dir="ltr" class="block truncate text-xs sm:text-sm bg-zinc-50 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-md px-2.5 py-1.5 text-zinc-700 dark:text-zinc-200">{{ $linkUrl }}</code>
                    <button type="button" @click="navigator.clipboard.writeText(@js($linkUrl)); copied = true; setTimeout(() => copied = false, 1500)"
                            class="shrink-0 text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition">
                        <span x-show="! copied">{{ __('home.fv_copy') }}</span><span x-show="copied" style="display:none">{{ __('home.fv_copied') }}</span>
                    </button>
                </div>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.nd_link_hint', ['count' => $linkCount]) }}</p>
            </div>

            <div class="flex sm:flex-col gap-2 flex-wrap">
                <button type="button" wire:click="downloadQr"
                        class="text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition">{{ __('home.fv_download_qr') }}</button>
                <button type="button" wire:click="toggleLink"
                        class="text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition">{{ $linkActive ? __('home.fv_stop_link') : __('home.fv_open_link') }}</button>
                <button type="button" wire:click="$set('confirmRegenerate', true)"
                        class="text-xs px-3 py-1.5 rounded-md border border-red-300 dark:border-red-800 text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition">{{ __('home.fv_regenerate') }}</button>
            </div>
        </div>

        {{-- تأكيد تغيير الرابط — القديم يتوقف فوراً --}}
        <div x-show="$wire.confirmRegenerate" @click.self="$wire.confirmRegenerate = false" style="display:none"
             class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white dark:bg-zinc-900 border-2 border-red-500 p-5 space-y-4">
                <h3 class="font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.fv_regenerate') }}</h3>
                <p class="text-sm text-zinc-600 dark:text-zinc-300 leading-relaxed">{{ __('home.fv_regenerate_warning') }}</p>
                <div class="flex gap-3">
                    <button type="button" wire:click="regenerateLink" class="flex-1 bg-red-500 hover:bg-red-600 text-white text-sm font-medium py-2.5 rounded-lg transition">{{ __('home.fv_regenerate_confirm') }}</button>
                    <button type="button" @click="$wire.confirmRegenerate = false" class="flex-1 border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 text-sm font-medium py-2.5 rounded-lg hover:bg-zinc-50 dark:hover:bg-zinc-800 transition">{{ __('home.cancel') }}</button>
                </div>
            </div>
        </div>
    @endif

    @include('livewire.partials.no-governorates-notice')

    {{-- ===== الفلاتر ===== --}}
    @php
        $lbl = 'block text-xs font-medium text-zinc-500 dark:text-zinc-400 mb-1';
        $inp = 'w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100';
    @endphp
    <x-filter-bar :active="$filtered" :per-page-options="$this->perPageOptions()" :columns="5">
        <x-filter-input :label="__('home.search')" wire:model.live.debounce.300ms="search" :placeholder="__('home.nd_search_ph')" />
        @include('livewire.feedback-results.includes.search-select', [
            'label' => __('home.nd_governorate'), 'model' => 'governorate', 'search' => 'governorateSearch',
            'options' => $this->governorateOptions(), 'all' => __('home.all_governorates'),
            'placeholder' => __('home.fv_search_governorate'), 'lbl' => $lbl, 'inp' => $inp,
        ])
        @include('livewire.feedback-results.includes.search-select', [
            'label' => __('home.nd_office'), 'model' => 'office', 'search' => 'officeSearch',
            'options' => $this->officeOptions(), 'all' => __('home.fv_all_offices'),
            'disabled' => ! ctype_digit($governorate), 'disabledText' => __('home.fv_choose_governorate_first'),
            'placeholder' => __('home.fv_search_office'), 'lbl' => $lbl, 'inp' => $inp,
        ])
        <x-filter-input :label="__('home.fv_from')" type="date" wire:model.live="from" />
        <x-filter-input :label="__('home.fv_to')" type="date" wire:model.live="to" />
    </x-filter-bar>

    {{-- ===== ملخّص الإجماليات — بالفلاتر نفسها (طلب م. محمد عبده) ===== --}}
    @if($summary['offices'] > 0)
        @include('livewire.offices.needs.summary', ['summary' => $summary])
    @endif

    {{-- ===== الجدول ===== --}}
    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm overflow-x-auto">
        <table class="w-full sm:table-fixed text-sm text-right">
            <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs">
                <tr>
                    @include('livewire.partials.sortable-th', ['column' => 'reported', 'label' => __('home.nd_reported_on'), 'thClass' => 'sm:w-[12%]'])
                    @include('livewire.partials.sortable-th', ['column' => 'office', 'label' => __('home.nd_office'), 'thClass' => 'sm:w-[28%]'])
                    <th class="px-3 py-3 font-medium w-[17%] max-sm:hidden">{{ __('home.nd_name') }}</th>
                    <th class="px-3 py-3 font-medium w-[20%] max-lg:hidden">{{ __('home.nd_sec_construction') }}</th>
                    <th class="px-3 py-3 font-medium sm:w-[8%]">{{ __('home.fv_details') }}</th>
                    <th class="px-3 py-3 font-medium sm:w-[15%]"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse($needs as $need)
                    @php($open = $expanded === $need->id)
                    <tr wire:key="nd-{{ $need->id }}" class="align-top transition {{ $open ? 'bg-[#c9a847]/10 dark:bg-[#c9a847]/15' : 'hover:bg-zinc-50 dark:hover:bg-zinc-800/50' }}">
                        <td class="px-3 py-3 max-sm:px-2 text-zinc-700 dark:text-zinc-200 whitespace-nowrap">
                            <span dir="ltr" class="inline-block">{{ $need->reported_on->format('Y-m-d') }}</span>
                        </td>
                        <td class="px-3 py-3">
                            <p class="font-medium text-zinc-800 dark:text-zinc-100 sm:truncate" title="{{ $need->office?->name }}">{{ $need->office?->name ?? __('home.fv_office_deleted') }}</p>
                            <p class="text-xs text-zinc-400 sm:truncate">{{ $need->governorate?->name ?? '—' }} · {{ $need->office?->officeType?->name ?? '—' }}</p>
                            <p class="text-xs text-zinc-500 sm:hidden mt-0.5">{{ $need->requester_name }}</p>
                        </td>
                        <td class="px-3 py-3 max-sm:hidden">
                            <p class="text-zinc-700 dark:text-zinc-200 truncate" title="{{ $need->requester_name }}">{{ $need->requester_name }}</p>
                        </td>
                        @php($labels = $need->constructionLabels())
                        <td class="px-3 py-3 max-lg:hidden">
                            <p class="text-zinc-600 dark:text-zinc-300 truncate" title="{{ implode('، ', $labels) }}">{{ $labels ? implode('، ', $labels) : '—' }}</p>
                        </td>
                        <td class="px-3 py-3 max-sm:px-2">
                            <button type="button" wire:click="toggle({{ $need->id }})" title="{{ __('home.fv_details') }}"
                                    class="inline-flex items-center justify-center w-7 h-7 rounded-md border transition
                                        {{ $open ? 'border-[#c9a847] bg-[#c9a847] text-white' : 'border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700' }}">
                                <svg class="w-4 h-4 transition-transform {{ $open ? 'rotate-180' : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>
                        </td>
                        <td class="px-3 py-3 max-sm:px-2">
                            @if($canDelete)
                                <button type="button" wire:click="confirmDelete({{ $need->id }})"
                                        class="text-xs px-3 py-1 rounded-full bg-red-50 text-red-700 hover:bg-red-100 dark:bg-red-900/30 dark:text-red-300 transition">{{ __('home.delete') }}</button>
                            @endif
                        </td>
                    </tr>

                    @if($open)
                        <tr wire:key="nd-details-{{ $need->id }}" class="bg-[#c9a847]/10 dark:bg-[#c9a847]/15 border-t-0! border-b-2 border-b-zinc-300 dark:border-b-zinc-600">
                            <td colspan="6" class="px-4 max-sm:px-2 pt-0 pb-5">
                                @include('livewire.offices.needs.details', ['need' => $need])
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="6" class="px-3 py-10 text-center text-sm text-zinc-400">
                            @if($filtered)
                                {{ __('home.nd_no_match') }}
                                <button type="button" wire:click="resetFilters" class="block mx-auto mt-3 text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800">{{ __('home.reset_filters') }}</button>
                            @else
                                {{ __('home.nd_empty') }}
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $needs->links() }}

    @include('livewire.partials.delete-modal')
</div>
