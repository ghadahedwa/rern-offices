{{-- إجابة بندٍ بلون معناها (FieldVisit::tone) — $visit · $column --}}
@php($tone = \App\Models\FieldVisit::tone($column, $visit->{$column}))
<span @class([
    // يلتفّ ولا يمتدّ: «ملائمة لاستقبال المواطنين» في عمود الجدول الضيّق كانت تغطي العمود المجاور
    'inline-block rounded-2xl px-2.5 py-0.5 text-xs font-semibold leading-relaxed',
    'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' => $tone === 'ok',
    'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400' => $tone === 'warn',
    'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400' => $tone === 'bad',
    'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' => $tone === '',
])>{{ $visit->choiceLabel($column) }}</span>
