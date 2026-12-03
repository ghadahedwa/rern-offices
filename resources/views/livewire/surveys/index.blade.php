<div class="p-6 space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.sv_title') }}</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-1">{{ __('home.sv_subtitle') }}</p>
        </div>
        @if($manager)
        <a href="{{ route('surveys.create') }}" wire:navigate
           class="inline-flex items-center gap-2 bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-medium px-4 py-2 rounded-lg transition shrink-0">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
            </svg>
            {{ __('home.sv_add') }}
        </a>
        @endif
    </div>

    <input wire:model.live.debounce.300ms="search" type="text"
           placeholder="{{ __('home.sv_search') }}"
           class="w-full max-w-sm border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]" />

    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm overflow-hidden">
        <table class="w-full sm:table-fixed text-sm text-right max-sm:[&_td]:px-1.5 max-sm:[&_th]:px-1.5">
            <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs">
                <tr>
                    <th class="w-[34%] px-4 py-3 font-medium">{{ __('home.sv_col_survey') }}</th>
                    <th class="w-[11%] px-4 py-3 font-medium max-sm:hidden">{{ __('home.sv_col_status') }}</th>
                    <th class="w-[9%] px-4 py-3 font-medium max-sm:hidden">{{ __('home.sv_col_questions') }}</th>
                    <th class="w-[9%] px-4 py-3 font-medium max-sm:hidden">{{ __('home.sv_col_responses') }}</th>
                    <th class="w-[12%] px-4 py-3 font-medium max-sm:hidden">{{ __('home.sv_col_last_response') }}</th>
                    <th class="w-[25%] px-4 py-3 font-medium">{{ __('home.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                @forelse($surveys as $survey)
                    @php($last = $survey->responses_max_created_at ? \Illuminate\Support\Carbon::parse($survey->responses_max_created_at) : null)
                    <tr wire:key="sv-{{ $survey->id }}" class="{{ $survey->isClosed() ? 'bg-zinc-50 dark:bg-zinc-800/60' : 'hover:bg-zinc-50 dark:hover:bg-zinc-800' }} transition">
                        <td class="px-4 py-3">
                            <div class="font-medium sm:truncate {{ $survey->isClosed() ? 'text-zinc-500 dark:text-zinc-400' : 'text-zinc-800 dark:text-zinc-100' }}" title="{{ $survey->title }}">{{ $survey->title }}</div>
                            <div class="text-xs text-zinc-400 mt-0.5">
                                {{ __('home.sv_audience_'.$survey->audience) }} · {{ __('home.sv_dedupe_'.$survey->dedupe) }}
                                {{-- على الموبايل: الحالة والعدد سطرٌ تحت الاسم --}}
                                <span class="sm:hidden">· {{ __('home.sv_status_'.$survey->status) }} · {{ __('home.sv_responses_n', ['n' => $survey->responses_count]) }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 max-sm:hidden">
                            <span class="text-xs px-2 py-0.5 rounded-full font-medium {{ match ($survey->status) {
                                'published' => 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
                                'closed'    => 'bg-zinc-300 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-300',
                                default     => 'bg-zinc-200 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300',
                            } }}">{{ __('home.sv_status_'.$survey->status) }}</span>
                        </td>
                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300 max-sm:hidden">{{ $survey->questions_count }}</td>
                        <td class="px-4 py-3 font-medium text-zinc-700 dark:text-zinc-200 max-sm:hidden">{{ $survey->isDraft() ? '—' : $survey->responses_count }}</td>
                        <td class="px-4 py-3 text-zinc-500 max-sm:hidden"><span dir="ltr">{{ $last ? \App\Support\LocalTime::date($last) : '—' }}</span></td>
                        <td class="px-4 py-3">
                            <div class="flex max-sm:flex-col max-sm:items-stretch items-center gap-1.5 flex-wrap">
                                @if($survey->canViewResponses(auth()->user()))
                                    <a href="{{ route('surveys.responses', $survey) }}" wire:navigate
                                       class="text-center text-xs px-2.5 py-1 rounded-full bg-[#c9a847]/15 text-[#8a6f1f] hover:bg-[#c9a847]/25 dark:text-[#e0c56a] transition">
                                        {{ __('home.sv_responses_btn') }}
                                    </a>
                                @endif
                                @if($manager)
                                <a href="{{ route('surveys.edit', $survey) }}" wire:navigate
                                   class="text-center text-xs px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 hover:bg-blue-100 dark:bg-blue-900/30 dark:text-blue-300 transition">
                                    {{ $survey->isDraft() ? __('home.edit') : __('home.sv_open') }}
                                </a>
                                @endif
                                @if(! $manager)
                                @elseif(! $survey->isDraft())
                                    <button type="button" wire:click="duplicate({{ $survey->id }})"
                                            class="text-xs px-2.5 py-1 rounded-full bg-zinc-200 text-zinc-700 hover:bg-zinc-300 dark:bg-zinc-700 dark:text-zinc-200 transition">
                                        {{ __('home.sv_new_copy') }}
                                    </button>
                                @else
                                    <button type="button" wire:click="askDelete({{ $survey->id }})"
                                            class="text-xs px-2.5 py-1 rounded-full bg-red-50 text-red-700 hover:bg-red-100 dark:bg-red-900/30 dark:text-red-300 transition">
                                        {{ __('home.delete') }}
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-zinc-400">
                            {{ $search !== '' ? __('home.sv_no_match') : __('home.sv_empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $surveys->links() }}</div>

    @include('livewire.partials.delete-modal')

</div>
