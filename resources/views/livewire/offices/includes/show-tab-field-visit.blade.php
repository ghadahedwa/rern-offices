{{-- تاب «الزيارة الميدانية» في صفحة المقر (طلب م. محمد عبده 2026-12-02): زيارة المقر الواحدة كما وصلت من الرابط
     أو عُدِّلت من داخل النظام — للقراءة، والتعديل خطوةٌ في فورم المقر. $fieldVisit (أو null) · $canEditVisit --}}
@php($editUrl = route('offices.edit', ['office' => $office->id, 'step' => \App\Livewire\Offices\Create::STEP_FIELD_VISIT]))

@if($fieldVisit)
    @php($visit = $fieldVisit)
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-zinc-50 dark:bg-zinc-800/60 px-4 py-3">
        <div class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
            <span><span class="text-zinc-400">{{ __('home.fv_visited_on') }}:</span> <b class="text-zinc-800 dark:text-zinc-100" dir="ltr">{{ $visit->visited_on->format('Y-m-d') }}</b></span>
            <span><span class="text-zinc-400">{{ __('home.fv_visitor') }}:</span> <b class="text-zinc-800 dark:text-zinc-100">{{ $visit->visitor_name }}</b></span>
            {{-- الزيارة واحدة وآخر تقرير يكتب فوق السابق — فيُقال مِن أين جاء آخر تعديل ومَن كتبه --}}
            <span class="text-zinc-400">{{ __('home.fv_last_update') }}:
                <b class="text-zinc-600 dark:text-zinc-300">{{ $visit->updated_via === 'app'
                    ? __('home.fv_via_app', ['name' => $visit->updatedBy?->name ?? '—'])
                    : __('home.fv_via_link') }}</b>
                · <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($visit->updated_at) }}</span> {{ \App\Support\LocalTime::time($visit->updated_at) }}
            </span>
        </div>
        @if($canEditVisit)
            <a href="{{ $editUrl }}" wire:navigate
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 text-sm font-medium transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                {{ __('home.fv_edit_visit') }}
            </a>
        @endif
    </div>

    @include('livewire.offices.field-visits.body')
@else
    <div class="py-8 text-center space-y-3">
        <p class="text-zinc-500 dark:text-zinc-400">{{ __('home.fv_not_visited') }}</p>
        @if($canEditVisit)
            <a href="{{ $editUrl }}" wire:navigate
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 text-sm font-medium transition">+ {{ __('home.fv_add_visit') }}</a>
        @endif
    </div>
@endif
