<div wire:poll.120s class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false"
     data-unread="{{ $unread }}"
     x-init="
        const el = $el;
        const sync = () => {
            const n = parseInt(el.dataset.unread || '0', 10);
            const base = document.title.replace(/^\(\d+\)\s*/, '');
            document.title = n > 0 ? '(' + n + ') ' + base : base;
            // رقمٌ على أيقونة التطبيق المثبَّت (كمبيوتر · آيفون) — أندرويد لا يدعمه ويضع نقطةً بنفسه
            if ('setAppBadge' in navigator) {
                (n > 0 ? navigator.setAppBadge(n) : navigator.clearAppBadge()).catch(() => {});
            }
        };
        sync();
        new MutationObserver(sync).observe(el, { attributes: true, attributeFilter: ['data-unread'] });
     ">

    <button type="button" @click="open = !open" data-bell
            class="relative flex items-center justify-center w-9 h-9 rounded-lg hover:bg-black/10 transition"
            title="{{ $unread > 0 ? __('home.nt_bell_title', ['count' => $unread]) : __('home.nt_title') }}">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/>
        </svg>
        @if($muted)
            <span class="absolute bottom-1 end-1 w-2 h-2 rounded-full bg-zinc-300 ring-1 ring-[#c9a847]" title="{{ __('home.nt_muted_badge') }}"></span>
        @endif
        @if($unread > 0)
            <span class="absolute -top-0.5 -end-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold grid place-items-center">
                {{ $unread > 99 ? '99+' : $unread }}
            </span>
        @endif
    </button>

    <div x-show="open" x-transition.opacity style="display: none" data-bell-panel
         class="fixed inset-x-2 top-14 z-50 sm:absolute sm:inset-x-auto sm:top-full sm:mt-2 sm:end-0 sm:w-[26rem] rounded-xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 shadow-xl text-start">

        <div class="px-4 py-3 border-b border-zinc-100 dark:border-zinc-800 flex items-center justify-between gap-2">
            <span class="font-semibold text-zinc-700 dark:text-zinc-200">{{ __('home.nt_title') }}</span>
            @if($unread > 0)
                <button type="button" wire:click="markAll" class="text-xs text-[#b8962e] hover:underline">{{ __('home.nt_mark_all') }}</button>
            @endif
        </div>

        @if($muted)
            <div class="px-4 py-2 text-xs bg-zinc-50 dark:bg-zinc-800 text-zinc-500 border-b border-zinc-100 dark:border-zinc-800">{{ __('home.nt_muted_note') }}</div>
        @endif

        <div class="flex text-sm border-b border-zinc-100 dark:border-zinc-800">
            @foreach(['unread' => __('home.nt_tab_unread', ['count' => $unread]), 'all' => __('home.nt_tab_all')] as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')"
                        class="px-4 py-2 border-b-2 transition {{ $tab === $key ? 'border-[#c9a847] text-[#b8962e] font-medium' : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <div class="max-h-[60vh] overflow-y-auto">
            @forelse($lines as $line)
                <button type="button" wire:key="bell-{{ $line['ids'][0] }}" wire:click="open('{{ implode(',', $line['ids']) }}')"
                        class="w-full flex gap-3 px-4 py-3 text-start border-b border-zinc-100 dark:border-zinc-800 hover:bg-zinc-50 dark:hover:bg-zinc-800
                               {{ $line['read'] ? 'opacity-60' : 'bg-[#fdf9ec] dark:bg-[#c9a847]/10' }}">
                    <span class="mt-1.5 w-2.5 h-2.5 rounded-full shrink-0 {{ $line['read'] ? 'border border-zinc-300' : $line['dot'] }}"></span>
                    <span class="min-w-0">
                        <span class="block text-sm {{ $line['read'] ? 'text-zinc-700 dark:text-zinc-300' : 'font-medium text-zinc-800 dark:text-zinc-100' }}">{{ $line['title'] }}</span>
                        @if($line['sub'])
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400 truncate">{{ $line['sub'] }}</span>
                        @endif
                        <span class="block text-xs text-zinc-400">{{ $line['at']->diffForHumans() }}</span>
                    </span>
                </button>
            @empty
                <p class="px-4 py-8 text-center text-sm text-zinc-400">
                    {{ $tab === 'unread' ? __('home.nt_empty_unread') : __('home.nt_empty') }}
                </p>
            @endforelse
        </div>

        {{-- 📱 إشعارات الموبايل لهذا الجهاز — الحالة في المتصفح (resources/js/push-toggle.js)، فـwire:ignore يحميها من تحديث الجرس --}}
        @if($pushKey)
            <div wire:ignore x-data="pushToggle" data-push-toggle
                 data-key="{{ $pushKey }}" data-registered="{{ $pushRegistered ? '1' : '0' }}" data-csrf="{{ csrf_token() }}"
                 data-subscribe="{{ route('push.subscribe') }}" data-unsubscribe="{{ route('push.unsubscribe') }}"
                 x-show="state !== 'unsupported'" style="display: none"
                 class="px-4 py-3 border-t border-zinc-100 dark:border-zinc-800 text-xs">
                <div class="flex items-center justify-between gap-3">
                    <span class="flex items-center gap-2 text-zinc-600 dark:text-zinc-300">
                        <span class="w-2 h-2 rounded-full shrink-0" :class="state === 'on' ? 'bg-emerald-500' : 'bg-zinc-300'"></span>
                        <span x-text="state === 'on' ? @js(__('home.nt_push_state_on')) : @js(__('home.nt_push_state_off'))"></span>
                    </span>
                    <button type="button" x-show="state === 'off'" @click="enable()" :disabled="busy"
                            class="shrink-0 px-3 py-1.5 rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 disabled:opacity-50">
                        {{ __('home.nt_push_enable') }}
                    </button>
                    <button type="button" x-show="state === 'on'" @click="disable()" :disabled="busy"
                            class="shrink-0 px-3 py-1.5 rounded-lg bg-zinc-200 dark:bg-zinc-700 text-zinc-700 dark:text-zinc-200 hover:bg-zinc-300 disabled:opacity-50">
                        {{ __('home.nt_push_disable') }}
                    </button>
                </div>
                <p x-show="state === 'off' || state === 'on'" class="mt-1.5 text-zinc-400">{{ __('home.nt_push_hint') }}</p>
                <p x-show="state === 'denied'" class="mt-1.5 text-amber-700 dark:text-amber-400">{{ __('home.nt_push_denied') }}</p>
                <p x-show="state === 'ios'" class="mt-1.5 text-sky-700 dark:text-sky-400">{{ __('home.nt_push_ios') }}</p>
                <p x-show="failed" class="mt-1.5 text-red-600">{{ __('home.nt_push_failed') }}</p>
            </div>
        @endif

        <div class="px-4 py-2.5 flex items-center justify-between gap-3 border-t border-zinc-100 dark:border-zinc-800">
            <a href="{{ route('notifications.index') }}" wire:navigate @click="open = false" class="text-sm text-[#b8962e] hover:underline">{{ __('home.nt_see_all') }}</a>
            <button type="button" wire:click="toggleMute" class="text-xs text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300">
                {{ $muted ? __('home.nt_unmute') : __('home.nt_mute') }}
            </button>
        </div>
    </div>
</div>
