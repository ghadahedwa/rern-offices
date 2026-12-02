{{-- صف تفاصيل الاستبيان تحت سطره: البيانات · الاحتياجات الإنشائية · الأعداد المطلوبة وحدها · الملاحظات. --}}
@php
    $k = 'text-xs text-zinc-400 dark:text-zinc-500 mb-0.5';
@endphp

<div class="rounded-lg border border-[#c9a847]/30 bg-white dark:bg-zinc-900 p-5 max-sm:p-3 shadow-sm space-y-5">

    <div class="flex flex-wrap items-center gap-x-6 gap-y-1 rounded-md bg-zinc-50 dark:bg-zinc-800/60 px-3 py-2 text-sm">
        <span><span class="text-zinc-400">{{ __('home.nd_name') }}:</span> <b class="text-zinc-800 dark:text-zinc-100">{{ $need->requester_name }}</b></span>
        <span><span class="text-zinc-400">{{ __('home.nd_reported_on') }}:</span> <b class="text-zinc-800 dark:text-zinc-100" dir="ltr">{{ $need->reported_on->format('Y-m-d') }}</b></span>
    </div>

    <div>
        <p class="{{ $k }}">{{ __('home.nd_address') }}</p>
        <p class="text-sm text-zinc-800 dark:text-zinc-100 whitespace-pre-line">{{ $need->address }}</p>
    </div>

    <div>
        <p class="{{ $k }}">{{ __('home.nd_sec_construction') }}</p>
        @php($labels = $need->constructionLabels())
        @if($labels)
            <div class="flex flex-wrap gap-1.5 mt-1">
                @foreach($labels as $label)
                    <span class="rounded-full px-2.5 py-0.5 text-xs bg-[#c9a847]/15 text-[#8a6f1f] dark:text-[#e0c56a]">{{ $label }}</span>
                @endforeach
            </div>
        @else
            <p class="text-sm text-zinc-400">—</p>
        @endif
    </div>

    @foreach(['nd_sec_furniture' => \App\Models\OfficeNeed::FURNITURE, 'nd_sec_devices' => \App\Models\OfficeNeed::DEVICES] as $secKey => $group)
        @php($requested = array_filter($group, fn ($label, $column) => (int) $need->{$column} > 0, ARRAY_FILTER_USE_BOTH))
        <div>
            <p class="{{ $k }}">{{ __('home.'.$secKey) }} — {{ __('home.nd_total') }} {{ $need->groupTotal($group) }}</p>
            @if($requested)
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 mt-1">
                    @foreach($requested as $column => $label)
                        <div class="flex items-center justify-between gap-2 rounded-md border border-zinc-100 dark:border-zinc-800 px-2.5 py-1.5 text-sm">
                            <span class="truncate text-zinc-600 dark:text-zinc-300" title="{{ $label }}">{{ $label }}</span><b class="text-zinc-800 dark:text-zinc-100">{{ $need->{$column} }}</b>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-sm text-zinc-400">—</p>
            @endif
        </div>
    @endforeach

    <div>
        <p class="{{ $k }}">{{ __('home.nd_notes') }}</p>
        <p class="text-sm text-zinc-800 dark:text-zinc-100 whitespace-pre-line">{{ filled($need->notes) ? $need->notes : '—' }}</p>
    </div>

    <p class="text-xs text-zinc-400 border-t border-zinc-100 dark:border-zinc-800 pt-3">
        {{ __('home.fv_last_update') }}: {{ \App\Support\LocalTime::stamp($need->updated_at) }}
        · {{ __('home.fv_ip') }}: <span dir="ltr">{{ $need->ip_address ?? '—' }}</span>
    </p>
</div>
