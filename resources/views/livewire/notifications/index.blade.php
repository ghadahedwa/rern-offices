<div class="max-w-4xl mx-auto p-6 space-y-6">

    <div class="flex items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.nt_title') }}</h1>
        @if($unread > 0)
            <button type="button" wire:click="markAll"
                    class="px-3 py-1.5 rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 text-sm transition">
                {{ __('home.nt_mark_all') }}
            </button>
        @endif
    </div>

    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5 space-y-4">

        {{-- فلتر المقروء ثم النوع — أزرار ظاهرة (دليل التصميم: خيارات قليلة) --}}
        <div class="flex flex-wrap gap-2 text-sm">
            @foreach(['all' => __('home.nt_filter_all'), 'unread' => __('home.nt_filter_unread').' ('.$unread.')'] as $key => $label)
                <button type="button" wire:click="setRead('{{ $key }}')"
                        class="px-3 py-1.5 rounded-full border transition {{ $read === $key ? 'bg-[#c9a847] border-[#c9a847] text-white' : 'border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-50 dark:hover:bg-zinc-800' }}">
                    {{ $label }}
                </button>
            @endforeach
            <span class="w-px bg-zinc-200 dark:bg-zinc-700 mx-1"></span>
            @foreach(['' => __('home.nt_filter_all')] + collect(\App\Livewire\Notifications\Index::TYPES)->mapWithKeys(fn ($t) => [$t => __('home.nt_type_'.$t)])->all() as $key => $label)
                <button type="button" wire:click="setType('{{ $key }}')"
                        class="px-3 py-1.5 rounded-full border transition {{ $type === $key ? 'bg-[#c9a847] border-[#c9a847] text-white' : 'border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-50 dark:hover:bg-zinc-800' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse($lines as $line)
                <button type="button" wire:key="nt-{{ $line['id'] }}" wire:click="open({{ $line['id'] }})"
                        class="w-full py-3 px-2 flex items-start gap-3 text-start hover:bg-zinc-50 dark:hover:bg-zinc-800 transition {{ $line['read'] ? 'opacity-60' : 'bg-[#fdf9ec] dark:bg-[#c9a847]/10' }}">
                    <span class="mt-1.5 w-2.5 h-2.5 rounded-full shrink-0 {{ $line['read'] ? 'border border-zinc-300' : $line['dot'] }}"></span>
                    <span class="flex-1 min-w-0">
                        <span class="block text-sm {{ $line['read'] ? 'text-zinc-700 dark:text-zinc-300' : 'font-medium text-zinc-800 dark:text-zinc-100' }}">{{ $line['title'] }}</span>
                        @if($line['sub'])
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400 truncate">{{ $line['sub'] }}</span>
                        @endif
                        {{-- الوقت على الموبايل سطرٌ تحت المقر — عموداً بجانبه يأخذ نصف العرض فيكسر العنوان --}}
                        <span class="sm:hidden block text-xs text-zinc-400 mt-0.5"><span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::stamp($line['at']) }}</span></span>
                    </span>
                    <span class="max-sm:hidden text-xs text-zinc-400 shrink-0">
                        <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::stamp($line['at']) }}</span>
                    </span>
                </button>
            @empty
                <p class="py-10 text-center text-sm text-zinc-400">{{ __('home.nt_page_empty') }}</p>
            @endforelse
        </div>

        {{ $page->links() }}
    </div>

    {{-- keepalive: يجدد الـ snapshot والـ CSRF كل 10 دقائق --}}
    <div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" class="hidden"></div>
</div>
