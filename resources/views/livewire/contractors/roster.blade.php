<div class="p-6 space-y-6">

    <div class="flex items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <a href="{{ route('contractors.index') }}" wire:navigate
               class="w-8 h-8 rounded-lg border border-zinc-300 dark:border-zinc-600 flex items-center justify-center text-zinc-500 hover:bg-zinc-50 dark:hover:bg-zinc-800 transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
            <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.ct_roster_title') }}</h1>
        </div>
    </div>

    <p class="text-sm text-zinc-600 dark:text-zinc-400 leading-relaxed">{{ __('home.ct_roster_intro') }}</p>

    {{-- ١) المحافظة والتنزيل --}}
    <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 shadow-sm p-6 space-y-5">
        <div class="flex items-center gap-3">
            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.ct_roster_step_download') }}</h3>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 items-end">
            <div class="flex flex-col gap-1">
                <label class="text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('home.ct_worker_governorate') }}</label>
                <select wire:model.live="governorate"
                        class="border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm w-full bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]">
                    <option value="">—</option>
                    @foreach($governorates as $gov)
                        <option value="{{ $gov->id }}">{{ $gov->name }}</option>
                    @endforeach
                </select>
                @error('governorate') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
            </div>

            <div>
                <button type="button" wire:click="download" @disabled($governorate === '')
                        class="inline-flex items-center gap-2 border border-[#c9a847] text-[#c9a847] hover:bg-[#c9a847]/10 text-sm font-medium px-4 py-2 rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                    {{ __('home.ct_roster_download') }}
                </button>
            </div>
        </div>

        <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">{{ __('home.ct_roster_download_note') }}</p>
    </div>

    {{-- ٢) الرفع --}}
    <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 shadow-sm p-6 space-y-5">
        <div class="flex items-center gap-3">
            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.ct_roster_step_upload') }}</h3>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <div class="flex flex-col gap-1">
                <label class="text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('home.ct_import_file') }}</label>
                <input type="file" wire:model="file" accept=".xlsx" @disabled($governorate === '')
                       class="border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm w-full bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 dark:file:bg-zinc-700 file:px-3 file:py-1 file:text-xs file:text-zinc-700 dark:file:text-zinc-200 disabled:opacity-50" />
                <p wire:loading wire:target="file" class="text-xs text-zinc-500">{{ __('home.ct_import_reading') }}</p>
                @error('file') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('home.ct_import_started_on') }}</label>
                <input type="date" wire:model="startedOn"
                       class="border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm w-full bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]" />
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.ct_roster_started_on_hint') }}</p>
                @error('startedOn') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
            </div>
        </div>
    </div>

    {{-- ٣) المعاينة --}}
    @if($parsed)
        <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 shadow-sm p-6 space-y-5">
            <div class="flex items-center gap-3">
                <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
                <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.ct_import_step_review') }}</h3>
            </div>

            @if($fileError)
                <div class="rounded-lg border border-red-200 dark:border-red-900/40 bg-red-50 dark:bg-red-900/20 px-4 py-3 text-sm text-red-700 dark:text-red-400">
                    {{ $fileError }}
                </div>
            @else
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 px-4 py-3">
                        <p class="text-xs text-zinc-500">{{ __('home.ct_roster_count_deleted') }}</p>
                        <p class="text-xl font-semibold text-red-600">{{ $counts['current'] }}</p>
                    </div>
                    <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 px-4 py-3">
                        <p class="text-xs text-zinc-500">{{ __('home.ct_roster_count_created') }}</p>
                        <p class="text-xl font-semibold text-green-700 dark:text-green-400">{{ $counts['file'] }}</p>
                    </div>
                    <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 px-4 py-3">
                        <p class="text-xs text-zinc-500">{{ __('home.ct_roster_count_errors') }}</p>
                        <p class="text-xl font-semibold {{ $counts['errors'] ? 'text-red-600' : 'text-zinc-800 dark:text-zinc-100' }}">{{ $counts['errors'] }}</p>
                    </div>
                    <div class="rounded-lg border px-4 py-3 {{ $counts['attendance'] ? 'border-red-300 bg-red-50 dark:bg-red-900/20' : 'border-zinc-200 dark:border-zinc-700' }}">
                        <p class="text-xs text-zinc-500">{{ __('home.ct_roster_count_attendance') }}</p>
                        <p class="text-xl font-semibold {{ $counts['attendance'] ? 'text-red-600' : 'text-zinc-800 dark:text-zinc-100' }}">{{ $counts['attendance'] }}</p>
                    </div>
                </div>

                @if($errorRows->isNotEmpty())
                    <div class="space-y-2">
                        <p class="text-sm font-medium text-red-600">{{ __('home.ct_roster_errors_title') }}</p>
                        <div class="overflow-x-auto rounded-xl border border-red-200 dark:border-red-900/40">
                            <table class="w-full text-sm text-right sm:table-fixed">
                                <thead class="bg-red-50 dark:bg-red-900/20 text-zinc-500 text-xs">
                                    <tr>
                                        <th class="px-4 py-2.5 font-medium sm:w-[10%]">{{ __('home.ct_import_line') }}</th>
                                        <th class="px-4 py-2.5 font-medium sm:w-[30%]">{{ __('home.ct_worker_name') }}</th>
                                        <th class="px-4 py-2.5 font-medium sm:w-[60%]">{{ __('home.ct_roster_error') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                                    @foreach($errorRows as $row)
                                        <tr wire:key="err-{{ $row['line'] }}">
                                            <td class="px-4 py-2 text-zinc-500">{{ $row['line'] }}</td>
                                            <td class="px-4 py-2 text-zinc-800 dark:text-zinc-100 sm:truncate" title="{{ $row['name'] }}">{{ $row['name'] ?: '—' }}</td>
                                            <td class="px-4 py-2 text-xs text-red-600">{{ implode(' · ', $row['errors']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if($offices)
                    <div class="space-y-2">
                        <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('home.ct_roster_offices_title') }}</p>
                        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700 max-h-96 overflow-y-auto">
                            <table class="w-full text-sm text-right sm:table-fixed">
                                <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 text-xs sticky top-0">
                                    <tr>
                                        <th class="px-4 py-2.5 font-medium sm:w-[64%]">{{ __('home.ct_worker_office') }}</th>
                                        <th class="px-4 py-2.5 font-medium sm:w-[18%]">{{ __('home.ct_roster_col_current') }}</th>
                                        <th class="px-4 py-2.5 font-medium sm:w-[18%]">{{ __('home.ct_roster_col_file') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                                    @foreach($offices as $i => $office)
                                        <tr wire:key="off-{{ $i }}" class="{{ $office['file'] !== $office['current'] ? 'bg-amber-50/60 dark:bg-amber-900/10' : '' }}">
                                            <td class="px-4 py-2 text-zinc-800 dark:text-zinc-100 sm:truncate" title="{{ $office['office'] }}">{{ $office['office'] }}</td>
                                            <td class="px-4 py-2 text-zinc-600 dark:text-zinc-300">{{ $office['current'] }}</td>
                                            <td class="px-4 py-2 font-medium text-zinc-800 dark:text-zinc-100">{{ $office['file'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" wire:click="confirmReplace" @disabled(! $this->canReplace())
                            class="bg-red-500 hover:bg-red-600 text-white text-sm font-medium px-5 py-2 rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed">
                        {{ __('home.ct_roster_replace') }}
                    </button>
                    @if($counts['errors'])
                        <p class="text-xs text-red-600">{{ __('home.ct_roster_fix_first') }}</p>
                    @endif
                </div>
            @endif
        </div>
    @endif

    @include('livewire.partials.delete-modal')

    {{-- keepalive: يجدد الـ snapshot والـ CSRF كل 10 دقائق --}}
    <div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" class="hidden"></div>

</div>
