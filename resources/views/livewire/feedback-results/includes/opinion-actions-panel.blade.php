{{-- سجل الإجراءات (قراءة لكل من يرى الرأي) + نموذج الإضافة لمن يملك feedback.actions --}}
@php $history = \App\Support\FeedbackResults\OpinionActions::historyOf($row->kind, $row->id); @endphp
<div class="grid gap-6 {{ $canWrite ? 'md:grid-cols-2' : '' }}">
    <div>
        <div class="flex items-center gap-3 mb-3">
            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400">{{ __('home.fr_actions_log') }} ({{ $history->count() }})</h3>
        </div>
        @forelse($history as $action)
            <div wire:key="op-a-{{ $action->id }}" class="mb-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-3">
                @if($action->reopened)
                    <span class="inline-block mb-1 px-2 py-0.5 rounded-full text-xs font-medium bg-rose-100 dark:bg-rose-900/40 text-rose-700 dark:text-rose-300">{{ __('home.fr_action_reopened') }}</span>
                @endif
                <p class="text-sm text-zinc-700 dark:text-zinc-200 whitespace-pre-line break-words">{{ $action->body }}</p>
                <p class="mt-1 text-xs text-zinc-400">
                    {{ $action->user?->name ?? '—' }} · <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($action->created_at) }}</span> {{ \App\Support\LocalTime::time($action->created_at) }}
                    · {{ __('home.fr_action_status') }}: {{ __('home.fr_status_'.$action->status_after) }}
                </p>
            </div>
        @empty
            <p class="text-sm text-zinc-400">{{ __('home.fr_actions_none') }}</p>
        @endforelse
    </div>

    @if($canWrite)
        <form wire:submit="saveAction" class="space-y-3">
            <div class="flex items-center gap-3">
                <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
                <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400">{{ __('home.fr_actions_add') }}</h3>
            </div>
            <textarea wire:model="actionBody" rows="3" maxlength="{{ \App\Support\FeedbackResults\OpinionActions::MAX_BODY }}" placeholder="{{ __('home.fr_actions_placeholder') }}"
                      class="w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]"></textarea>
            @error('body') <p class="text-xs text-red-600">{{ $message }}</p> @enderror

            {{-- الحالة بعد الإجراء: خياران ظاهران — «جديد» لا تُكتب بإجراء --}}
            <div class="flex w-fit rounded-lg border border-zinc-300 dark:border-zinc-600 overflow-hidden text-sm">
                @foreach(\App\Support\FeedbackResults\OpinionActions::SETTABLE as $key)
                    <button type="button" wire:click="$set('actionStatus', '{{ $key }}')"
                            class="px-3 py-2 font-medium transition {{ $loop->first ? '' : 'border-r border-zinc-300 dark:border-zinc-600' }}
                                {{ $actionStatus === $key ? 'bg-[#c9a847] text-white' : 'bg-white dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700' }}">
                        {{ __('home.fr_status_'.$key) }}
                    </button>
                @endforeach
            </div>
            @error('status') <p class="text-xs text-red-600">{{ $message }}</p> @enderror

            <button type="submit" wire:loading.attr="disabled" wire:target="saveAction"
                    class="px-4 py-2 rounded-lg bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-medium transition disabled:opacity-60">
                {{ __('home.fr_actions_save') }}
            </button>
            <p class="text-xs text-zinc-400">{{ __('home.fr_actions_note') }}</p>
        </form>
    @endif
</div>
