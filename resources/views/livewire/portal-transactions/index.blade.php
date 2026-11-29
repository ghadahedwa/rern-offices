<div class="p-6 space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.pt_title') }}</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-1">{{ __('home.pt_subtitle', ['total' => $total, 'visible' => $visible]) }}</p>
        </div>
        <a href="{{ route('portal-transactions.create') }}" wire:navigate
           class="inline-flex items-center gap-2 bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-medium px-4 py-2 rounded-lg transition shrink-0">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
            </svg>
            {{ __('home.pt_add') }}
        </a>
    </div>

    <input wire:model.live.debounce.300ms="search" type="text"
           placeholder="{{ __('home.pt_search') }}"
           class="w-full max-w-sm border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]" />

    {{-- Table --}}
    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm overflow-hidden">
        <table class="w-full sm:table-fixed text-sm text-right max-sm:[&_td]:px-1.5 max-sm:[&_th]:px-1.5">
            <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs">
                <tr>
                    <th class="w-[8%] px-4 py-3 font-medium max-sm:hidden">{{ __('home.pt_number') }}</th>
                    <th class="w-[42%] px-4 py-3 font-medium">{{ __('home.pt_name') }}</th>
                    <th class="w-[22%] px-4 py-3 font-medium max-sm:hidden">{{ __('home.pt_branches') }}</th>
                    <th class="w-[12%] px-4 py-3 font-medium max-sm:hidden">{{ __('home.pt_for_citizen') }}</th>
                    <th class="w-[16%] px-4 py-3 font-medium">{{ __('home.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                @forelse($transactions as $transaction)
                    <tr wire:key="pt-{{ $transaction->id }}" class="{{ $transaction->is_visible ? 'hover:bg-zinc-50 dark:hover:bg-zinc-800' : 'bg-zinc-50 dark:bg-zinc-800/60' }} transition">
                        <td class="px-4 py-3 text-zinc-400 max-sm:hidden">{{ $transaction->displayNumber() ?: '—' }}</td>
                        <td class="px-4 py-3">
                            <div class="font-medium sm:truncate {{ $transaction->is_visible ? 'text-zinc-800 dark:text-zinc-100' : 'text-zinc-500 dark:text-zinc-400' }}" title="{{ $transaction->name }}">
                                {{ $transaction->name }}
                            </div>
                            {{-- على الموبايل: الرقم والفروع والظهور سطرٌ تحت الاسم --}}
                            <div class="sm:hidden text-xs text-zinc-400 mt-0.5">
                                @if($transaction->number !== null){{ $transaction->displayNumber() }} · @endif{{ $transaction->branches }}
                                @unless($transaction->is_visible) · {{ __('home.pt_hidden') }} @endunless
                            </div>
                        </td>
                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300 truncate max-sm:hidden" title="{{ $transaction->branches }}">{{ $transaction->branches }}</td>
                        <td class="px-4 py-3 max-sm:hidden">
                            @if($transaction->is_visible)
                                <span class="text-xs px-2 py-0.5 rounded-full bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400">{{ __('home.pt_visible') }}</span>
                            @else
                                <span class="text-xs px-2 py-0.5 rounded-full bg-zinc-200 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300">{{ __('home.pt_hidden') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex max-sm:flex-col max-sm:items-stretch items-center gap-1.5">
                                <a href="{{ route('portal-transactions.edit', $transaction) }}" wire:navigate
                                   class="text-center text-xs px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 hover:bg-blue-100 dark:bg-blue-900/30 dark:text-blue-300 transition">
                                    {{ __('home.edit') }}
                                </a>
                                <button type="button" wire:click="askDelete({{ $transaction->id }})"
                                        class="text-xs px-2.5 py-1 rounded-full bg-red-50 text-red-700 hover:bg-red-100 dark:bg-red-900/30 dark:text-red-300 transition">
                                    {{ __('home.delete') }}
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-zinc-400">
                            {{ $search !== '' ? __('home.pt_no_match') : __('home.pt_empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $transactions->links() }}</div>

    <div class="rounded-lg border border-[#c9a847]/40 bg-[#c9a847]/[0.06] px-3.5 py-3 max-w-3xl">
        <p class="text-xs leading-relaxed text-zinc-600 dark:text-zinc-300">{{ __('home.pt_super_admin_note') }}</p>
    </div>

    @include('livewire.partials.delete-modal')

</div>
