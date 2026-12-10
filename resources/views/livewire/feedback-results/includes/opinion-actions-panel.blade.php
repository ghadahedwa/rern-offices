{{-- سجل الإجراءات (قراءة لكل من يرى الرأي) + نموذج الإضافة لمن يملك feedback.actions --}}
@php $history = \App\Support\FeedbackResults\OpinionActions::historyOf($row->kind, $row->id); @endphp
<div class="grid gap-6 {{ $canWrite ? 'md:grid-cols-2' : '' }}">
    <div>
        <div class="flex items-center gap-3 mb-3">
            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400">{{ __('home.fr_actions_log') }} ({{ $history->reject->isDeleted()->count() }})</h3>
        </div>
        @forelse($history as $action)
            @php $gone = $action->isDeleted(); @endphp
            <div wire:key="op-a-{{ $action->id }}" class="mb-2 rounded-lg border border-zinc-200 dark:border-zinc-700 {{ $gone ? 'bg-zinc-50 dark:bg-zinc-800/50' : 'bg-white dark:bg-zinc-900' }} p-3">
                <div class="flex flex-wrap items-center gap-1.5 mb-1 empty:hidden">
                    @if($action->reopened)
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-rose-100 dark:bg-rose-900/40 text-rose-700 dark:text-rose-300">{{ __('home.fr_action_reopened') }}</span>
                    @endif
                    @if($gone)
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-zinc-200 dark:bg-zinc-700 text-zinc-600 dark:text-zinc-300">{{ __('home.fr_action_deleted') }}</span>
                    @elseif($action->edited_at)
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-sky-100 dark:bg-sky-900/40 text-sky-700 dark:text-sky-300">{{ __('home.fr_action_edited') }}</span>
                    @endif
                </div>

                @if($editingId === $action->id && ! $gone)
                    <div class="space-y-2">
                        <textarea wire:model="editBody" rows="3" maxlength="{{ \App\Support\FeedbackResults\OpinionActions::MAX_BODY }}"
                                  class="w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]"></textarea>
                        @error('body') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                        <label class="block text-xs text-zinc-500">{{ __('home.fr_action_reason_label') }}</label>
                        <input type="text" wire:model="editReason" maxlength="{{ \App\Support\FeedbackResults\OpinionActions::MAX_REASON }}" placeholder="{{ __('home.fr_action_reason_ph') }}"
                               class="w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]">
                        @error('reason') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                        <div class="flex gap-2">
                            <button type="button" wire:click="saveEdit" wire:loading.attr="disabled" wire:target="saveEdit"
                                    class="px-3 py-1.5 rounded-lg bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-medium transition disabled:opacity-60">{{ __('home.fr_action_edit_save') }}</button>
                            <button type="button" wire:click="cancelEdit"
                                    class="px-3 py-1.5 rounded-lg bg-zinc-200 dark:bg-zinc-700 text-zinc-700 dark:text-zinc-200 text-sm font-medium transition hover:bg-zinc-300 dark:hover:bg-zinc-600">{{ __('home.fr_action_cancel') }}</button>
                        </div>
                    </div>
                @else
                    <p class="text-sm text-zinc-700 dark:text-zinc-200 whitespace-pre-line break-words {{ $gone ? 'line-through opacity-60' : '' }}">{{ $action->body }}</p>
                @endif

                <p class="mt-1 text-xs text-zinc-400">
                    {{ $action->user?->name ?? '—' }} · <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($action->created_at) }}</span> {{ \App\Support\LocalTime::time($action->created_at) }}
                    · {{ __('home.fr_action_status') }}: {{ __('home.fr_status_'.$action->status_after) }}
                </p>

                @if($action->edited_at && ! $gone)
                    <p class="mt-1 text-xs text-sky-700 dark:text-sky-300">
                        {{ __('home.fr_action_edited_by', ['name' => $action->editor?->name ?? '—']) }} ·
                        <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($action->edited_at) }}</span> {{ \App\Support\LocalTime::time($action->edited_at) }}
                        · {{ __('home.fr_action_edit_reason') }}: {{ $action->edit_reason }}
                    </p>
                    <p class="mt-0.5 text-xs text-zinc-400 whitespace-pre-line break-words">{{ __('home.fr_action_original') }}: {{ $action->original_body }}</p>
                @endif

                @if($gone)
                    <p class="mt-1 text-xs text-zinc-500">
                        {{ __('home.fr_action_deleted_by', ['name' => $action->deleter?->name ?? '—']) }} ·
                        <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($action->deleted_at) }}</span> {{ \App\Support\LocalTime::time($action->deleted_at) }}
                        · {{ __('home.fr_action_delete_reason') }}: {{ $action->delete_reason }}
                    </p>
                @elseif($editingId !== $action->id)
                    @if($canEdit || $canDelete)
                        <div class="mt-2 flex gap-2">
                            @if($canEdit)
                                <button type="button" wire:click="startEdit({{ $action->id }})"
                                        class="px-2.5 py-1 rounded-md bg-sky-50 dark:bg-sky-900/30 text-sky-700 dark:text-sky-300 text-xs font-medium hover:bg-sky-100 dark:hover:bg-sky-900/50 transition">{{ __('home.fr_action_edit') }}</button>
                            @endif
                            @if($canDelete)
                                <button type="button" wire:click="startDelete({{ $action->id }})"
                                        class="px-2.5 py-1 rounded-md bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300 text-xs font-medium hover:bg-red-100 dark:hover:bg-red-900/50 transition">{{ __('home.fr_action_delete') }}</button>
                            @endif
                        </div>
                    @endif
                @endif

                @if($deletingId === $action->id && ! $gone)
                    <div class="mt-2 rounded-lg border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/30 p-3 space-y-2">
                        <p class="text-sm font-medium text-red-700 dark:text-red-300">{{ __('home.fr_action_delete_title') }}</p>
                        <p class="text-xs text-red-700/80 dark:text-red-300/80">{{ __('home.fr_action_delete_text') }}</p>
                        <input type="text" wire:model="deleteReason" maxlength="{{ \App\Support\FeedbackResults\OpinionActions::MAX_REASON }}" placeholder="{{ __('home.fr_action_reason_ph') }}"
                               class="w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-red-400">
                        @error('reason') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                        <div class="flex gap-2">
                            <button type="button" wire:click="confirmDelete" wire:loading.attr="disabled" wire:target="confirmDelete"
                                    class="px-3 py-1.5 rounded-lg bg-red-600 hover:bg-red-700 text-white text-sm font-medium transition disabled:opacity-60">{{ __('home.fr_action_delete_confirm') }}</button>
                            <button type="button" wire:click="cancelDelete"
                                    class="px-3 py-1.5 rounded-lg bg-zinc-200 dark:bg-zinc-700 text-zinc-700 dark:text-zinc-200 text-sm font-medium transition hover:bg-zinc-300 dark:hover:bg-zinc-600">{{ __('home.fr_action_cancel') }}</button>
                        </div>
                    </div>
                @endif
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
