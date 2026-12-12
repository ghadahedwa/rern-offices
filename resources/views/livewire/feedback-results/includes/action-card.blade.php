<div wire:key="ar-row-{{ $row->kind }}-{{ $row->id }}" class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-4 space-y-3">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
        <span class="px-2 py-0.5 rounded-full font-semibold {{ $row->action_status === 'done' ? 'bg-green-100 text-green-700' : 'bg-blue-100 text-blue-700' }}">{{ __('home.fr_status_'.$row->action_status) }}</span>
        <span>{{ \App\Support\FeedbackResults\OpinionsQuery::officeLabel($row) }}</span>
        @if($row->governorate_name)<span>· {{ $row->governorate_name }}</span>@endif
        <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($row->created_at) }}</span>
    </div>
    <p class="text-sm text-zinc-800 dark:text-zinc-100 whitespace-pre-line">{{ \App\Support\FeedbackResults\OpinionsQuery::opinionWithEmployee($row) ?? '—' }}</p>
    <div class="border-t border-zinc-100 dark:border-zinc-800 pt-3 space-y-2">
        @foreach($row->actions as $action)
            <div wire:key="ar-act-{{ $action->id }}" class="text-sm text-zinc-600 dark:text-zinc-300">
                <span class="whitespace-pre-line">{{ $action->body }}</span>
                <span class="block text-xs text-zinc-400">{{ $action->user?->name ?? '—' }} · <span dir="ltr" class="inline-block">{{ \App\Support\LocalTime::date($action->created_at) }}</span> {{ \App\Support\LocalTime::time($action->created_at) }} · {{ __('home.fr_status_'.$action->status_after) }}</span>
            </div>
        @endforeach
    </div>
</div>
