@php
    $choices = \App\Models\FieldVisit::CHOICES;
    $card = 'rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5';
    $k = 'text-xs text-zinc-400 dark:text-zinc-500 mb-0.5';
    $v = 'text-sm text-zinc-800 dark:text-zinc-100';
@endphp

<div class="p-6 max-w-4xl mx-auto space-y-6">

    <div class="flex items-center gap-4 min-w-0">
        <a href="{{ \App\Support\ListReturnUrl::back('offices.field-visits') }}" wire:navigate
           class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-zinc-300 dark:border-zinc-600 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-700 transition shrink-0">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
            </svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.fv_show_title') }}</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-0.5">
                {{ $visit->office?->name ?? __('home.fv_office_deleted') }} &mdash; {{ $visit->governorate?->name ?? '—' }}
                @if($visit->office?->officeType) &mdash; {{ $visit->office->officeType->name }} @endif
            </p>
        </div>
    </div>

    {{-- الزيارة --}}
    <div class="{{ $card }}">
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.fv_sec_visit')])
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div><p class="{{ $k }}">{{ __('home.fv_visited_on') }}</p><p class="{{ $v }}" dir="ltr" style="text-align:right">{{ $visit->visited_on->format('Y-m-d') }}</p></div>
            <div><p class="{{ $k }}">{{ __('home.fv_name') }}</p><p class="{{ $v }}">{{ $visit->visitor_name }}</p></div>
            <div><p class="{{ $k }}">{{ __('home.fv_national_id') }}</p><p class="{{ $v }}" dir="ltr" style="text-align:right">{{ $visit->visitor_national_id }}</p></div>
            <div><p class="{{ $k }}">{{ __('home.fv_phone') }}</p><p class="{{ $v }}" dir="ltr" style="text-align:right">{{ $visit->visitor_phone }}</p></div>
            <div><p class="{{ $k }}">{{ __('home.fv_received_at') }}</p><p class="{{ $v }}">{{ \App\Support\LocalTime::stamp($visit->created_at) }}</p></div>
            <div><p class="{{ $k }}">{{ __('home.fv_ip') }}</p><p class="{{ $v }}" dir="ltr" style="text-align:right">{{ $visit->ip_address ?? '—' }}</p></div>
        </div>
    </div>

    @foreach([
        'fv_sec_condition' => ['structural', 'cleanliness', 'archive'],
        'fv_sec_service'   => ['work_schedule', 'citizen_treatment', 'qr_code', 'processing_speed', 'e_booking', 'shift_transfer', 'service_level'],
    ] as $secKey => $columns)
        <div class="{{ $card }}">
            @include('livewire.offices.field-visits.section-head', ['title' => __('home.'.$secKey)])
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach($columns as $column)
                    <div>
                        <p class="{{ $k }}">{{ $choices[$column][0] }} · {{ $choices[$column][1] }}</p>
                        @include('livewire.offices.field-visits.tone-pill', ['column' => $column])
                    </div>
                @endforeach
                @if($secKey === 'fv_sec_service')
                    <div>
                        <p class="{{ $k }}">{{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[0] }} · {{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[1] }}</p>
                        <p class="{{ $v }}">{{ $visit->daily_transactions ?? '—' }}</p>
                    </div>
                @endif
            </div>
        </div>
    @endforeach

    {{-- قوة المكتب --}}
    <div class="{{ $card }}">
        @include('livewire.offices.field-visits.section-head', ['title' => \App\Models\FieldVisit::STAFF_ITEM[0].' · '.\App\Models\FieldVisit::STAFF_ITEM[1]])
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            @foreach(\App\Models\FieldVisit::STAFF as $column => $label)
                <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 px-3 py-2">
                    <p class="{{ $k }}">{{ $label }}</p>
                    <p class="text-base font-semibold text-zinc-800 dark:text-zinc-100">{{ $visit->{$column} ?? '—' }}</p>
                </div>
            @endforeach
            <div class="rounded-lg bg-[#c9a847]/10 px-3 py-2">
                <p class="text-xs text-[#b8962e] mb-0.5">{{ __('home.fv_total') }}</p>
                <p class="text-base font-bold text-[#b8962e]">{{ $visit->staffTotal() ?? '—' }}</p>
            </div>
        </div>
    </div>

    {{-- الملاحظات --}}
    <div class="{{ $card }}">
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.fv_sec_texts')])
        <div class="space-y-4">
            @foreach(\App\Models\FieldVisit::TEXTS as $column => $label)
                <div>
                    <p class="{{ $k }}">{{ $label }}</p>
                    <p class="{{ $v }} whitespace-pre-line">{{ $visit->{$column} ?: '—' }}</p>
                </div>
            @endforeach
        </div>
    </div>
</div>
