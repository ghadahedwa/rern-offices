<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>{{ __('home.fv_pdf_title') }}</title>
<style>
    body { font-family: khalidart, dejavusans, sans-serif; direction: rtl; font-size: 11px; color: #1a1a1a; }
    .head { text-align: center; border-bottom: 3px solid #c9a847; padding-bottom: 8px; margin-bottom: 12px; }
    .head h1 { font-size: 17px; color: #1a1a1a; }
    .head p { font-size: 10px; color: #666; margin-top: 3px; }
    .warn { background-color: #fef3c7; color: #92400e; padding: 6px 10px; margin-bottom: 10px; font-size: 10px; }
    .sec { font-size: 12px; font-weight: bold; color: #444; border-right: 4px solid #c9a847; padding-right: 7px; margin: 12px 0 6px; }
    table.t { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    table.t th { background-color: #c9a847; color: #fff; padding: 5px 6px; font-size: 10px; text-align: right; }
    table.t td { border: 1px solid #ddd; padding: 4px 6px; font-size: 10px; }
    table.t tr.alt td { background-color: #faf7ee; }
    table.kv { width: 100%; border-collapse: collapse; }
    table.kv td { width: 50%; padding: 3px 5px 5px; vertical-align: top; }
    .k { font-size: 9px; color: #888; }
    .v { font-size: 11px; font-weight: bold; color: #111; }
    .txt { font-size: 10px; color: #333; line-height: 1.6; margin-bottom: 6px; }
    .foot { text-align: center; color: #aaa; font-size: 9px; margin-top: 10px; }
</style>
</head>
<body>
@php
    $choices = \App\Models\FieldVisit::CHOICES;
    $period = ($describe['from'] ?? null) || ($describe['to'] ?? null)
        ? ($describe['from'] ?? '…').' — '.($describe['to'] ?? '…') : __('home.fv_all_time');
@endphp

{{-- ===== صفحة الملخّص ===== --}}
<div class="head">
    <h1>{{ __('home.fv_pdf_title') }} — {{ $describe['governorate'] ?? __('home.all_governorates') }}</h1>
    <p>
        @isset($describe['office']){{ $describe['office'] }} · @endisset
        {{ __('home.fv_period') }}: {{ $period }} · {{ __('home.fv_visits_count') }}: {{ $total }} · {{ __('home.fv_offices_count') }}: {{ $offices }}
    </p>
</div>

@if($truncated)
    <div class="warn">{{ __('home.fv_pdf_truncated', ['max' => \App\Http\Controllers\FieldVisitsPdfController::MAX_VISITS, 'total' => $total]) }}</div>
@endif

@if($total === 0)
    <p style="text-align:center;color:#888;margin-top:30px">{{ __('home.fv_empty_print') }}</p>
@else
<div class="sec">{{ __('home.fv_summary') }}</div>
<table class="t">
    <tr><th style="width:38%">{{ __('home.fv_item') }}</th><th style="width:62%">{{ __('home.fv_distribution') }}</th></tr>
    @foreach($choices as $column => [$number, $label, $options])
        <tr class="{{ $loop->even ? 'alt' : '' }}">
            <td>{{ $number }}. {{ $label }}</td>
            <td>
                @foreach($options as $value => $optionLabel)
                    {{ $optionLabel }} {{ $summary['choices'][$column][$value] ?? 0 }}@if(! $loop->last) · @endif
                @endforeach
            </td>
        </tr>
    @endforeach
    <tr>
        <td>{{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[0] }}. {{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[1] }}</td>
        <td>{{ __('home.fv_tx_sum') }} {{ number_format($summary['transactions']['sum']) }} · {{ __('home.fv_tx_avg') }} {{ $summary['transactions']['avg'] !== null ? number_format($summary['transactions']['avg']) : '—' }}</td>
    </tr>
</table>

<div class="sec">{{ __('home.fv_visits') }}</div>
<table class="t">
    <tr>
        <th style="width:6%">#</th><th style="width:15%">{{ __('home.fv_visited_on') }}</th><th style="width:37%">{{ __('home.fv_office') }}</th>
        <th style="width:24%">{{ __('home.fv_visitor') }}</th><th style="width:18%">{{ __('home.fv_service_short') }}</th>
    </tr>
    @foreach($visits as $visit)
        <tr class="{{ $loop->even ? 'alt' : '' }}">
            <td>{{ $loop->iteration }}</td>
            <td>{{ $visit->visited_on->format('Y-m-d') }}</td>
            <td>{{ $visit->office?->name ?? __('home.fv_office_deleted') }}</td>
            <td>{{ $visit->visitor_name }}</td>
            <td>{{ $visit->choiceLabel('service_level') }}</td>
        </tr>
    @endforeach
</table>

{{-- ===== صفحة لكل زيارة ===== --}}
@foreach($visits as $visit)
    <pagebreak />
    <div class="head">
        <h1>{{ __('home.fv_visit_report') }} — {{ $visit->office?->name ?? __('home.fv_office_deleted') }}</h1>
        <p>{{ $visit->governorate?->name ?? '—' }} · {{ $visit->office?->officeType?->name ?? '—' }} · {{ __('home.fv_visited_on') }} {{ $visit->visited_on->format('Y-m-d') }}</p>
    </div>

    <div class="sec">{{ __('home.fv_sec_visitor') }}</div>
    <table class="kv">
        <tr>
            <td><div class="k">{{ __('home.fv_name') }}</div><div class="v">{{ $visit->visitor_name }}</div></td>
            <td><div class="k">{{ __('home.fv_phone') }}</div><div class="v">{{ $visit->visitor_phone }}</div></td>
        </tr>
        <tr>
            <td><div class="k">{{ __('home.fv_national_id') }}</div><div class="v">{{ $visit->visitor_national_id }}</div></td>
            <td><div class="k">{{ __('home.fv_received_at') }}</div><div class="v">{{ \App\Support\LocalTime::stamp($visit->created_at) }}</div></td>
        </tr>
    </table>

    <div class="sec">{{ __('home.fv_items') }}</div>
    <table class="kv">
        @foreach(array_chunk(array_keys($choices), 2) as $pair)
            <tr>
                @foreach($pair as $column)
                    <td><div class="k">{{ $choices[$column][0] }}. {{ $choices[$column][1] }}</div><div class="v">{{ $visit->choiceLabel($column) }}</div></td>
                @endforeach
                @if(count($pair) === 1)
                    <td><div class="k">{{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[0] }}. {{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[1] }}</div><div class="v">{{ $visit->daily_transactions ?? '—' }}</div></td>
                @endif
            </tr>
        @endforeach
        @if(count($choices) % 2 === 0)
            <tr><td><div class="k">{{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[0] }}. {{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[1] }}</div><div class="v">{{ $visit->daily_transactions ?? '—' }}</div></td><td></td></tr>
        @endif
    </table>

    <div class="sec">{{ \App\Models\FieldVisit::STAFF_ITEM[0] }}. {{ \App\Models\FieldVisit::STAFF_ITEM[1] }} — {{ __('home.fv_total') }} {{ $visit->staffTotal() ?? '—' }}</div>
    <table class="t">
        <tr>@foreach(\App\Models\FieldVisit::STAFF as $label)<th>{{ $label }}</th>@endforeach</tr>
        <tr>@foreach(array_keys(\App\Models\FieldVisit::STAFF) as $column)<td>{{ $visit->{$column} ?? '—' }}</td>@endforeach</tr>
    </table>

    {{-- النص الفارغ لا يُطبع --}}
    @foreach(\App\Models\FieldVisit::TEXTS as $column => $label)
        @if(filled($visit->{$column}))
            <div class="sec">{{ $label }}</div>
            <div class="txt">{!! nl2br(e($visit->{$column})) !!}</div>
        @endif
    @endforeach
@endforeach
@endif

<div class="foot">{{ __('home.fv_printed_at') }} {{ \App\Support\LocalTime::stamp(now()) }}</div>
</body>
</html>
