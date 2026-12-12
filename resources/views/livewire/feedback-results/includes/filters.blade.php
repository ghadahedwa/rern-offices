{{-- فلاتر مشتركة لشاشات نتائج رأي المواطن: محافظة / مقر / فترة / الهوية --}}
@php
    $inp = 'w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]';
    $lbl = 'block text-xs font-medium text-zinc-500 dark:text-zinc-400 mb-1';
    $withIdentity = $this->showsIdentityFilter();
@endphp

<div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5">
    {{-- ⚠️ الفئتان صريحتان لا مركّبتان بالنص — البناء لا يرى lg:grid-cols-{{ $n }} --}}
    <div class="grid grid-cols-1 md:grid-cols-2 {{ $withIdentity ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }} gap-4">
        {{-- منسدلتان ببحثٍ داخلهما (شكل «تقرير بحث متقدم») — والمقر بعد المحافظة دائماً: أسماء المقرات تتكرر بين المحافظات --}}
        @if($this->showsOfficeFilters())
        @include('livewire.feedback-results.includes.search-select', [
            'label' => __('home.fr_governorate'), 'model' => 'governorate_id', 'search' => 'governorateSearch',
            'options' => $this->governorateOptions, 'all' => __('home.fr_all_governorates'),
            'placeholder' => __('home.fr_search_governorate'),
        ])

        @if($this->showsOfficeSelect())
        @include('livewire.feedback-results.includes.search-select', [
            'label' => __('home.fr_office'), 'model' => 'office_id', 'search' => 'officeSearch',
            'options' => $this->officeOptions, 'all' => __('home.fr_all_offices'),
            'placeholder' => __('home.fr_search_office'),
            'disabled' => $governorate_id === '', 'disabledText' => __('home.fr_pick_governorate_first'),
        ])
        @endif
        @endif

        <div>
            <label class="{{ $lbl }}">{{ __('home.fr_date_from') }}</label>
            <input type="date" wire:model.live="from" class="{{ $inp }}">
        </div>

        <div>
            <label class="{{ $lbl }}">{{ __('home.fr_date_to') }}</label>
            <input type="date" wire:model.live="to" class="{{ $inp }}">
        </div>

        {{-- ثلاثة خيارات ← أزرار ظاهرة (دليل التصميم، قطعة ٤) كـ«النوع» و«المسار» --}}
        @if($withIdentity)
            @php $currentIdentity = $this->filterSet()->identity; @endphp
            <div>
                <label class="{{ $lbl }}">{{ __('home.fr_identity') }}</label>
                <div class="flex w-full rounded-lg border border-zinc-300 dark:border-zinc-600 overflow-hidden text-sm">
                    @foreach(['' => __('home.fr_identity_all')] + collect(\App\Support\FeedbackResults\FeedbackFilterSet::IDENTITIES)->mapWithKeys(fn ($key) => [$key => __('home.fr_identity_'.$key)])->all() as $key => $label)
                        <button type="button" wire:click="$set('identity', '{{ $key }}')"
                                class="flex-1 px-2 py-2 font-medium transition {{ $loop->first ? '' : 'border-r border-zinc-300 dark:border-zinc-600' }}
                                    {{ $currentIdentity === $key
                                        ? 'bg-[#c9a847] text-white'
                                        : 'bg-white dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700' }}">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- اختصارات فترة جاهزة — تغني عن اختيار تاريخين يدوياً في الحالات الشائعة --}}
    <div class="mt-4 flex flex-wrap items-center gap-2">
        @php $active = $this->activePeriod(); @endphp
        @foreach($this->periodOptions() as $period)
            <button type="button" wire:click="setPeriod('{{ $period }}')"
                    class="px-3 py-1.5 rounded-full text-xs font-medium border transition
                        {{ $active === $period
                            ? 'border-[#c9a847] bg-[#c9a847] text-white'
                            : 'border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700' }}">
                {{ __('home.fr_period_'.$period) }}
            </button>
        @endforeach
    </div>

    @if($this->hasActiveFilters())
        <div class="mt-4">
            <button type="button" wire:click="resetFilters"
                    class="inline-flex items-center gap-1.5 text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700 transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                {{ __('home.fr_reset_filters') }}
            </button>
        </div>
    @endif
</div>
