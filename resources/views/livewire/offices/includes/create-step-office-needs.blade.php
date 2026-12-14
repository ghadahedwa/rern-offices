{{-- خطوة «احتياجات المقر» في فورم المقر (2026-12-14، «زي الزيارة الميدانية بالظبط») — بنود فورم الرابط
     بترتيبها (Concerns\EditsOfficeNeed). الحالة في $need. $inp · $lbl · $err من create.blade --}}
@php($digits = "this.value = this.value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\D/g, '')")

<div class="space-y-8">

    {{-- الاستبيان المحفوظ كما في تاب العرض — كاتبه وتاريخه وآخر تعديل (واحدٌ للمقر وآخر تعديل يكتب فوق السابق) --}}
    @if ($needSaved)
        <div class="flex flex-wrap gap-x-6 gap-y-1 rounded-lg bg-zinc-50 dark:bg-zinc-800/60 px-4 py-3 text-sm">
            <span><span class="text-zinc-400">{{ __('home.nd_reported_on') }}:</span> <b class="text-zinc-800 dark:text-zinc-100" dir="ltr">{{ $needSaved['date'] }}</b></span>
            <span><span class="text-zinc-400">{{ __('home.nd_name') }}:</span> <b class="text-zinc-800 dark:text-zinc-100">{{ $needSaved['name'] }}</b></span>
            <span class="text-zinc-400">{{ __('home.fv_last_update') }}:
                <b class="text-zinc-600 dark:text-zinc-300">{{ $needSaved['via'] }}</b>
                · <span dir="ltr" class="inline-block">{{ $needSaved['at_date'] }}</span> {{ $needSaved['at_time'] }}
            </span>
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 dark:bg-red-900/20 dark:border-red-800 px-4 py-3 text-sm text-red-700 dark:text-red-400">
            <p class="font-medium">{{ __('home.nd_fix_errors') }}</p>
            <p class="mt-0.5 text-xs">{{ __('home.nd_step_hint') }}</p>
        </div>
    @else
        <p class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('home.nd_step_hint') }}</p>
    @endif

    {{-- البيانات --}}
    <div>
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.nd_sec_basic')])
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="{{ $lbl }}">{{ __('home.nd_name') }} <span class="text-red-500">*</span></label>
                <input type="text" wire:model="need.name" class="{{ $inp }}">
                @error('need.name')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="{{ $lbl }}">{{ __('home.nd_reported_on') }} <span class="text-red-500">*</span></label>
                <input type="date" wire:model="need.reported_on" max="{{ \App\Support\LocalTime::at(now())->format('Y-m-d') }}" class="{{ $inp }}">
                @error('need.reported_on')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <label class="{{ $lbl }}">{{ __('home.nd_address') }} <span class="text-red-500">*</span></label>
                <textarea rows="2" wire:model="need.address" class="{{ $inp }}"></textarea>
                @error('need.address')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    {{-- الاحتياجات الإنشائية — اختيارٌ متعدد --}}
    <div>
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.nd_sec_construction').' ('.__('home.nd_pick_any').')'])
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach(\App\Models\OfficeNeed::CONSTRUCTION as $column => $label)
                <label wire:key="nd-{{ $column }}" class="flex items-center gap-2 rounded-lg border border-zinc-200 dark:border-zinc-700 px-3 py-2 text-sm text-zinc-700 dark:text-zinc-200 cursor-pointer has-[:checked]:border-[#c9a847] has-[:checked]:bg-[#c9a847]/10">
                    <input type="checkbox" wire:model="need.construction.{{ $column }}" class="rounded border-zinc-300 text-[#c9a847] focus:ring-[#c9a847]/40">
                    {{ $label }}
                </label>
            @endforeach
        </div>
    </div>

    {{-- الأثاث والأجهزة ومستلزمات التشغيل — عددٌ لكل صنف، بلا إجمالي (أصنافٌ مختلفة لا تُجمع) --}}
    @foreach(['nd_sec_furniture' => \App\Models\OfficeNeed::FURNITURE, 'nd_sec_devices' => \App\Models\OfficeNeed::DEVICES, 'nd_sec_supplies' => \App\Models\OfficeNeed::SUPPLIES] as $secKey => $group)
    <div>
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.'.$secKey).' ('.__('home.nd_count_hint').')'])
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach($group as $column => $label)
                <label wire:key="nd-{{ $column }}" class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 dark:border-zinc-700 ps-3 pe-1.5 py-1.5 text-sm text-zinc-700 dark:text-zinc-200">
                    <span class="truncate" title="{{ $label }}">{{ $label }}</span>
                    <input type="text" inputmode="numeric" maxlength="3" wire:model="need.counts.{{ $column }}" oninput="{{ $digits }}"
                           class="w-14 shrink-0 text-center border border-zinc-300 dark:border-zinc-600 rounded-md px-1 py-1.5 text-sm bg-white dark:bg-zinc-800 focus:outline-none focus:ring-2 focus:ring-[#c9a847]/40">
                </label>
            @endforeach
        </div>
        @foreach(array_keys($group) as $column)
            @error('need.counts.'.$column)<p class="{{ $err }}">{{ $message }}</p>@enderror
        @endforeach
    </div>
    @endforeach

    {{-- الملاحظات --}}
    <div>
        @include('livewire.offices.field-visits.section-head', ['title' => __('home.nd_notes').' ('.__('home.nd_optional').')'])
        <textarea rows="4" wire:model="need.notes" class="{{ $inp }}"></textarea>
        @error('need.notes')<p class="{{ $err }}">{{ $message }}</p>@enderror
    </div>
</div>
