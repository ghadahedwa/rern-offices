@php
    $card = 'rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5';
    $inp  = 'border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]/40';
    $chip = 'text-xs px-3 py-2 rounded-lg border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:border-[#c9a847] hover:text-[#b8962e] transition';
    $fmt  = fn ($v) => $v === null ? '—' : $v;
    $catColor = ['dissatisfied' => 'bg-red-500', 'neutral' => 'bg-zinc-400', 'satisfied' => 'bg-[#c9a847]', 'very_satisfied' => 'bg-emerald-500'];
@endphp

<div class="p-6 space-y-6">

    {{-- Header --}}
    <div class="flex items-center gap-4">
        <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.fr_sat_title') }}</h1>
    </div>

    {{-- الفلاتر المشتركة: المحافظة والمقر والفترة (بلا فلتر هوية) --}}
    @include('livewire.feedback-results.includes.filters')

    {{-- ١) المنهجية — أربعة أسطر --}}
    <div class="{{ $card }}">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.fr_sat_sec_method') }}</h3>
        </div>
        <dl class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-3 text-sm">
            <div><dt class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('home.fr_sat_m_scale') }}</dt><dd class="text-zinc-800 dark:text-zinc-100">{{ __('home.fr_sat_m_scale_v') }}</dd></div>
            <div><dt class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('home.fr_sat_m_period') }}</dt><dd class="text-zinc-800 dark:text-zinc-100">{{ $from || $to ? ($from ?? '…').' → '.($to ?? '…') : __('home.fr_sat_m_all') }}</dd></div>
            <div><dt class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('home.fr_sat_m_who') }}</dt><dd class="text-zinc-800 dark:text-zinc-100">{{ __('home.fr_sat_m_who_v') }}</dd></div>
            <div><dt class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('home.fr_sat_m_n') }}</dt><dd class="text-zinc-800 dark:text-zinc-100 font-semibold">{{ number_format($n) }}</dd></div>
        </dl>
        <p class="mt-4 text-xs text-zinc-500 dark:text-zinc-400 border-t border-zinc-100 dark:border-zinc-800 pt-3">{{ __('home.fr_sat_definition') }}</p>
    </div>

    @if($n === 0)
        <div class="{{ $card }}">
            <p class="text-sm text-zinc-400 py-6 text-center">{{ __('home.fr_no_data') }}</p>
        </div>
    @else

    @if($small)
        <div class="rounded-xl border border-amber-300 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-700 px-4 py-3 text-sm text-amber-800 dark:text-amber-200">
            {{ __('home.fr_sat_small', ['min' => $minCell, 'n' => $n]) }}
        </div>
    @endif

    {{-- ٢) النتيجة — لا يُنشر المتوسط وحده: الثلاثة معاً وبجانب كلٍّ (ن = …) --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="{{ $card }}">
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mb-1">{{ __('home.fr_sat_k_pct') }}</p>
            <p class="text-3xl font-semibold text-zinc-800 dark:text-zinc-100">{{ $fmt($satisfiedPct) }}<span class="text-lg">%</span></p>
            <p class="text-xs text-zinc-400 mt-1">{{ __('home.fr_sat_count_of', ['count' => $satisfiedN, 'n' => $n]) }}</p>
        </div>
        <div class="{{ $card }}">
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mb-1">{{ __('home.fr_sat_k_index') }}</p>
            <p class="text-3xl font-semibold text-zinc-800 dark:text-zinc-100">{{ $fmt($index) }}</p>
            <p class="text-xs text-zinc-400 mt-1">{{ __('home.fr_sat_n', ['n' => $n]) }}</p>
        </div>
        <div class="{{ $card }}">
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mb-1">{{ __('home.fr_sat_k_mean') }}</p>
            <p class="text-3xl font-semibold text-zinc-800 dark:text-zinc-100">{{ $fmt($mean) }}</p>
            <p class="text-xs text-zinc-400 mt-1">{{ __('home.fr_sat_n', ['n' => $n]) }}</p>
        </div>
    </div>

    {{-- ٣) التوزيع: الفئات الأربع فوق عشرة أعمدة بالنسب --}}
    <div class="{{ $card }}">
        <div class="flex items-center gap-3 mb-5">
            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.fr_sat_sec_dist') }}</h3>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
            @foreach($categories as $key => $cat)
                <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 p-3">
                    <div class="flex items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                        <span class="w-2.5 h-2.5 rounded-full {{ $catColor[$key] }}"></span>
                        {{ $cat['label'] }} <span dir="ltr" class="inline-block">({{ $cat['from'] === $cat['to'] ? $cat['from'] : $cat['from'].'–'.$cat['to'] }})</span>
                    </div>
                    <p class="text-xl font-semibold text-zinc-800 dark:text-zinc-100 mt-1">{{ $fmt($cat['pct']) }}%</p>
                    <p class="text-xs text-zinc-400">{{ number_format($cat['count']) }}</p>
                </div>
            @endforeach
        </div>

        @php($peak = max(1, max(array_map(fn ($d) => $d['pct'] ?? 0, $distribution))))
        <div class="grid grid-cols-5 sm:grid-cols-10 gap-2 items-end">
            @foreach($distribution as $score => $d)
                @php($key = \App\Models\FeedbackSatisfaction::categoryOf($score))
                <div class="flex flex-col items-center gap-1" title="{{ \App\Models\FeedbackSatisfaction::LABELS[$score] }}">
                    <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $fmt($d['pct']) }}%</span>
                    <div class="w-full h-28 flex items-end">
                        <div class="w-full rounded-t {{ $catColor[$key] }}" style="height: {{ max(2, round(($d['pct'] ?? 0) / $peak * 100)) }}%"></div>
                    </div>
                    <span class="text-sm font-semibold text-zinc-700 dark:text-zinc-200">{{ $score }}</span>
                    <span class="text-[11px] text-zinc-400">{{ number_format($d['count']) }}</span>
                </div>
            @endforeach
        </div>
    </div>

    {{-- ٤) المقارنة الشهرية — الشهر بأقل من الحد باهت --}}
    <div class="{{ $card }}">
        <div class="flex items-center gap-3 mb-5">
            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.fr_sat_sec_monthly') }}</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-start">
                <thead>
                    <tr class="text-xs text-zinc-500 dark:text-zinc-400 border-b border-zinc-200 dark:border-zinc-700">
                        <th class="py-2 text-start font-medium">{{ __('home.fr_sat_c_month') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('home.fr_sat_c_n') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('home.fr_sat_k_pct') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('home.fr_sat_k_index') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('home.fr_sat_k_mean') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($monthly as $m)
                        <tr class="border-b border-zinc-100 dark:border-zinc-800 {{ $m['small'] ? 'opacity-50' : '' }}" @if($m['small']) title="{{ __('home.fr_sat_small_row', ['min' => $minCell]) }}" @endif>
                            <td class="py-2" dir="ltr" style="text-align:start">{{ $m['month'] }}</td>
                            <td class="py-2">{{ number_format($m['n']) }}</td>
                            <td class="py-2">{{ $fmt($m['satisfiedPct']) }}%</td>
                            <td class="py-2">{{ $fmt($m['index']) }}</td>
                            <td class="py-2">{{ $fmt($m['mean']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs text-zinc-400">{{ __('home.fr_sat_small_note', ['min' => $minCell]) }}</p>
    </div>

    {{-- ٥) التفصيل بالمحافظة — العيّنة الصغيرة باهتة وبعد الكافية --}}
    @if(count($governorates) > 0 && ! $this->governorate_id)
    <div class="{{ $card }}">
        <div class="flex items-center gap-3 mb-5">
            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.fr_sat_sec_gov') }}</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-start">
                <thead>
                    <tr class="text-xs text-zinc-500 dark:text-zinc-400 border-b border-zinc-200 dark:border-zinc-700">
                        <th class="py-2 text-start font-medium">{{ __('home.fr_governorate') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('home.fr_sat_c_n') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('home.fr_sat_k_pct') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('home.fr_sat_k_index') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('home.fr_sat_k_mean') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($governorates as $g)
                        <tr wire:key="sat-gov-{{ $g['id'] }}" class="border-b border-zinc-100 dark:border-zinc-800 {{ $g['small'] ? 'opacity-50' : '' }}" @if($g['small']) title="{{ __('home.fr_sat_small_row', ['min' => $minCell]) }}" @endif>
                            <td class="py-2 font-medium text-zinc-800 dark:text-zinc-100">{{ $g['name'] }}</td>
                            <td class="py-2">{{ number_format($g['n']) }}</td>
                            <td class="py-2">{{ $fmt($g['satisfiedPct']) }}%</td>
                            <td class="py-2">{{ $fmt($g['index']) }}</td>
                            <td class="py-2">{{ $fmt($g['mean']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs text-zinc-400">{{ __('home.fr_sat_small_note', ['min' => $minCell]) }}</p>
    </div>
    @endif

    {{-- ٥-ب) المقرات: أعلى عشرة وأدنى عشرة بين الكافية العيّنة، والباقي عدّاد --}}
    @if($offices['total'] > 0)
    <div class="{{ $card }}">
        <div class="flex items-center gap-3 mb-5">
            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.fr_sat_sec_office') }}</h3>
        </div>

        @if($offices['top'] === [])
            <p class="text-sm text-zinc-400 py-2">{{ __('home.fr_sat_office_none', ['min' => $minCell]) }}</p>
        @else
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                @foreach(['top' => 'fr_sat_office_top', 'bottom' => 'fr_sat_office_bottom'] as $key => $title)
                    @continue($offices[$key] === [])
                    <div>
                        <h4 class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mb-2">{{ __('home.'.$title) }}</h4>
                        <table class="w-full text-sm text-start">
                            <tbody>
                                @foreach($offices[$key] as $o)
                                    <tr wire:key="sat-off-{{ $key }}-{{ $o['id'] }}" class="border-b border-zinc-100 dark:border-zinc-800">
                                        <td class="py-2">
                                            <span class="block font-medium text-zinc-800 dark:text-zinc-100">{{ $o['name'] }}</span>
                                            <span class="block text-xs text-zinc-400">{{ $o['governorate'] }} · {{ __('home.fr_sat_n', ['n' => number_format($o['n'])]) }}</span>
                                        </td>
                                        <td class="py-2 text-end whitespace-nowrap">
                                            <span class="block font-semibold text-zinc-800 dark:text-zinc-100">{{ $fmt($o['index']) }}</span>
                                            <span class="block text-xs text-zinc-400">{{ $fmt($o['satisfiedPct']) }}%</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
            </div>
        @endif

        @if($offices['insufficient'] > 0)
            <p class="mt-4 text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.fr_sat_office_insufficient', ['count' => $offices['insufficient'], 'min' => $minCell]) }}</p>
        @endif
    </div>
    @endif

    {{-- ٦) جودة البيانات --}}
    <div class="{{ $card }}">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.fr_sat_sec_quality') }}</h3>
        </div>
        <dl class="grid grid-cols-1 md:grid-cols-3 gap-x-8 gap-y-3 text-sm">
            <div><dt class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('home.fr_sat_q_dup') }}</dt><dd class="text-zinc-800 dark:text-zinc-100">{{ number_format($duplicates) }}</dd></div>
            <div><dt class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('home.fr_sat_q_other') }}</dt><dd class="text-zinc-800 dark:text-zinc-100">{{ number_format($rejectedOther) }}</dd></div>
            <div><dt class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('home.fr_sat_q_scale') }}</dt><dd class="text-zinc-800 dark:text-zinc-100">{{ __('home.fr_sat_q_scale_v') }}</dd></div>
        </dl>
    </div>

    @endif

    {{-- ٧) قائمة التقييمات: بحث + سلة المحذوفات + تصدير، وحذف جماعي إلى سلة (feedback.delete) --}}
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
                <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.fr_sat_sec_rows') }}</h3>
                <span class="text-sm text-zinc-500 dark:text-zinc-400">{{ $rows->total() }}</span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <div class="max-w-sm flex-1 min-w-50">
                <input wire:model.live.debounce.300ms="search" type="text"
                       placeholder="{{ __('home.fr_sat_search') }}"
                       class="w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]" />
            </div>
            @include('livewire.feedback-results.includes.trash-toggle')
            @include('livewire.feedback-results.includes.export-bar')
        </div>

        @if($this->viewingTrash())
            <p class="text-xs text-zinc-500 dark:text-zinc-400 border-r-2 border-[#c9a847] pr-3">{{ __('home.fr_trash_note') }}</p>
        @endif

        {{-- ⚠️ سطران مضمَّنان لا كتلة: Blade يقرن أول توجيه مضمَّن في الملف بأول إغلاقٍ لكتلة فيبتلع ما بينهما (ولا تكتب أسماء التوجيهين في التعليق) --}}
        @php($pageIds = $rows->pluck('id')->all())
        @php($rowColumns = ($this->canDelete() ? 1 : 0) + 5)
        @include('livewire.feedback-results.includes.bulk-bar', ['pageIds' => $pageIds, 'total' => $rows->total()])

        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm">
            <table class="w-full sm:min-w-140 sm:table-fixed text-sm text-right max-sm:[&_th]:px-1.5 max-sm:[&_td]:px-1.5">
                <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs uppercase">
                    <tr>
                        @include('livewire.feedback-results.includes.bulk-th', ['pageIds' => $pageIds])
                        @include('livewire.partials.sortable-th', [
                            'column' => 'created_at', 'label' => __('home.fr_date'), 'thClass' => 'w-[14%] max-sm:hidden',
                        ])
                        <th class="px-3 py-3 font-medium sm:w-[30%]">{{ __('home.fr_office') }}</th>
                        @include('livewire.partials.sortable-th', [
                            'column' => 'score', 'label' => __('home.fr_sat_c_score'), 'thClass' => 'w-[16%]',
                        ])
                        <th class="px-3 py-3 font-medium w-[24%] max-sm:hidden">{{ __('home.fr_sat_c_label') }}</th>
                        <th class="px-3 py-3 font-medium w-[16%] max-sm:hidden">{{ __('home.fr_phone') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                    @forelse($rows as $row)
                        @php($cat = \App\Models\FeedbackSatisfaction::categoryOf($row->score))
                        <tr wire:key="sat-row-{{ $row->id }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-800 transition">
                            @include('livewire.feedback-results.includes.bulk-td', ['rowId' => $row->id])
                            <td class="px-3 py-3 text-zinc-600 dark:text-zinc-300 whitespace-nowrap max-sm:hidden">
                                {{ \App\Support\LocalTime::date($row->created_at) }}
                                <span class="block text-xs text-zinc-400">{{ \App\Support\LocalTime::time($row->created_at) }}</span>
                            </td>
                            <td class="px-3 py-3">
                                <span class="block font-medium text-zinc-800 dark:text-zinc-100 sm:truncate" title="{{ $row->office?->name }}">
                                    <x-office-name :office="$row->office" :unknown="$row->office_id ? 'archived' : '—'" />
                                </span>
                                <span class="block text-xs text-zinc-400 sm:truncate">{{ $row->governorate?->name ?? '—' }}</span>
                                <div class="sm:hidden mt-1 text-xs text-zinc-500 dark:text-zinc-400"><span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($row->created_at) }}</span> {{ \App\Support\LocalTime::time($row->created_at) }} · {{ $row->phone ?? '—' }}</div>
                            </td>
                            <td class="px-3 py-3">
                                <span class="inline-flex items-center gap-2 font-semibold text-zinc-800 dark:text-zinc-100">
                                    <span class="w-2.5 h-2.5 rounded-full {{ $catColor[$cat] }}"></span>{{ $row->score }}
                                </span>
                            </td>
                            <td class="px-3 py-3 text-zinc-600 dark:text-zinc-300 max-sm:hidden">{{ \App\Models\FeedbackSatisfaction::LABELS[$row->score] ?? '' }}</td>
                            <td class="px-3 py-3 text-zinc-600 dark:text-zinc-300 max-sm:hidden" dir="ltr" style="text-align:right">{{ $row->phone ?? '—' }}</td>
                        </tr>
                    @empty
                        @include('livewire.feedback-results.includes.empty-row', ['colspan' => $rowColumns, 'empty' => __('home.fr_sat_no_rows')])
                    @endforelse
                </tbody>
            </table>
        </div>

        <div>{{ $rows->links() }}</div>
    </div>

    @include('livewire.partials.delete-modal')

    {{-- ٨) الحدود --}}
    <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">{{ __('home.fr_sat_limits') }}</p>

</div>
