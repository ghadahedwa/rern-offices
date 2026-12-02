{{-- ملخّص الإجماليات بالفلاتر المختارة: لكل احتياجٍ إنشائي عددُ المقرات التي طلبته، ولكل صنفٍ مجموعُ أعداده.
     الصفر باهت لا مخفي — «لم يطلبه أحد» معلومةٌ أيضاً. --}}
@php
    $groups = [
        'nd_sec_furniture' => \App\Models\OfficeNeed::FURNITURE,
        'nd_sec_devices'   => \App\Models\OfficeNeed::DEVICES,
    ];
@endphp
<div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5 space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.nd_summary')])
        <span class="text-sm text-zinc-500 dark:text-zinc-400 -mt-5">{{ __('home.nd_summary_offices', ['count' => $summary['offices']]) }}</span>
    </div>

    <div>
        <p class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 mb-2">{{ __('home.nd_sec_construction') }} <span class="font-normal">— {{ __('home.nd_offices_requested') }}</span></p>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            @foreach(\App\Models\OfficeNeed::CONSTRUCTION as $column => $label)
                @php($n = $summary['construction'][$column])
                <div class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm {{ $n ? 'border-[#c9a847]/40 bg-[#c9a847]/5' : 'border-zinc-100 dark:border-zinc-800 text-zinc-400' }}">
                    <span class="truncate">{{ $label }}</span><b class="{{ $n ? 'text-[#b8962e]' : '' }}">{{ $n }}</b>
                </div>
            @endforeach
        </div>
    </div>

    @foreach($groups as $secKey => $group)
        <div>
            <p class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 mb-2">
                {{ __('home.'.$secKey) }} — {{ __('home.nd_total') }} {{ number_format(array_sum(array_intersect_key($summary['counts'], $group))) }}
            </p>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                @foreach($group as $column => $label)
                    @php($n = $summary['counts'][$column])
                    <div class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm {{ $n ? 'border-[#c9a847]/40 bg-[#c9a847]/5' : 'border-zinc-100 dark:border-zinc-800 text-zinc-400' }}">
                        <span class="truncate" title="{{ $label }}">{{ $label }}</span><b class="{{ $n ? 'text-[#b8962e]' : '' }}">{{ number_format($n) }}</b>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
