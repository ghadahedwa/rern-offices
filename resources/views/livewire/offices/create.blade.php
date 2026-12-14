<div class="p-6 max-w-4xl mx-auto space-y-6" data-form-recovery>

    {{-- Header --}}
    <div class="flex items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <a href="{{ \App\Support\ListReturnUrl::back('offices.index') }}" wire:navigate
               class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-zinc-300 dark:border-zinc-600 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-700 transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">
                {{ $isEditing ? __('home.edit_office') : __('home.add_office') }}
            </h1>
        </div>

        @if($office_id)
        <div class="flex items-center gap-2">
            @if($canView)
            <a href="{{ route('offices.show', $office_id) }}" wire:navigate
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-[#c9a847] text-[#c9a847] hover:bg-[#c9a847]/10 text-sm font-medium transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                </svg>
                {{ __('home.view_office') }}
            </a>
            @endif
            <a href="{{ route('offices.statistics', $office_id) }}" wire:navigate
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-[#c9a847] text-[#c9a847] hover:bg-[#c9a847]/10 text-sm font-medium transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                {{ __('home.office_statistics') }}
            </a>
        </div>
        @endif
    </div>

    {{-- اسم المقر ثابتاً أعلى الشاشة أثناء التنقّل بين الخطوات والتمرير فيها —
         يُقرأ من المحفوظ لا من خانة الاسم، فلا يتغيّر مع الكتابة قبل الحفظ --}}
    @if($savedOffice)
    <div class="sticky top-0 z-30 flex items-center gap-2 rounded-xl border border-[#c9a847]/40 bg-white dark:bg-zinc-900 shadow-sm px-4 py-2.5">
        <div class="w-1 h-5 bg-[#c9a847] rounded-full shrink-0"></div>
        <span class="text-sm font-semibold text-zinc-800 dark:text-zinc-100 truncate" title="{{ $savedOffice->name }}">{{ $savedOffice->name }}</span>
        <span class="text-xs text-zinc-500 dark:text-zinc-400 shrink-0">
            {{ $savedOffice->governorate->name ?? '—' }}
            @if($savedOffice->officeType) &mdash; {{ $savedOffice->officeType->name }} @endif
        </span>
    </div>
    @endif

    {{-- Step Progress --}}
    <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 shadow-sm p-6">
        <div class="flex items-center justify-between">
            {{-- $steps من المكوّن: رقم الخطوة الثابت => عنوانها، والظاهر يتبع الصلاحيات.
                 الرقم المعروض في الدائرة ترتيبها الظاهر لا رقمها الثابت. --}}
            @foreach ($steps as $num => $label)
                <div class="flex items-center {{ !$loop->last ? 'flex-1' : '' }}">
                    <div class="flex flex-col items-center gap-1">
                        @if($office_id && $num !== $step)
                        <button type="button" wire:click="goToStep({{ $num }})"
                                class="w-9 h-9 rounded-full flex items-center justify-center text-sm font-bold transition-all cursor-pointer
                                    {{ $step > $num ? 'bg-[#c9a847] text-white hover:bg-[#b8962e]' : 'bg-zinc-200 dark:bg-zinc-700 text-zinc-500 hover:bg-zinc-300 dark:hover:bg-zinc-600' }}">
                            @if ($step > $num)
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                            @else
                                {{ $loop->iteration }}
                            @endif
                        </button>
                        @else
                        <div class="w-9 h-9 rounded-full flex items-center justify-center text-sm font-bold transition-all
                                {{ $step === $num ? 'bg-[#c9a847] text-white ring-4 ring-[#c9a847]/20' : 'bg-zinc-200 dark:bg-zinc-700 text-zinc-500 opacity-50' }}">
                            @if ($step > $num)
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                            @else
                                {{ $loop->iteration }}
                            @endif
                        </div>
                        @endif
                        <span class="text-xs font-medium hidden sm:block {{ $step === $num ? 'text-[#c9a847]' : 'text-zinc-400' }}">
                            {{ $label }}
                        </span>
                    </div>
                    @if (!$loop->last)
                        <div class="flex-1 h-0.5 mx-3 {{ $step > $num ? 'bg-[#c9a847]' : 'bg-zinc-200 dark:bg-zinc-700' }}"></div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- Step Content --}}
    <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 shadow-sm p-6">
        @php
            $inp = 'w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]';
            $lbl = 'block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1';
            $err = 'text-red-500 text-xs mt-1';
        @endphp

        {{-- ⚠️ مفتاحٌ لكل خطوة: بدونه يُعيد Livewire استعمال منسدلات الخطوة السابقة في مواضعها
             فتحمل قيمتها إلى حقلٍ آخر («نظام العمل» = قيمة «منظم الدور» على السيرفر 2026-10-25) --}}
        @if ($step === 1)
            <div wire:key="office-step-1">
                @include('livewire.offices.includes.create-step1')
            </div>
        @elseif ($step === 2)
            <div wire:key="office-step-2">
                @include('livewire.offices.includes.create-step2')
            </div>
        @elseif ($step === \App\Livewire\Offices\Create::STEP_MEDIA)
            <div wire:key="office-step-media">
                @include('livewire.offices.includes.create-step4')
            </div>
        @elseif ($step === \App\Livewire\Offices\Create::STEP_FIELD_VISIT)
            <div wire:key="office-step-field-visit">
                @include('livewire.offices.includes.create-step-field-visit')
            </div>
        @elseif ($step === \App\Livewire\Offices\Create::STEP_OFFICE_NEEDS)
            <div wire:key="office-step-office-needs">
                @include('livewire.offices.includes.create-step-office-needs')
            </div>
        @endif
    </div>

    {{-- Navigation Buttons --}}
    <div class="flex items-center justify-between">
        <div>
            @if ($step > 1)
                <button wire:click="prevStep" type="button"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg border border-zinc-300 dark:border-zinc-600 text-zinc-700 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700 text-sm font-medium transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                    </svg>
{{ __('home.save_and_previous') }}  
                </button>
            @endif
        </div>

        <div class="flex items-center gap-3">
            @if ($step === 1)
                <button wire:click="saveAndExit" type="button"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg border border-[#c9a847] text-[#c9a847] hover:bg-[#c9a847]/10 text-sm font-medium transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    {{ __('home.save_and_exit') }}
                </button>
            @endif
            @if ($step !== array_key_last($steps))
                <button wire:click="nextStep" type="button"
                        class="inline-flex items-center gap-2 bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-medium px-5 py-2.5 rounded-lg transition">
                    {{ __('home.next_step') }}
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </button>
            @else
                <button wire:click="save" type="button"
                        class="inline-flex items-center gap-2 bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-medium px-5 py-2.5 rounded-lg transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    {{ __('home.save_office_btn') }}
                </button>
            @endif
        </div>
    </div>

    {{-- keepalive: يجدد الـ snapshot والـ CSRF كل 10 دقائق --}}
    <div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" class="hidden"></div>

</div>
