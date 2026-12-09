<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ __('home.fr_msg_'.$type) }}</title>
    @include('print.includes.feedback-styles')
</head>
<body>

@include('print.includes.feedback-header', ['title' => __('home.fr_msg_'.$type)])

@if($trashed)
    <div class="warn">{{ __('home.fr_export_trashed_note') }}</div>
@endif

@if($total > $maxRows)
    <div class="warn">{{ __('home.fr_export_capped', ['shown' => $maxRows, 'total' => $total]) }}</div>
@endif

@php
    // ⚠️ مجموع نِسَب الرؤوس = ١٠٠٪ في كل تفريعة. نص الرسالة يُقرأ من «آراء المواطنين» وحدها (قرار العميل 2026-12-09)
    $hasEmployee = (bool) $config['employee'];
    $hasOffice   = (bool) $config['office'];
    $dateWidth   = 12;
    $govWidth    = $hasOffice ? 18 : 0;
    $citizenWidth = $personal ? 22 : 0;
    $employeeWidth = $hasEmployee ? 22 : 0;
    $officeWidth = $hasOffice ? 100 - $dateWidth - $govWidth - $citizenWidth - $employeeWidth : 0;
    $colspan     = 1 + ($hasOffice ? 2 : 0) + ($personal ? 1 : 0) + ($hasEmployee ? 1 : 0);
@endphp

@unless($hasOffice)
    <div class="muted" style="margin-bottom:3mm">{{ __('home.fr_msg_idea_scope') }}</div>
@endunless

<table class="rt">
    <thead>
        <tr>
            <th style="width:{{ $hasOffice || $personal || $hasEmployee ? $dateWidth : 100 }}%">{{ __('home.fr_date') }}</th>
            @if($hasOffice)
                <th style="width:{{ $govWidth }}%">{{ __('home.fr_governorate') }}</th>
                <th style="width:{{ $officeWidth }}%">{{ __('home.fr_office') }}</th>
            @endif
            @if($personal)
                <th style="width:{{ $citizenWidth }}%">{{ __('home.fr_citizen') }}</th>
            @endif
            @if($hasEmployee)
                <th style="width:{{ $employeeWidth }}%">{{ __('home.fr_msg_employee') }}</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @forelse($messages as $msg)
            <tr>
                <td>{{ \App\Support\LocalTime::date($msg->created_at) }}</td>
                @if($hasOffice)
                    <td class="rt-start">{{ $msg->governorate?->name ?? '—' }}</td>
                    <td class="rt-start">{{ $msg->office?->name ?? ($msg->office_id ? __('home.fr_deleted_office') : '—') }}</td>
                @endif
                @if($personal)
                    <td class="rt-start">
                        {{ $msg->name }}
                        <div class="muted" style="font-size:7.5pt">{{ $msg->isAnonymous() ? __('home.fr_anonymous') : implode(' · ', array_filter([$msg->national_id, $msg->phone])) }}</div>
                    </td>
                @endif
                @if($hasEmployee)
                    <td class="rt-start">{{ $msg->employee_name ?: '—' }}</td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ $colspan }}">{{ __('home.fr_no_messages') }}</td></tr>
        @endforelse
    </tbody>
</table>

<div class="page-footer">
    {{ __('home.fr_export_row_count', ['count' => $messages->count(), 'total' => $total]) }}
    — {{ \App\Support\LocalTime::stamp($generatedAt) }}
</div>

</body>
</html>
