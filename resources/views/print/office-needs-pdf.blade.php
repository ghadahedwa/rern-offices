<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>{{ __('home.nd_pdf_title') }}</title>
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
    table.t td.n { text-align: center; width: 12%; }
    td.zero { color: #aaa; }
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
    $period = ($describe['from'] ?? null) || ($describe['to'] ?? null)
        ? ($describe['from'] ?? '…').' — '.($describe['to'] ?? '…') : __('home.fv_all_time');
    $groups = ['nd_sec_furniture' => \App\Models\OfficeNeed::FURNITURE, 'nd_sec_devices' => \App\Models\OfficeNeed::DEVICES];
    // جدولٌ بعمودين من (الصنف · العدد) — نصف الطول على الورق
    $pairs = fn (array $items) => array_chunk($items, (int) ceil(count($items) / 2), true);
@endphp

{{-- ===== صفحة ملخّص الإجماليات ===== --}}
<div class="head">
    <h1>{{ __('home.nd_pdf_title') }} — {{ $describe['governorate'] ?? __('home.all_governorates') }}</h1>
    <p>
        @isset($describe['office']){{ $describe['office'] }} · @endisset
        {{ __('home.fv_period') }}: {{ $period }} · {{ __('home.fv_offices_count') }}: {{ $total }}
    </p>
</div>

@if($truncated)
    <div class="warn">{{ __('home.nd_pdf_truncated', ['max' => \App\Http\Controllers\OfficeNeedsPdfController::MAX_ROWS, 'total' => $total]) }}</div>
@endif

@if($total === 0)
    <p style="text-align:center;color:#888;margin-top:30px">{{ __('home.nd_empty_print') }}</p>
@else
<div class="sec">{{ __('home.nd_sec_construction') }} — {{ __('home.nd_offices_requested') }}</div>
@php([$right, $left] = $pairs(\App\Models\OfficeNeed::CONSTRUCTION) + [1 => []])
<table class="t">
    <tr><th>{{ __('home.nd_item') }}</th><th>{{ __('home.fv_offices_count') }}</th><th>{{ __('home.nd_item') }}</th><th>{{ __('home.fv_offices_count') }}</th></tr>
    @foreach(array_keys($right) as $i => $column)
        @php($other = array_keys($left)[$i] ?? null)
        <tr>
            <td>{{ $right[$column] }}</td><td class="n {{ $summary['construction'][$column] ? '' : 'zero' }}">{{ $summary['construction'][$column] }}</td>
            <td>{{ $other ? $left[$other] : '' }}</td><td class="n {{ $other && ! $summary['construction'][$other] ? 'zero' : '' }}">{{ $other ? $summary['construction'][$other] : '' }}</td>
        </tr>
    @endforeach
</table>

@foreach($groups as $secKey => $group)
    <div class="sec">{{ __('home.'.$secKey) }} — {{ __('home.nd_total') }} {{ number_format(array_sum(array_intersect_key($summary['counts'], $group))) }}</div>
    @php([$right, $left] = $pairs($group) + [1 => []])
    <table class="t">
        <tr><th>{{ __('home.nd_item') }}</th><th>{{ __('home.nd_count') }}</th><th>{{ __('home.nd_item') }}</th><th>{{ __('home.nd_count') }}</th></tr>
        @foreach(array_keys($right) as $i => $column)
            @php($other = array_keys($left)[$i] ?? null)
            <tr>
                <td>{{ $right[$column] }}</td><td class="n {{ $summary['counts'][$column] ? '' : 'zero' }}">{{ number_format($summary['counts'][$column]) }}</td>
                <td>{{ $other ? $left[$other] : '' }}</td><td class="n {{ $other && ! $summary['counts'][$other] ? 'zero' : '' }}">{{ $other ? number_format($summary['counts'][$other]) : '' }}</td>
            </tr>
        @endforeach
    </table>
@endforeach

{{-- ===== صفحة لكل مقر ===== --}}
@foreach($needs as $need)
    <pagebreak />
    <div class="head">
        <h1>{{ __('home.nd_office_report') }} — {{ $need->office?->name ?? __('home.fv_office_deleted') }}</h1>
        <p>{{ $need->governorate?->name ?? '—' }} · {{ $need->office?->officeType?->name ?? '—' }} · {{ __('home.nd_reported_on') }} {{ $need->reported_on->format('Y-m-d') }}</p>
    </div>

    <table class="kv">
        <tr>
            <td><div class="k">{{ __('home.nd_name') }}</div><div class="v">{{ $need->requester_name }}</div></td>
            <td><div class="k">{{ __('home.fv_last_update') }}</div><div class="v">{{ \App\Support\LocalTime::stamp($need->updated_at) }}</div></td>
        </tr>
        <tr><td colspan="2"><div class="k">{{ __('home.nd_address') }}</div><div class="v">{!! nl2br(e($need->address)) !!}</div></td></tr>
    </table>

    <div class="sec">{{ __('home.nd_sec_construction') }}</div>
    <div class="txt">{{ $need->constructionLabels() ? implode('، ', $need->constructionLabels()) : '—' }}</div>

    @foreach($groups as $secKey => $group)
        @php($requested = array_filter($group, fn ($label, $column) => (int) $need->{$column} > 0, ARRAY_FILTER_USE_BOTH))
        <div class="sec">{{ __('home.'.$secKey) }} — {{ __('home.nd_total') }} {{ $need->groupTotal($group) }}</div>
        @if($requested)
            @php([$right, $left] = $pairs($requested) + [1 => []])
            <table class="t">
                <tr><th>{{ __('home.nd_item') }}</th><th>{{ __('home.nd_count') }}</th><th>{{ __('home.nd_item') }}</th><th>{{ __('home.nd_count') }}</th></tr>
                @foreach(array_keys($right) as $i => $column)
                    @php($other = array_keys($left)[$i] ?? null)
                    <tr>
                        <td>{{ $right[$column] }}</td><td class="n">{{ $need->{$column} }}</td>
                        <td>{{ $other ? $left[$other] : '' }}</td><td class="n">{{ $other ? $need->{$other} : '' }}</td>
                    </tr>
                @endforeach
            </table>
        @else
            <div class="txt">—</div>
        @endif
    @endforeach

    <div class="sec">{{ __('home.nd_notes') }}</div>
    <div class="txt">{!! filled($need->notes) ? nl2br(e($need->notes)) : '—' !!}</div>
@endforeach
@endif

<div class="foot">{{ __('home.fv_printed_at') }} {{ \App\Support\LocalTime::stamp(now()) }}</div>
</body>
</html>
