{{-- صف تفاصيل الزيارة تحت سطرها (كصف التفاصيل في نتائج رأي المواطن): البنود بألوانها · قوة المكتب · ما كُتب من نصوص.
     «الإجراءات المتخذة» أول النصوص — هي ما يُتابَع — والفارغ لا يظهر. والصفحة الكاملة للطباعة. --}}
@php
    $k = 'text-xs text-zinc-400 dark:text-zinc-500 mb-0.5';
    $texts = collect(\App\Models\FieldVisit::TEXTS)
        ->sortBy(fn ($label, $column) => $column === 'actions_taken' ? 0 : 1)
        ->filter(fn ($label, $column) => filled($visit->{$column}));
@endphp

<div class="rounded-lg border border-[#c9a847]/30 bg-white dark:bg-zinc-900 p-5 max-sm:p-3 shadow-sm space-y-5">

    {{-- مَن كتب التقرير أول الصندوق — يُقرأ وحده بلا الرجوع إلى أعمدة السطر (وعمود الاسم يختفي على الموبايل) --}}
    <div class="flex flex-wrap items-center gap-x-6 gap-y-1 rounded-md bg-zinc-50 dark:bg-zinc-800/60 px-3 py-2 text-sm">
        <span><span class="text-zinc-400">{{ __('home.fv_visitor') }}:</span> <b class="text-zinc-800 dark:text-zinc-100">{{ $visit->visitor_name }}</b></span>
        <span><span class="text-zinc-400">{{ __('home.fv_visited_on') }}:</span> <b class="text-zinc-800 dark:text-zinc-100" dir="ltr">{{ $visit->visited_on->format('Y-m-d') }}</b></span>
    </div>

    <div>
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.fv_items')])
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-3">
            {{-- البند ١٦ (تناسب القوة) مع قوة المكتب أدناه لا هنا — فيُقرأ الترقيم متتابعاً --}}
            @foreach(\Illuminate\Support\Arr::except(\App\Models\FieldVisit::CHOICES, 'staffing_fit') as $column => [$number, $label])
                <div>
                    <p class="{{ $k }}">{{ $number }} · {{ $label }}</p>
                    @include('livewire.offices.field-visits.tone-pill', ['column' => $column])
                </div>
            @endforeach
            <div>
                <p class="{{ $k }}">{{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[0] }} · {{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[1] }}</p>
                <p class="text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ $visit->daily_transactions ?? '—' }}</p>
            </div>
        </div>
    </div>

    <div>
        @include('livewire.offices.field-visits.section-head', ['title' => \App\Models\FieldVisit::STAFF_ITEM[0].' · '.\App\Models\FieldVisit::STAFF_ITEM[1]])
        <div class="flex flex-wrap gap-2">
            @foreach(\App\Models\FieldVisit::STAFF as $column => $label)
                <span class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 dark:border-zinc-700 px-2.5 py-1 text-xs text-zinc-600 dark:text-zinc-300">
                    {{ $label }} <b class="text-zinc-800 dark:text-zinc-100">{{ $visit->{$column} ?? '—' }}</b>
                </span>
            @endforeach
            <span class="inline-flex items-center gap-1.5 rounded-md bg-[#c9a847]/15 px-2.5 py-1 text-xs font-semibold text-[#b8962e]">
                {{ __('home.fv_total') }} {{ $visit->staffTotal() ?? '—' }}
            </span>
        </div>
        <div class="mt-3">
            <p class="{{ $k }}">{{ \App\Models\FieldVisit::CHOICES['staffing_fit'][0] }} · {{ \App\Models\FieldVisit::CHOICES['staffing_fit'][1] }}</p>
            @include('livewire.offices.field-visits.tone-pill', ['column' => 'staffing_fit'])
        </div>
    </div>

    <div>
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.fv_sec_texts')])
        @forelse($texts as $column => $label)
            <div class="mb-3 last:mb-0">
                <p class="{{ $k }}">{{ $label }}</p>
                <p class="text-sm text-zinc-700 dark:text-zinc-200 whitespace-pre-line">{{ $visit->{$column} }}</p>
            </div>
        @empty
            <p class="text-sm text-zinc-400">{{ __('home.fv_no_texts') }}</p>
        @endforelse
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 dark:border-zinc-800 pt-3">
        <p class="text-xs text-zinc-400">
            {{ __('home.fv_received_at') }}: {{ \App\Support\LocalTime::stamp($visit->created_at) }}
            · {{ __('home.fv_ip') }}: <span dir="ltr">{{ $visit->ip_address ?? '—' }}</span>
        </p>
        <a href="{{ route('offices.field-visits.show', $visit) }}" wire:navigate
           class="text-xs px-3 py-1.5 rounded-md border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 transition">{{ __('home.fv_full_page') }}</a>
    </div>
</div>
