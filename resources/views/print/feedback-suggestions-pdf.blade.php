<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ __('home.fr_suggestions') }}</title>
    @include('print.includes.feedback-styles')
</head>
<body>

@include('print.includes.feedback-header', ['title' => __('home.fr_suggestions')])

@if($trashed)
    <div class="warn">{{ __('home.fr_export_trashed_note') }}</div>
@endif

@if($total > $maxRows)
    <div class="warn">{{ __('home.fr_export_capped', ['shown' => $maxRows, 'total' => $total]) }}</div>
@endif

<table class="rt">
    <thead>
        <tr>
            <th style="width:8%">{{ __('home.fr_date') }}</th>
            <th style="width:14%">{{ __('home.fr_governorate') }}</th>
            <th style="width:24%">{{ __('home.fr_office') }}</th>
            @if($personal)
                <th style="width:16%">{{ __('home.fr_citizen') }}</th>
            @endif
            {{-- الاقتراح الحر يُقرأ من «آراء المواطنين» وحدها --}}
            <th style="width:{{ $personal ? '38%' : '54%' }}">{{ __('home.fr_topics') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse($suggestions as $suggestion)
            <tr>
                <td>{{ \App\Support\LocalTime::date($suggestion->created_at) }}</td>
                <td class="rt-start">{{ $suggestion->governorate?->name ?? '—' }}</td>
                <td class="rt-start">{{ $suggestion->office?->name ? $suggestion->office->name.($suggestion->office->trashed() ? ' ('.__('home.fr_deleted_office').')' : '') : __('home.fr_deleted_office_archived') }}</td>
                @if($personal)
                    <td class="rt-start">
                        {{-- الهوية اختيارية: «مجهول» مكان سطر الرقم والهاتف — بلا عمود جديد (عرض الجدول مقيس) --}}
                        {{ $suggestion->name }}
                        <div class="muted" style="font-size:7.5pt">{{ $suggestion->isAnonymous() ? __('home.fr_anonymous') : implode(' · ', array_filter([$suggestion->national_id, $suggestion->phone])) }}</div>
                    </td>
                @endif
                <td class="rt-start" style="font-size:8pt">
                    {{ $suggestion->topics->pluck('name')->implode('، ') ?: '—' }}
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ $personal ? 5 : 4 }}">{{ __('home.fr_no_suggestions') }}</td></tr>
        @endforelse
    </tbody>
</table>

<div class="page-footer">
    {{ __('home.fr_export_row_count', ['count' => $suggestions->count(), 'total' => $total]) }}
    — {{ \App\Support\LocalTime::stamp($generatedAt) }}
</div>

</body>
</html>
