@php
    $inp = 'border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm w-full bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]';
    $lbl = 'text-sm font-medium text-zinc-700 dark:text-zinc-300';
@endphp

<div class="p-6 max-w-3xl mx-auto space-y-6">

    <div class="flex items-center gap-4">
        <a href="{{ route('portal-transactions.index') }}" wire:navigate
           class="w-8 h-8 rounded-lg border border-zinc-300 dark:border-zinc-600 flex items-center justify-center text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition"
           title="{{ __('home.back') }}">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
            </svg>
        </a>
        <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">
            {{ $portalTransaction?->exists ? __('home.pt_edit') : __('home.pt_add') }}
        </h1>
    </div>

    <form wire:submit="save" class="space-y-6">
        <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 shadow-sm p-6 space-y-5">

            <div class="grid grid-cols-[90px_1fr] sm:grid-cols-[110px_1fr] gap-4">
                <div class="flex flex-col gap-1">
                    <label class="{{ $lbl }}">{{ __('home.pt_number') }}</label>
                    <input type="text" wire:model="number" inputmode="numeric" autocomplete="off" class="{{ $inp }}" />
                    @error('number') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-col gap-1">
                    <label class="{{ $lbl }}">{{ __('home.pt_name') }} <span class="text-red-500">*</span></label>
                    <input type="text" wire:model="name" autocomplete="off" class="{{ $inp }}" />
                    @error('name') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex flex-col gap-1">
                <label class="{{ $lbl }}">{{ __('home.pt_service') }} <span class="text-zinc-400 font-normal">{{ __('home.pt_service_hint') }}</span></label>
                <textarea wire:model="service" rows="2" class="{{ $inp }} leading-7"></textarea>
                @error('service') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-col gap-1">
                <label class="{{ $lbl }}">{{ __('home.pt_documents') }} <span class="text-red-500">*</span></label>
                <textarea wire:model="documents" rows="7" class="{{ $inp }} leading-7"></textarea>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.pt_paste_hint') }}</p>
                @error('documents') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-col gap-1">
                <label class="{{ $lbl }}">{{ __('home.pt_notes') }} <span class="text-zinc-400 font-normal">{{ __('home.pt_optional') }}</span></label>
                <textarea wire:model="notes" rows="4" class="{{ $inp }} leading-7"></textarea>
                @error('notes') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-col gap-1">
                <label class="{{ $lbl }}">{{ __('home.pt_branches_full') }} <span class="text-red-500">*</span></label>
                <input type="text" wire:model="branches" autocomplete="off" placeholder="{{ __('home.pt_branches_placeholder') }}" class="{{ $inp }}" />
                @error('branches') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
            </div>

            <label class="flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300 cursor-pointer">
                <input type="checkbox" wire:model="is_visible" class="mt-0.5 w-4 h-4 accent-[#c9a847]">
                <span>
                    {{ __('home.pt_visible_label') }}
                    <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.pt_visible_hint') }}</span>
                </span>
            </label>
        </div>

        <div class="flex items-center gap-2">
            <button type="submit"
                    class="bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-medium px-5 py-2 rounded-lg transition">
                {{ __('home.save') }}
            </button>
            <a href="{{ route('portal-transactions.index') }}" wire:navigate
               class="bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-sm font-medium px-5 py-2 rounded-lg transition">
                {{ __('home.cancel') }}
            </a>
        </div>
    </form>

    {{-- keepalive: يجدد الـ snapshot والـ CSRF كل 10 دقائق --}}
    <div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" class="hidden"></div>
</div>
