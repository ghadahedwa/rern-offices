<div class="p-6 space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('offices.index') }}" wire:navigate
           class="w-8 h-8 rounded-lg border border-zinc-300 dark:border-zinc-600 flex items-center justify-center text-zinc-500 hover:bg-zinc-50 dark:hover:bg-zinc-800">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </a>
        <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.office_trash_title') }}</h1>
    </div>

    <input wire:model.live.debounce.300ms="search" type="text" placeholder="{{ __('home.office_trash_search') }}"
           class="w-full max-w-md border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]" />

    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm overflow-hidden">
        <table class="w-full text-sm sm:table-fixed">
            <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 text-xs">
                <tr>
                    <th class="text-start px-4 py-3 w-[34%]">{{ __('home.office_name') }}</th>
                    <th class="text-start px-4 py-3 w-[24%] max-sm:hidden">{{ __('home.office_trash_reason') }}</th>
                    <th class="text-start px-4 py-3 w-[18%] max-sm:hidden">{{ __('home.office_trash_deleted_at') }}</th>
                    <th class="text-start px-4 py-3 w-[24%]"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse($offices as $office)
                    <tr wire:key="trash-{{ $office->id }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('offices.show', $office->id) }}" wire:navigate class="block font-medium text-[#8a6f1c] hover:underline sm:truncate" title="{{ $office->name }}">{{ $office->name }}</a>
                            <span class="block text-xs text-zinc-400">{{ $office->governorate?->name }}
                                · {{ __('home.office_trash_media') }}: {{ $sizes[$office->id] }} MB</span>
                            <span class="sm:hidden block text-xs text-zinc-400 mt-0.5">{{ $office->delete_reason }}</span>
                        </td>
                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300 max-sm:hidden" title="{{ $office->delete_reason }}">
                            <span class="block sm:truncate">{{ $office->delete_reason ?: '—' }}</span>
                        </td>
                        <td class="px-4 py-3 text-zinc-500 max-sm:hidden">
                            <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($office->deleted_at) }}</span>
                            <span class="block text-xs">{{ $office->deletedBy?->name }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex max-sm:flex-col gap-1.5">
                                <button wire:click="restore({{ $office->id }})"
                                        class="px-3 py-1.5 rounded-md text-xs font-medium bg-[#c9a847]/15 text-[#8a6f1c] hover:bg-[#c9a847]/25 transition">
                                    {{ __('home.office_trash_restore') }}
                                </button>
                                <button wire:click="askForceDelete({{ $office->id }})"
                                        class="px-3 py-1.5 rounded-md text-xs font-medium bg-red-50 text-red-600 hover:bg-red-100 dark:bg-red-900/20 dark:text-red-400 transition">
                                    {{ __('home.office_trash_force') }}
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-10 text-center text-zinc-400">{{ __('home.office_trash_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $offices->links() }}</div>

    @include('livewire.partials.delete-modal', ['deletingPrompt' => __('home.office_trash_force_prompt')])
</div>
