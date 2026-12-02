{{-- خطوة «الزيارة الميدانية» في فورم المقر — البنود بترتيب فورم الرابط (Concerns\EditsFieldVisit).
     الحالة في $visit، والاختيارات قوائم منسدلة كباقي الفورم، بندان في الصف.
     $inp · $lbl · $err من create.blade --}}
@php($digits = "this.value = this.value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\D/g, '')")

<div class="space-y-8">

    {{-- الزيارة المحفوظة كما في تاب العرض — مَن قام بها ومتى وآخر تعديل (الزيارة واحدة وآخر تقرير يكتب فوق السابق) --}}
    @if ($visitSaved)
        <div class="flex flex-wrap gap-x-6 gap-y-1 rounded-lg bg-zinc-50 dark:bg-zinc-800/60 px-4 py-3 text-sm">
            <span><span class="text-zinc-400">{{ __('home.fv_visited_on') }}:</span> <b class="text-zinc-800 dark:text-zinc-100" dir="ltr">{{ $visitSaved['date'] }}</b></span>
            <span><span class="text-zinc-400">{{ __('home.fv_visitor') }}:</span> <b class="text-zinc-800 dark:text-zinc-100">{{ $visitSaved['name'] }}</b></span>
            <span class="text-zinc-400">{{ __('home.fv_last_update') }}:
                <b class="text-zinc-600 dark:text-zinc-300">{{ $visitSaved['via'] }}</b>
                · <span dir="ltr" class="inline-block">{{ $visitSaved['at_date'] }}</span> {{ $visitSaved['at_time'] }}
            </span>
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 dark:bg-red-900/20 dark:border-red-800 px-4 py-3 text-sm text-red-700 dark:text-red-400">
            <p class="font-medium">{{ __('home.fv_fix_errors') }}</p>
            <p class="mt-0.5 text-xs">{{ __('home.fv_step_hint') }}</p>
        </div>
    @else
        <p class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('home.fv_step_hint') }}</p>
    @endif

    {{-- الزيارة --}}
    <div>
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.fv_sec_visit')])
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="{{ $lbl }}">{{ __('home.fv_visitor') }} <span class="text-red-500">*</span></label>
                <input type="text" wire:model="visit.name" class="{{ $inp }}">
                @error('visit.name')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="{{ $lbl }}">{{ __('home.fv_visited_on') }} <span class="text-red-500">*</span></label>
                <input type="date" wire:model="visit.visited_on" max="{{ \App\Support\LocalTime::at(now())->format('Y-m-d') }}" class="{{ $inp }}">
                @error('visit.visited_on')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    {{-- البنود --}}
    @foreach([
        'fv_sec_condition' => ['structural', 'cleanliness', 'archive'],
        'fv_sec_service'   => ['work_schedule', 'citizen_treatment', 'qr_code', 'processing_speed', 'e_booking', 'shift_transfer', 'daily_transactions', 'service_level'],
    ] as $secKey => $columns)
    <div>
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.'.$secKey)])
        {{-- items-end: عنوان البند ١٢ يلتفّ سطرين فينزل منسدلُه عن جاره --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:items-end">
            @foreach($columns as $column)
                @if($column === 'daily_transactions')
                    <div>
                        <label class="{{ $lbl }}"><span class="text-[#b8962e] font-bold me-1">{{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[0] }}</span>{{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[1] }} <span class="text-red-500">*</span></label>
                        <input type="text" inputmode="numeric" maxlength="6" wire:model="visit.daily_transactions" class="{{ $inp }}" oninput="{{ $digits }}">
                        @error('visit.daily_transactions')<p class="{{ $err }}">{{ $message }}</p>@enderror
                    </div>
                @else
                    @include('livewire.offices.field-visits.edit-choice', ['column' => $column])
                @endif
            @endforeach
        </div>
    </div>
    @endforeach

    {{-- البند ١٥ قوة المكتب — الإجمالي من $wire.visit.staff (لا x-data على حقلٍ فيه wire:model) --}}
    <div x-data>
        @include('livewire.offices.field-visits.section-head', ['title' => \App\Models\FieldVisit::STAFF_ITEM[0].' · '.\App\Models\FieldVisit::STAFF_ITEM[1]])
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach(\App\Models\FieldVisit::STAFF as $column => $label)
                <label wire:key="fv-{{ $column }}" class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 dark:border-zinc-700 ps-3 pe-1.5 py-1.5 text-sm text-zinc-700 dark:text-zinc-200">
                    {{ $label }}
                    <input type="text" inputmode="numeric" maxlength="3" wire:model="visit.staff.{{ $column }}" oninput="{{ $digits }}"
                           class="w-14 shrink-0 text-center border border-zinc-300 dark:border-zinc-600 rounded-md px-1 py-1.5 text-sm bg-white dark:bg-zinc-800 focus:outline-none focus:ring-2 focus:ring-[#c9a847]/40">
                </label>
            @endforeach
        </div>
        <div class="mt-3 flex items-center justify-between rounded-lg bg-[#c9a847]/15 px-4 py-2 text-sm font-semibold text-[#b8962e]">
            <span>{{ __('home.fv_total') }}</span>
            <span x-text="Object.values($wire.visit?.staff || {}).reduce((s, v) => s + (parseInt(v) || 0), 0)"></span>
        </div>
        @if($errors->has('visit.staff.*'))<p class="{{ $err }}">{{ __('home.fv_staff_required') }}</p>@endif

        <div class="mt-5 sm:w-1/2">
            @include('livewire.offices.field-visits.edit-choice', ['column' => 'staffing_fit'])
        </div>
    </div>

    {{-- النصوص --}}
    <div>
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.fv_sec_texts').' ('.__('home.fv_optional').')'])
        <div class="space-y-4">
            @foreach(\App\Models\FieldVisit::TEXTS as $column => $label)
                <div wire:key="fv-{{ $column }}">
                    <label class="{{ $lbl }}">{{ $label }}</label>
                    <textarea rows="3" wire:model="visit.texts.{{ $column }}" class="{{ $inp }}"></textarea>
                    @error('visit.texts.'.$column)<p class="{{ $err }}">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
    </div>
</div>
