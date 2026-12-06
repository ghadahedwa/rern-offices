<div class="p-6 space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.fv_title') }}</h1>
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

    {{-- ===== كارت الرابط — السوبر أدمن وحده ===== --}}
    @if($manageLink)
        <livewire:offices.offices-portal-card />

        {{-- بلا صورة QR (طلب المستخدمة) — زرّ «تنزيل الـQR» لمن يطبعه --}}
        <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5 flex flex-col sm:flex-row gap-5 sm:items-center">
            <div class="flex-1 min-w-0 space-y-2">
                <div class="flex items-center gap-2">
                    <span class="font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.fv_link_title') }}</span>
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
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.fv_link_hint', ['count' => $linkCount]) }}</p>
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

        {{-- تأكيد تغيير الرابط — القديم يتوقف فوراً على كل الموبايلات --}}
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
        <x-filter-input :label="__('home.search')" wire:model.live.debounce.300ms="search" :placeholder="__('home.fv_search_ph')" />
        @include('livewire.feedback-results.includes.search-select', [
            'label' => __('home.fv_governorate'), 'model' => 'governorate', 'search' => 'governorateSearch',
            'options' => $this->governorateOptions(), 'all' => __('home.all_governorates'),
            'placeholder' => __('home.fv_search_governorate'), 'lbl' => $lbl, 'inp' => $inp,
        ])
        @include('livewire.feedback-results.includes.search-select', [
            'label' => __('home.fv_office'), 'model' => 'office', 'search' => 'officeSearch',
            'options' => $this->officeOptions(), 'all' => __('home.fv_all_offices'),
            'disabled' => ! ctype_digit($governorate), 'disabledText' => __('home.fv_choose_governorate_first'),
            'placeholder' => __('home.fv_search_office'), 'lbl' => $lbl, 'inp' => $inp,
        ])
        <x-filter-input :label="__('home.fv_from')" type="date" wire:model.live="from" />
        <x-filter-input :label="__('home.fv_to')" type="date" wire:model.live="to" />
    </x-filter-bar>

    {{-- ===== الجدول — على الموبايل العمود الأساسي وتحته سطر بما خُفي ===== --}}
    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm overflow-x-auto">
        <table class="w-full sm:table-fixed text-sm text-right">
            <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs">
                <tr>
                    @include('livewire.partials.sortable-th', ['column' => 'visited', 'label' => __('home.fv_visited_on'), 'thClass' => 'sm:w-[12%]'])
                    @include('livewire.partials.sortable-th', ['column' => 'office', 'label' => __('home.fv_office'), 'thClass' => 'sm:w-[25%]'])
                    <th class="px-3 py-3 font-medium w-[16%] max-sm:hidden">{{ __('home.fv_visitor') }}</th>
                    <th class="px-3 py-3 font-medium w-[13%] max-xl:hidden">{{ \App\Models\FieldVisit::CHOICES['structural'][1] }}</th>
                    <th class="px-3 py-3 font-medium w-[11%] max-md:hidden">{{ __('home.fv_service_short') }}</th>
                    <th class="px-3 py-3 font-medium sm:w-[8%]">{{ __('home.fv_details') }}</th>
                    <th class="px-3 py-3 font-medium sm:w-[15%]"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse($visits as $visit)
                    @php($open = $expanded === $visit->id)
                    {{-- الصف المفتوح + صف تفاصيله كتلة واحدة: تظليل ذهبي بلا فاصل — كشاشات نتائج رأي المواطن --}}
                    <tr wire:key="fv-{{ $visit->id }}" class="align-top transition {{ $open ? 'bg-[#c9a847]/10 dark:bg-[#c9a847]/15' : 'hover:bg-zinc-50 dark:hover:bg-zinc-800/50' }}">
                        <td class="px-3 py-3 max-sm:px-2 text-zinc-700 dark:text-zinc-200 whitespace-nowrap">
                            <span dir="ltr" class="inline-block">{{ $visit->visited_on->format('Y-m-d') }}</span>
                            <p class="text-xs text-zinc-400 max-sm:hidden">{{ __('home.fv_received') }} {{ \App\Support\LocalTime::time($visit->created_at) }}</p>
                        </td>
                        <td class="px-3 py-3">
                            <p class="font-medium text-zinc-800 dark:text-zinc-100 sm:truncate" title="{{ $visit->office?->name }}">{{ $visit->office?->name ?? __('home.fv_office_deleted') }}</p>
                            <p class="text-xs text-zinc-400 sm:truncate">{{ $visit->governorate?->name ?? '—' }} · {{ $visit->office?->officeType?->name ?? '—' }}</p>
                            <p class="text-xs text-zinc-500 sm:hidden mt-0.5">{{ $visit->visitor_name }}</p>
                        </td>
                        <td class="px-3 py-3 max-sm:hidden">
                            <p class="text-zinc-700 dark:text-zinc-200 truncate" title="{{ $visit->visitor_name }}">{{ $visit->visitor_name }}</p>                        </td>
                        <td class="px-3 py-3 max-xl:hidden">@include('livewire.offices.field-visits.tone-pill', ['column' => 'structural'])</td>
                        <td class="px-3 py-3 max-md:hidden">@include('livewire.offices.field-visits.tone-pill', ['column' => 'service_level'])</td>
                        <td class="px-3 py-3 max-sm:px-2">
                            <button type="button" wire:click="toggle({{ $visit->id }})" title="{{ __('home.fv_details') }}"
                                    class="inline-flex items-center justify-center w-7 h-7 rounded-md border transition
                                        {{ $open ? 'border-[#c9a847] bg-[#c9a847] text-white' : 'border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700' }}">
                                <svg class="w-4 h-4 transition-transform {{ $open ? 'rotate-180' : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>
                        </td>
                        <td class="px-3 py-3 max-sm:px-2">
                            <div class="flex items-center gap-1.5 max-sm:flex-col max-sm:items-stretch">
                                <a href="{{ route('offices.field-visits.show', $visit) }}" wire:navigate
                                   class="text-center text-xs px-3 py-1 rounded-full bg-blue-50 text-blue-700 hover:bg-blue-100 dark:bg-blue-900/30 dark:text-blue-300 transition">{{ __('home.fv_open') }}</a>
                                @if($canDelete)
                                    <button type="button" wire:click="confirmDelete({{ $visit->id }})"
                                            class="text-xs px-3 py-1 rounded-full bg-red-50 text-red-700 hover:bg-red-100 dark:bg-red-900/30 dark:text-red-300 transition">{{ __('home.delete') }}</button>
                                @endif
                            </div>
                        </td>
                    </tr>

                    @if($open)
                        {{-- border-t-0!: يلغي فاصل divide-y فيلتحم بالصف الأعلى · border-b-2: يقفل الكتلة --}}
                        <tr wire:key="fv-details-{{ $visit->id }}" class="bg-[#c9a847]/10 dark:bg-[#c9a847]/15 border-t-0! border-b-2 border-b-zinc-300 dark:border-b-zinc-600">
                            <td colspan="7" class="px-4 max-sm:px-2 pt-0 pb-5">
                                @include('livewire.offices.field-visits.details', ['visit' => $visit])
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="7" class="px-3 py-10 text-center text-sm text-zinc-400">
                            @if($filtered)
                                {{ __('home.fv_no_match') }}
                                <button type="button" wire:click="resetFilters" class="block mx-auto mt-3 text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800">{{ __('home.reset_filters') }}</button>
                            @else
                                {{ __('home.fv_empty') }}
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $visits->links() }}

    @include('livewire.partials.delete-modal')
</div>
