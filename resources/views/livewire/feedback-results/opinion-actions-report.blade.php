<div class="p-6 space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <a href="{{ route('feedback-results.opinions') }}" wire:navigate
               class="w-8 h-8 rounded-lg border border-zinc-300 dark:border-zinc-600 flex items-center justify-center text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-700 transition">
                <svg class="w-4 h-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.fr_ar_title') }}</h1>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('home.fr_ar_hint') }}</p>
            </div>
        </div>
    </div>

    @include('livewire.feedback-results.includes.filters')

    {{-- فلتر النوع: منسدلة اختيارٍ متعدد (واحد أو أكثر، وبلا اختيارٍ = كل الأنواع) — الأنواع ثمانية فلا بحث --}}
    @php
        $pickedCount = count($selected);
        $typeCaption = match (true) {
            $pickedCount === 0 => __('home.fr_ar_all_types'),
            $pickedCount === 1 => \App\Support\FeedbackResults\OpinionsQuery::tabLabel($selected[0]),
            default            => __('home.fr_ar_types_count', ['count' => $pickedCount]),
        };
    @endphp
    <div class="flex flex-wrap items-end gap-3">
        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
            <label class="block text-xs font-medium text-zinc-500 dark:text-zinc-400 mb-1">{{ __('home.fr_ar_types_filter') }}</label>
            <button type="button" @click="open = ! open"
                    class="inline-flex items-center justify-between gap-2 min-w-56 border rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 transition
                        {{ $pickedCount ? 'border-[#c9a847] text-[#b8962e]' : 'border-zinc-300 dark:border-zinc-600 text-zinc-700 dark:text-zinc-200' }}">
                <span class="truncate">{{ $typeCaption }}</span>
                <svg class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
            </button>

            <div x-show="open" style="display: none"
                 class="absolute z-20 mt-1 w-72 sm:w-[30rem] max-w-[90vw] rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-lg p-2 space-y-1.5">
                @if($pickedCount)
                    <button type="button" wire:click="clearTypes" class="text-xs px-2 text-zinc-500 dark:text-zinc-400 hover:text-[#c9a847] hover:underline">{{ __('home.fr_ar_clear_types') }}</button>
                @endif
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-x-2 gap-y-0.5">
                    @foreach($summary as $tab => $r)
                        <label wire:key="ar-type-{{ $tab }}" class="flex items-center gap-2 text-xs px-2 py-1.5 rounded-md cursor-pointer hover:bg-[#c9a847]/10 transition">
                            <input type="checkbox" wire:model.live="types" value="{{ $tab }}"
                                   class="rounded border-zinc-300 text-[#c9a847] focus:ring-[#c9a847]/40 shrink-0">
                            <span class="text-zinc-700 dark:text-zinc-200 truncate">{{ \App\Support\FeedbackResults\OpinionsQuery::tabLabel($tab) }}
                                <span class="text-zinc-400">({{ $r['in_progress'] + $r['done'] }})</span></span>
                        </label>
                    @endforeach
                </div>
            </div>
        </div>

        @if($this->showsOfficeFilters())
        {{-- منتقي مقرات متعدد بلا ارتباطٍ بالمحافظة: البحث من السيرفر ولا تُحمَّل قائمةٌ قبل الكتابة --}}
        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
            <label class="block text-xs font-medium text-zinc-500 dark:text-zinc-400 mb-1">{{ __('home.fr_ar_offices_filter') }}</label>
            <button type="button" @click="open = ! open"
                    class="inline-flex items-center justify-between gap-2 min-w-56 border rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 transition
                        {{ $pickedOffices->isNotEmpty() ? 'border-[#c9a847] text-[#b8962e]' : 'border-zinc-300 dark:border-zinc-600 text-zinc-700 dark:text-zinc-200' }}">
                <span class="truncate">{{ $pickedOffices->isEmpty() ? __('home.fr_ar_all_offices') : ($pickedOffices->count() === 1 ? $pickedOffices->first()->name : __('home.fr_ar_offices_count', ['count' => $pickedOffices->count()])) }}</span>
                <svg class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
            </button>

            <div x-show="open" style="display: none"
                 class="absolute z-20 mt-1 w-72 sm:w-[26rem] max-w-[90vw] rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-lg p-2 space-y-1.5">
                <input type="text" wire:model.live.debounce.300ms="pickerSearch" placeholder="{{ __('home.fr_ar_offices_search') }}"
                       class="w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]">
                @if($pickedOffices->isNotEmpty())
                    <button type="button" wire:click="clearOffices" class="text-xs px-2 text-zinc-500 dark:text-zinc-400 hover:text-[#c9a847] hover:underline">{{ __('home.fr_ar_clear_types') }}</button>
                @endif
                <div class="max-h-64 overflow-y-auto space-y-0.5">
                    @forelse($pickerResults as $o)
                        <button type="button" wire:key="ar-pick-{{ $o->id }}" wire:click="toggleOffice({{ $o->id }})"
                                class="w-full text-start text-xs px-2 py-1.5 rounded-md hover:bg-[#c9a847]/10 transition">
                            <span class="text-zinc-700 dark:text-zinc-200">{{ $o->name }}{{ $o->trashed() ? ' ('.__('home.fr_deleted_office').')' : '' }}</span>
                            <span class="text-zinc-400"> — {{ $o->governorate?->name }}</span>
                        </button>
                    @empty
                        <p class="text-xs text-zinc-400 px-2 py-2">{{ trim($pickerSearch) === '' ? __('home.fr_ar_offices_type_hint') : __('home.fr_ar_offices_none') }}</p>
                    @endforelse
                </div>
            </div>
        </div>
        @endif
    </div>

    @if($pickedOffices->isNotEmpty())
        <div class="flex flex-wrap gap-1.5">
            @foreach($pickedOffices as $o)
                <span wire:key="ar-chip-{{ $o->id }}" class="inline-flex items-center gap-1 rounded-full bg-[#c9a847]/15 text-[#8a6d1a] dark:text-[#e0c46a] text-xs px-2.5 py-1">
                    {{ $o->name }} <span class="text-zinc-400">— {{ $o->governorate?->name }}</span>
                    <button type="button" wire:click="toggleOffice({{ $o->id }})" class="hover:text-red-600" aria-label="×">✕</button>
                </span>
            @endforeach
        </div>
    @endif
    {{-- فلتر الإجراء: مَن كتبه وتاريخه (غير تاريخ الرأي) — يضيّق القائمة والملفّين لا أرقام الملخص --}}
    @php($ctl = 'w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]')
    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-4">
        <div class="flex items-center justify-between gap-3 mb-2">
            <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('home.fr_ar_action_filter') }}</span>
            @if($actionBy !== '' || $actionFrom !== '' || $actionTo !== '')
                <button type="button" wire:click="resetActionFilters" class="text-xs text-zinc-500 dark:text-zinc-400 hover:text-[#c9a847] hover:underline">{{ __('home.fr_ar_clear_types') }}</button>
            @endif
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block text-xs text-zinc-500 dark:text-zinc-400 mb-1">{{ __('home.fr_ar_action_by') }}</label>
                <select wire:model.live="actionBy" class="{{ $ctl }} {{ $actionBy !== '' ? 'border-[#c9a847]' : '' }}">
                    <option value="">{{ __('home.fr_ar_any_writer') }}</option>
                    @foreach($writers as $writer)
                        <option value="{{ $writer->id }}">{{ $writer->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-zinc-500 dark:text-zinc-400 mb-1">{{ __('home.fr_ar_action_from') }}</label>
                <input type="date" wire:model.live="actionFrom" class="{{ $ctl }}">
            </div>
            <div>
                <label class="block text-xs text-zinc-500 dark:text-zinc-400 mb-1">{{ __('home.fr_ar_action_to') }}</label>
                <input type="date" wire:model.live="actionTo" class="{{ $ctl }}">
            </div>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-3">
        @include('livewire.feedback-results.includes.export-bar')
    </div>

    {{-- الملخص: لكل تاب آراؤه بحالتها ونسبة المنتهي (الجديد كهرماني · قيد الإجراء أزرق · المنتهي أخضر) --}}
    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm">
        <table class="w-full text-sm text-right">
            <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs">
                <tr>
                    <th class="px-3 py-3 font-medium">{{ __('home.fr_type') }}</th>
                    <th class="px-3 py-3 font-medium text-center">{{ __('home.fr_status_new') }}</th>
                    <th class="px-3 py-3 font-medium text-center">{{ __('home.fr_status_in_progress') }}</th>
                    <th class="px-3 py-3 font-medium text-center">{{ __('home.fr_status_done') }}</th>
                    <th class="px-3 py-3 font-medium text-center">{{ __('home.fr_ar_total') }}</th>
                    <th class="px-3 py-3 font-medium text-center">{{ __('home.fr_ar_done_rate') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach($shown as $tab => $r)
                    <tr wire:key="ar-sum-{{ $tab }}" class="{{ in_array($tab, $selected, true) ? 'bg-[#c9a847]/5' : '' }}">
                        <td class="px-3 py-2.5">
                            <button type="button" wire:click="toggleType('{{ $tab }}')" class="font-medium text-zinc-700 dark:text-zinc-200 hover:text-[#c9a847] transition">
                                {{ \App\Support\FeedbackResults\OpinionsQuery::tabLabel($tab) }}
                            </button>
                        </td>
                        <td class="px-3 py-2.5 text-center {{ $r['new'] ? 'text-amber-600 font-semibold' : 'text-zinc-300 dark:text-zinc-600' }}">{{ $r['new'] ?? '—' }}</td>
                        <td class="px-3 py-2.5 text-center {{ $r['in_progress'] ? 'text-blue-600 font-semibold' : 'text-zinc-300 dark:text-zinc-600' }}">{{ $r['in_progress'] ?? '—' }}</td>
                        <td class="px-3 py-2.5 text-center {{ $r['done'] ? 'text-green-600 font-semibold' : 'text-zinc-300 dark:text-zinc-600' }}">{{ $r['done'] ?? '—' }}</td>
                        <td class="px-3 py-2.5 text-center text-zinc-700 dark:text-zinc-200">{{ $r['total'] }}</td>
                        <td class="px-3 py-2.5 text-center text-zinc-700 dark:text-zinc-200">{{ $r['rate'] !== null ? $r['rate'].'%' : '—' }}</td>
                    </tr>
                @endforeach
                <tr class="bg-zinc-50 dark:bg-zinc-800 font-semibold">
                    <td class="px-3 py-2.5">{{ __('home.fr_ar_total') }}</td>
                    @foreach(['new', 'in_progress', 'done'] as $statusKey)
                        <td class="px-3 py-2.5 text-center">{{ collect($shown)->isNotEmpty() && collect($shown)->every(fn ($r) => $r[$statusKey] === null) ? '—' : $totals[$statusKey] }}</td>
                    @endforeach
                    <td class="px-3 py-2.5 text-center">{{ $totals['total'] }}</td>
                    <td class="px-3 py-2.5 text-center">{{ $totals['rate'] !== null ? $totals['rate'].'%' : '—' }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    {{-- نصوص الإجراءات: مجموعة لكل نوع، وفيها «منتهٍ» ثم «قيد الإجراء» --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400">{{ __('home.fr_actions_log') }}</h2>
        <div class="flex rounded-lg border border-zinc-300 dark:border-zinc-600 overflow-hidden text-sm" role="group">
            @foreach(['' => __('home.fr_identity_all'), 'in_progress' => __('home.fr_status_in_progress'), 'done' => __('home.fr_status_done')] as $key => $label)
                <button type="button" wire:click="$set('status', '{{ $key }}')"
                        class="px-3 py-2 font-medium transition {{ $loop->first ? '' : 'border-r border-zinc-300 dark:border-zinc-600' }}
                            {{ $status === $key ? 'bg-[#c9a847] text-white' : 'bg-white dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    <div class="space-y-8">
        @forelse($groups as $groupTab => $sections)
            <section wire:key="ar-group-{{ $groupTab }}" class="space-y-4">
                <h3 class="flex items-center gap-2 text-base font-semibold text-zinc-700 dark:text-zinc-200">
                    <span class="w-1 h-5 bg-[#c9a847] rounded-full"></span>
                    {{ \App\Support\FeedbackResults\OpinionsQuery::tabLabel($groupTab) }}
                </h3>

                @foreach($sections as $statusKey => $section)
                    <div wire:key="ar-section-{{ $section['key'] }}" class="space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <span class="inline-flex items-center gap-1.5 text-sm font-semibold {{ $statusKey === 'done' ? 'text-green-700' : 'text-blue-700' }}">
                                {{ __('home.fr_status_'.$statusKey) }}
                                <span class="text-xs font-normal text-zinc-400">({{ $section['count'] }})</span>
                            </span>
                            @if($section['more'])
                                <button type="button" wire:click="toggleExpanded('{{ $section['key'] }}')" class="text-xs font-medium text-[#c9a847] hover:underline">
                                    {{ $section['expanded'] ? __('home.fr_ar_show_less') : __('home.fr_ar_show_all', ['count' => $section['count']]) }}
                                </button>
                            @endif
                        </div>
                        @foreach($section['rows'] as $row)
                            @include('livewire.feedback-results.includes.action-card', ['row' => $row])
                        @endforeach
                    </div>
                @endforeach
            </section>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 p-8 text-center text-sm text-zinc-500">{{ __('home.fr_ar_none') }}</div>
        @endforelse
    </div>
    {{-- keepalive --}}
    <div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" class="hidden"></div>
</div>
