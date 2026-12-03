<div class="p-6 space-y-6 max-w-4xl">

    <div>
        <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.sv_mine_title') }}</h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-1">{{ __('home.sv_mine_subtitle') }}</p>
    </div>

    @forelse($surveys as $survey)
        @php
            $done    = $mine->get($survey->id);
            $count   = (int) ($done->total ?? 0);
            $locked  = $count > 0 && $survey->dedupe === 'device';   // ردٌّ واحد لكل مستخدم — لا إرسال ثانٍ
            $lastAt  = $done?->last_at ? \Illuminate\Support\Carbon::parse($done->last_at) : null;
        @endphp
        <div wire:key="mine-{{ $survey->id }}"
             class="rounded-xl border bg-white dark:bg-zinc-900 shadow-sm p-5 flex flex-col sm:flex-row sm:items-center gap-4
                    {{ $count > 0 ? 'border-zinc-200 dark:border-zinc-700' : 'border-[#c9a847]/60' }}">
            <div class="flex-1 min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-semibold text-zinc-800 dark:text-zinc-100">{{ $survey->title }}</h2>
                    @if($count === 0)
                        <span class="text-xs px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400">{{ __('home.sv_mine_pending') }}</span>
                    @else
                        <span class="text-xs px-2 py-0.5 rounded-full bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400">
                            ✓ {{ $survey->dedupe === 'office' ? __('home.sv_mine_done_offices', ['n' => $count]) : __('home.sv_mine_done') }}
                        </span>
                    @endif
                </div>
                @if($survey->intro)
                    <p class="text-sm text-zinc-500 dark:text-zinc-400 line-clamp-2">{{ $survey->intro }}</p>
                @endif
                <p class="text-xs text-zinc-400">
                    {{ __('home.sv_dedupe_'.$survey->dedupe) }}
                    @if($lastAt) · {{ __('home.sv_mine_last') }} <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($lastAt) }}</span>@endif
                </p>
            </div>
            <div class="shrink-0">
                @if($locked)
                    <span class="inline-block text-sm px-4 py-2 rounded-lg bg-zinc-100 text-zinc-500 dark:bg-zinc-800">{{ __('home.sv_mine_sent') }}</span>
                @else
                    <a href="{{ route('surveys.fill', $survey) }}"
                       class="inline-block text-sm font-semibold px-4 py-2 rounded-lg transition
                              {{ $count === 0 ? 'bg-[#c9a847] hover:bg-[#b8962e] text-white' : 'border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10' }}">
                        {{ $count === 0 ? __('home.sv_mine_fill') : ($survey->dedupe === 'office' ? __('home.sv_mine_fill_office') : __('home.sv_mine_fill_again')) }}
                    </a>
                @endif
            </div>
        </div>
    @empty
        <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-4 py-10 text-center text-sm text-zinc-400">
            {{ __('home.sv_mine_empty') }}
        </div>
    @endforelse
</div>
