{{-- تاب «احتياجات المقر» في صفحة المقر (2026-12-14، «زي الزيارة الميدانية بالظبط»): استبيان المقر الواحد كما وصل
     من الرابط أو عُدِّل من داخل النظام — للقراءة، والتعديل خطوةٌ في فورم المقر. $officeNeed (أو null) · $canEditNeed --}}
@php($editUrl = route('offices.edit', ['office' => $office->id, 'step' => \App\Livewire\Offices\Create::STEP_OFFICE_NEEDS]))

@if($officeNeed)
    @php($need = $officeNeed)
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-zinc-50 dark:bg-zinc-800/60 px-4 py-3">
        <div class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
            <span><span class="text-zinc-400">{{ __('home.nd_reported_on') }}:</span> <b class="text-zinc-800 dark:text-zinc-100" dir="ltr">{{ $need->reported_on->format('Y-m-d') }}</b></span>
            <span><span class="text-zinc-400">{{ __('home.nd_name') }}:</span> <b class="text-zinc-800 dark:text-zinc-100">{{ $need->requester_name }}</b></span>
            {{-- الاستبيان واحد وآخر تعديل يكتب فوق السابق — فيُقال مِن أين جاء آخر تعديل ومَن كتبه --}}
            <span class="text-zinc-400">{{ __('home.fv_last_update') }}:
                <b class="text-zinc-600 dark:text-zinc-300">{{ $need->updated_via === 'app'
                    ? __('home.fv_via_app', ['name' => $need->updatedBy?->name ?? '—'])
                    : __('home.fv_via_link') }}</b>
                · <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($need->updated_at) }}</span> {{ \App\Support\LocalTime::time($need->updated_at) }}
            </span>
        </div>
        @if($canEditNeed)
            <a href="{{ $editUrl }}" wire:navigate
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 text-sm font-medium transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                {{ __('home.nd_edit_need') }}
            </a>
        @endif
    </div>

    @include('livewire.offices.needs.body')
@else
    <div class="py-8 text-center space-y-3">
        <p class="text-zinc-500 dark:text-zinc-400">{{ __('home.nd_not_recorded') }}</p>
        @if($canEditNeed)
            <a href="{{ $editUrl }}" wire:navigate
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 text-sm font-medium transition">+ {{ __('home.nd_add_need') }}</a>
        @endif
    </div>
@endif
