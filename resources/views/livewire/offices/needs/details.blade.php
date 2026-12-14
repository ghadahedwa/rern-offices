{{-- صف تفاصيل الاستبيان تحت سطره: البيانات · الاحتياجات الإنشائية · الأعداد المطلوبة وحدها · الملاحظات. --}}
@php
    $k = 'text-xs text-zinc-400 dark:text-zinc-500 mb-0.5';
@endphp

<div class="rounded-lg border border-[#c9a847]/30 bg-white dark:bg-zinc-900 p-5 max-sm:p-3 shadow-sm space-y-5">

    <div class="flex flex-wrap items-center gap-x-6 gap-y-1 rounded-md bg-zinc-50 dark:bg-zinc-800/60 px-3 py-2 text-sm">
        <span><span class="text-zinc-400">{{ __('home.nd_name') }}:</span> <b class="text-zinc-800 dark:text-zinc-100">{{ $need->requester_name }}</b></span>
        <span><span class="text-zinc-400">{{ __('home.nd_reported_on') }}:</span> <b class="text-zinc-800 dark:text-zinc-100" dir="ltr">{{ $need->reported_on->format('Y-m-d') }}</b></span>
    </div>

    @include('livewire.offices.needs.body')

    <p class="text-xs text-zinc-400 border-t border-zinc-100 dark:border-zinc-800 pt-3">
        {{ __('home.fv_last_update') }}: {{ \App\Support\LocalTime::stamp($need->updated_at) }}
        · {{ __('home.fv_ip') }}: <span dir="ltr">{{ $need->ip_address ?? '—' }}</span>
    </p>
</div>
