@props(['office' => null, 'unknown' => '—'])
{{-- اسم المقر في شاشات النتائج: المحذوف حذفاً ناعماً بشارة حمراء، وما حُذف قبل الأرشفة (بلا صفّ) برمادية --}}
@if($office)
    {{ $office->name }}
    @if($office->trashed())
        @php $badgeCls = 'inline-block align-middle ms-1 px-1.5 py-0.5 rounded text-[11px] font-medium bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400'; @endphp
        @if(auth()->user()?->hasRole('super-admin'))
            <a href="{{ route('offices.show', $office->id) }}" wire:navigate class="{{ $badgeCls }} hover:bg-red-200"
               title="{{ $office->deleted_at ? \App\Support\LocalTime::date($office->deleted_at) : '' }}">{{ __('home.fr_deleted_office') }}</a>
        @else
            <span class="{{ $badgeCls }}" title="{{ $office->deleted_at ? \App\Support\LocalTime::date($office->deleted_at) : '' }}">{{ __('home.fr_deleted_office') }}</span>
        @endif
    @endif
@elseif($unknown === 'archived')
    <span class="inline-block px-1.5 py-0.5 rounded text-[11px] font-medium bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">{{ __('home.fr_deleted_office_archived') }}</span>
@else
    {{ $unknown }}
@endif
