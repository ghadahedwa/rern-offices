{{-- كارت رابط بوابة المقرات — بنمط كارت رابط الاستبيان (بلا صورة QR: زرّ تنزيلها لمن يطبعه) --}}
<div>
    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5 space-y-4">
        <div class="flex flex-col sm:flex-row gap-5 sm:items-center">
            <div class="flex-1 min-w-0 space-y-2">
                <div class="flex items-center gap-2">
                    <span class="font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.op_link_title') }}</span>
                    @if($active)
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400">{{ __('home.fv_link_open') }}</span>
                    @else
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400">{{ __('home.fv_link_closed_badge') }}</span>
                    @endif
                </div>
                <div x-data="{ copied: false }" class="flex items-center gap-2 max-w-full">
                    <code dir="ltr" class="block truncate text-xs sm:text-sm bg-zinc-50 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-md px-2.5 py-1.5 text-zinc-700 dark:text-zinc-200">{{ $url }}</code>
                    <button type="button" @click="navigator.clipboard.writeText(@js($url)); copied = true; setTimeout(() => copied = false, 1500)"
                            class="shrink-0 text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition">
                        <span x-show="! copied">{{ __('home.fv_copy') }}</span><span x-show="copied" style="display:none">{{ __('home.fv_copied') }}</span>
                    </button>
                </div>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.op_link_hint') }}</p>
            </div>

            <div class="flex sm:flex-col gap-2 flex-wrap">
                <button type="button" wire:click="downloadQr"
                        class="text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition">{{ __('home.fv_download_qr') }}</button>
                <button type="button" wire:click="togglePortal"
                        class="text-xs px-3 py-1.5 rounded-md border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition">{{ $active ? __('home.op_stop_portal') : __('home.op_open_portal') }}</button>
                <button type="button" wire:click="$set('confirmRegenerate', true)"
                        class="text-xs px-3 py-1.5 rounded-md border border-red-300 dark:border-red-800 text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition">{{ __('home.fv_regenerate') }}</button>
            </div>
        </div>

        {{-- الاستبيانات داخل البوابة — كل كارت يتبع لينكه الأصلي --}}
        <div class="border-t border-zinc-100 dark:border-zinc-800 pt-4">
            <p class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 mb-2">{{ __('home.op_surveys_head') }}</p>
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-lg">
                @foreach($surveys as $key => $surveyActive)
                    <div wire:key="op-survey-{{ $key }}" class="flex flex-wrap items-center gap-x-3 gap-y-1.5 px-3 py-2.5 {{ $surveyActive ? '' : 'bg-zinc-50 dark:bg-zinc-800/40' }}">
                        <span class="w-2.5 h-2.5 rounded-full {{ $surveyActive ? 'bg-green-500' : 'bg-red-500' }}"></span>
                        <span class="font-semibold text-sm text-zinc-800 dark:text-zinc-100">{{ __('home.op_survey_'.str_replace('-', '_', $key)) }}</span>
                        @if($surveyActive)
                            <span class="rounded-full px-2 py-0.5 text-xs bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400">{{ __('home.op_survey_shown') }}</span>
                        @else
                            <span class="rounded-full px-2 py-0.5 text-xs bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400">{{ __('home.op_survey_hidden') }}</span>
                        @endif
                        <button type="button" wire:click="toggleSurvey('{{ $key }}')"
                                class="ms-auto text-xs px-3 py-1.5 rounded-md border transition {{ $surveyActive
                                    ? 'border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800'
                                    : 'border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10' }}">{{ $surveyActive ? __('home.fv_stop_link') : __('home.op_restart_link') }}</button>
                    </div>
                @endforeach
            </div>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-2">{{ __('home.op_surveys_hint') }}</p>
        </div>
    </div>

    {{-- تأكيد تغيير رابط البوابة --}}
    <div x-show="$wire.confirmRegenerate" @click.self="$wire.confirmRegenerate = false" style="display:none"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
        <div class="w-full max-w-md rounded-2xl bg-white dark:bg-zinc-900 border-2 border-red-500 p-5 space-y-4">
            <h3 class="font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.fv_regenerate') }}</h3>
            <p class="text-sm text-zinc-600 dark:text-zinc-300 leading-relaxed">{{ __('home.op_regenerate_warning') }}</p>
            <div class="flex gap-3">
                <button type="button" wire:click="regeneratePortal" class="flex-1 bg-red-500 hover:bg-red-600 text-white text-sm font-medium py-2.5 rounded-lg transition">{{ __('home.fv_regenerate_confirm') }}</button>
                <button type="button" @click="$wire.confirmRegenerate = false" class="flex-1 border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 text-sm font-medium py-2.5 rounded-lg hover:bg-zinc-50 dark:hover:bg-zinc-800 transition">{{ __('home.cancel') }}</button>
            </div>
        </div>
    </div>
</div>
