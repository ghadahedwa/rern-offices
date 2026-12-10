{{-- شارة حالة الرأي (زرّ يفتح سجل إجراءاته). الألوان للحالة لا للإجراء: جديد كهرماني · قيد الإجراء أزرق · منتهٍ أخضر --}}
@php
    $isOpen = $openKey === $row->kind.':'.$row->id;
    $tone = match ($row->action_status) {
        'in_progress' => 'bg-sky-100 dark:bg-sky-900/40 text-sky-700 dark:text-sky-300',
        'done'        => 'bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300',
        default       => 'bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300',
    };
@endphp
<button type="button" wire:click="toggleRow('{{ $row->kind }}', {{ $row->id }})" aria-expanded="{{ $isOpen ? 'true' : 'false' }}"
        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium whitespace-nowrap {{ $tone }}">
    {{ __('home.fr_status_'.$row->action_status) }}
    <svg class="w-3 h-3 transition {{ $isOpen ? 'rotate-180' : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
</button>
