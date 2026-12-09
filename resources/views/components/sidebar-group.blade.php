{{-- مجموعة قائمة جانبية قابلة للطيّ — نفس شكل مجموعات «إدارة النظام» والمقرات (زرّ أيقونة + عنوان + سهم يدور، وبنودها بالخط الصغير نفسه).
     $open = مفتوحة أول ما تُرسم. ⚠️ البنود داخلها `flux:sidebar.item` كالمجموعات الأخرى. --}}
@props(['label', 'icon' => 'folder', 'open' => true])

<div x-data="{ open: {{ $open ? 'true' : 'false' }} }" data-sidebar-group>
    <button type="button" @click="open = !open"
        class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
        <flux:icon :icon="$icon" class="w-5 h-5 text-gray-400 shrink-0" />
        <span class="ml-2">{{ $label }}</span>
        <svg class="ml-auto w-4 h-4 transition-transform" :class="{ 'rotate-180': open }" viewBox="0 0 20 20">
            <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
        </svg>
    </button>
    <div x-show="open" x-transition class="ml-6 mt-1 space-y-1 overflow-hidden [&_[data-content]]:text-xs! [&_[data-content]]:min-w-0">
        {{ $slot }}
    </div>
</div>
