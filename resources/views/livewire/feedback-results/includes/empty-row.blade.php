{{-- صفّ الجدول الفاضي — يفرّق بين «لا بيانات أصلاً» و«الفلتر لم يطابق» (دليل التصميم: السبب وزرّ يحلّه).
     $colspan · $empty (نص الشاشة حين لا فلتر) --}}
<tr>
    <td colspan="{{ $colspan }}" class="px-4 py-10 text-center">
        @if($this->isNarrowed())
            <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('home.fr_no_matches_filters') }}</p>
            <button type="button" wire:click="clearNarrowing"
                    class="mt-3 inline-flex items-center gap-1.5 text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700 transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                {{ __('home.fr_clear_filters') }}
            </button>
        @else
            <p class="text-zinc-400">{{ $empty }}</p>
        @endif
    </td>
</tr>
