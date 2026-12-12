<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ __('home.fr_ar_title') }}</title>
    @include('print.includes.feedback-styles')
</head>
<body>

@include('print.includes.feedback-header', ['title' => __('home.fr_ar_title').' — '.($tabs !== [] ? collect($tabs)->map(fn ($t) => \App\Support\FeedbackResults\OpinionsQuery::tabLabel($t))->implode('، ') : __('home.fr_ar_all_types'))])

<table class="rt">
    <thead>
        <tr>
            <th style="width:28%">{{ __('home.fr_type') }}</th>
            <th style="width:12%">{{ __('home.fr_status_new') }}</th>
            <th style="width:12%">{{ __('home.fr_status_in_progress') }}</th>
            <th style="width:12%">{{ __('home.fr_status_done') }}</th>
            <th style="width:16%">{{ __('home.fr_ar_total') }}</th>
            <th style="width:20%">{{ __('home.fr_ar_done_rate') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach($summary as $tab => $r)
            <tr>
                <td class="rt-start">{{ \App\Support\FeedbackResults\OpinionsQuery::tabLabel($tab) }}</td>
                <td>{{ $r['new'] ?? '—' }}</td><td>{{ $r['in_progress'] ?? '—' }}</td><td>{{ $r['done'] ?? '—' }}</td>
                <td>{{ $r['total'] }}</td>
                <td>{{ $r['rate'] !== null ? $r['rate'].'%' : '—' }}</td>
            </tr>
        @endforeach
        <tr>
            <td class="rt-start"><b>{{ __('home.fr_ar_total') }}</b></td>
            @foreach(['new', 'in_progress', 'done'] as $k)<td>{{ collect($summary)->isNotEmpty() && collect($summary)->every(fn ($r) => $r[$k] === null) ? '—' : $totals[$k] }}</td>@endforeach
            <td>{{ $totals['total'] }}</td>
            <td>{{ $totals['rate'] !== null ? $totals['rate'].'%' : '—' }}</td>
        </tr>
    </tbody>
</table>

<div style="height:10px"></div>

@if($breakdown !== [])
<table class="rt">
    <thead>
        <tr>
            <th style="width:34%">{{ __('home.fr_governorate') }}</th>
            <th style="width:12%">{{ __('home.fr_status_new') }}</th>
            <th style="width:14%">{{ __('home.fr_status_in_progress') }}</th>
            <th style="width:12%">{{ __('home.fr_status_done') }}</th>
            <th style="width:14%">{{ __('home.fr_ar_total') }}</th>
            <th style="width:14%">{{ __('home.fr_ar_done_rate') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach($breakdown as $g)
            <tr>
                <td class="rt-start">{{ $g['name'] }}</td>
                <td>{{ $g['new'] }}</td><td>{{ $g['in_progress'] }}</td><td>{{ $g['done'] }}</td>
                <td>{{ $g['total'] }}</td>
                <td>{{ $g['rate'] !== null ? $g['rate'].'%' : '—' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<div style="height:10px"></div>
@endif

@if($total > $maxRows)
    <div class="warn">{{ __('home.fr_export_capped', ['shown' => $maxRows, 'total' => $total]) }}</div>
@endif

<table class="rt">
    <thead>
        <tr>
            <th style="width:8%">{{ __('home.fr_type') }}</th>
            <th style="width:{{ $personal ? '14%' : '16%' }}">{{ __('home.fr_office') }}</th>
            @if($personal)
                <th style="width:14%">{{ __('home.fr_citizen') }}</th>
            @endif
            <th style="width:{{ $personal ? '26%' : '30%' }}">{{ __('home.fr_opinion_text') }}</th>
            <th style="width:{{ $personal ? '38%' : '46%' }}">{{ __('home.fr_actions_log') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            {{-- عنوان النوع ثم عنوان الحالة عند تغيّر أيٍّ منهما --}}
            @php($prev = $loop->first ? null : $rows[$loop->index - 1])
            @if($prev === null || $prev->tab !== $row->tab)
                <tr>
                    <td colspan="{{ $personal ? 5 : 4 }}" class="rt-start" style="background:#f5f0e0"><b>{{ \App\Support\FeedbackResults\OpinionsQuery::tabLabel($row->tab) }}</b> ({{ $rows->where('tab', $row->tab)->count() }})</td>
                </tr>
            @endif
            @if($prev === null || $prev->tab !== $row->tab || $prev->action_status !== $row->action_status)
                <tr>
                    <td colspan="{{ $personal ? 5 : 4 }}" class="rt-start" style="font-size:8pt"><b>{{ __('home.fr_status_'.$row->action_status) }}</b> ({{ $rows->where('tab', $row->tab)->where('action_status', $row->action_status)->count() }})</td>
                </tr>
            @endif
            <tr>
                <td>
                    {{ \App\Support\FeedbackResults\OpinionsQuery::tabLabel($row->tab) }}
                    <div class="muted" style="font-size:7.5pt">{{ __('home.fr_status_'.$row->action_status) }}</div>
                </td>
                <td class="rt-start">
                    {{ \App\Support\FeedbackResults\OpinionsQuery::officeLabel($row) }}
                    <div class="muted" style="font-size:7.5pt">{{ $row->governorate_name ?? '' }} · {{ \App\Support\LocalTime::date($row->created_at) }}</div>
                </td>
                @if($personal)
                    <td class="rt-start">
                        {{ $row->name }}
                        <div class="muted" style="font-size:7.5pt">{{ \App\Support\FeedbackResults\OpinionsQuery::isAnonymous($row) ? __('home.fr_anonymous') : implode(' · ', array_filter([$row->national_id, $row->phone])) }}</div>
                    </td>
                @endif
                <td class="rt-start" style="font-size:8pt">{{ \App\Support\FeedbackResults\OpinionsQuery::opinionWithEmployee($row) ?? '—' }}</td>
                <td class="rt-start" style="font-size:8pt">
                    @foreach($row->actions as $action)
                        <div>
                            {{ $action->body }}
                            <span class="muted" style="font-size:7.5pt">— {{ $action->user?->name ?? '—' }} · {{ \App\Support\LocalTime::stamp($action->created_at) }} · {{ __('home.fr_status_'.$action->status_after) }}</span>
                        </div>
                    @endforeach
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ $personal ? 5 : 4 }}">{{ __('home.fr_ar_none') }}</td></tr>
        @endforelse
    </tbody>
</table>

<div class="page-footer">
    {{ __('home.fr_export_row_count', ['count' => $rows->count(), 'total' => $total]) }}
    — {{ \App\Support\LocalTime::stamp($generatedAt) }}
</div>

</body>
</html>
