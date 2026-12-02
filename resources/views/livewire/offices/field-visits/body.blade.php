{{-- جسم الزيارة: البنود بألوانها · قوة المكتب · النصوص — يقرؤه صفّ التفاصيل في شاشة الزيارات وتاب «الزيارة الميدانية» في صفحة المقر. $visit --}}
@php($k = 'text-xs text-zinc-400 dark:text-zinc-500 mb-0.5')

<div class="space-y-5">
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
        @foreach(\App\Models\FieldVisit::TEXTS as $column => $label)
            <div class="mb-3 last:mb-0">
                <p class="{{ $k }}">{{ $label }}</p>
                <p class="text-sm text-zinc-700 dark:text-zinc-200 whitespace-pre-line">{{ $visit->{$column} ?: '—' }}</p>
            </div>
        @endforeach
    </div>
</div>
