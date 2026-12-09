<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ __('home.fr_sat_title') }}</title>
    @include('print.includes.feedback-styles')
</head>
<body>
@php
    $fmt = fn ($v) => $v === null ? '—' : $v;
@endphp

@include('print.includes.feedback-header', ['title' => __('home.fr_sat_title')])

@if($n === 0)
    <p class="muted" style="margin-top:6mm">{{ __('home.fr_no_data') }}</p>
@else

@if($small)
    <div class="warn">{{ __('home.fr_sat_small', ['min' => $minCell, 'n' => $n]) }}</div>
@endif

{{-- النتيجة: لا يُنشر المتوسط وحده — الثلاثة معاً وبجانب كلٍّ (ن = …) --}}
<table class="kpi-table">
    <tr>
        <td class="kpi">
            <div class="kpi-value">{{ $fmt($satisfiedPct) }}%</div>
            <div class="kpi-label">{{ __('home.fr_sat_k_pct') }} — {{ __('home.fr_sat_count_of', ['count' => $satisfiedN, 'n' => $n]) }}</div>
        </td>
        <td class="kpi">
            <div class="kpi-value">{{ $fmt($index) }}</div>
            <div class="kpi-label">{{ __('home.fr_sat_k_index') }} {{ __('home.fr_sat_n', ['n' => $n]) }}</div>
        </td>
        <td class="kpi">
            <div class="kpi-value">{{ $fmt($mean) }}</div>
            <div class="kpi-label">{{ __('home.fr_sat_k_mean') }} {{ __('home.fr_sat_n', ['n' => $n]) }}</div>
        </td>
    </tr>
</table>

<div class="sec">
    <div class="sec-title">{{ __('home.fr_sat_sec_dist') }}</div>
    <table class="rt">
        <thead>
            <tr>
                <th style="width:32%">{{ __('home.fr_sat_c_label') }}</th>
                <th style="width:20%">{{ __('home.fr_sat_c_score') }}</th>
                <th style="width:24%">{{ __('home.fr_sat_c_n') }}</th>
                <th style="width:24%">{{ __('home.fr_export_percent') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($categories as $cat)
                <tr>
                    <td class="rt-start strong">{{ $cat['label'] }}</td>
                    <td>{{ $cat['from'] === $cat['to'] ? $cat['from'] : $cat['from'].'-'.$cat['to'] }}</td>
                    <td>{{ $cat['count'] }}</td>
                    <td class="strong">{{ $fmt($cat['pct']) }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

@if(count($monthly) > 0)
<div class="sec">
    <div class="sec-title">{{ __('home.fr_sat_sec_monthly') }}</div>
    <table class="rt">
        <thead>
            <tr>
                <th style="width:20%">{{ __('home.fr_sat_c_month') }}</th>
                <th style="width:20%">{{ __('home.fr_sat_c_n') }}</th>
                <th style="width:20%">{{ __('home.fr_sat_k_pct') }}</th>
                <th style="width:20%">{{ __('home.fr_sat_k_index') }}</th>
                <th style="width:20%">{{ __('home.fr_sat_k_mean') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($monthly as $m)
                <tr @if($m['small']) style="color:#aaa" @endif>
                    <td>{{ $m['month'] }}</td>
                    <td>{{ $m['n'] }}</td>
                    <td>{{ $fmt($m['satisfiedPct']) }}%</td>
                    <td>{{ $fmt($m['index']) }}</td>
                    <td>{{ $fmt($m['mean']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="sec-note">{{ __('home.fr_sat_small_note', ['min' => $minCell]) }}</p>
</div>
@endif

@if(count($governorates) > 0 && $filters->governorateId === '')
<div class="sec">
    <div class="sec-title">{{ __('home.fr_sat_sec_gov') }}</div>
    <table class="rt">
        <thead>
            <tr>
                <th style="width:28%">{{ __('home.fr_governorate') }}</th>
                <th style="width:18%">{{ __('home.fr_sat_c_n') }}</th>
                <th style="width:18%">{{ __('home.fr_sat_k_pct') }}</th>
                <th style="width:18%">{{ __('home.fr_sat_k_index') }}</th>
                <th style="width:18%">{{ __('home.fr_sat_k_mean') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($governorates as $g)
                <tr @if($g['small']) style="color:#aaa" @endif>
                    <td class="rt-start strong">{{ $g['name'] }}</td>
                    <td>{{ $g['n'] }}</td>
                    <td>{{ $fmt($g['satisfiedPct']) }}%</td>
                    <td>{{ $fmt($g['index']) }}</td>
                    <td>{{ $fmt($g['mean']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="sec-note">{{ __('home.fr_sat_small_note', ['min' => $minCell]) }}</p>
</div>
@endif

@if($offices['total'] > 0)
<div class="sec">
    <div class="sec-title">{{ __('home.fr_sat_sec_office') }}</div>
    @foreach(['top' => 'fr_sat_office_top', 'bottom' => 'fr_sat_office_bottom'] as $key => $title)
        @continue($offices[$key] === [])
        <div class="sec-note" style="font-weight:bold;color:#555;margin-top:3px">{{ __('home.'.$title) }}</div>
        <table class="rt" style="margin-bottom:4px">
            <thead>
                <tr>
                    <th style="width:36%">{{ __('home.fr_office') }}</th>
                    <th style="width:20%">{{ __('home.fr_governorate') }}</th>
                    <th style="width:12%">{{ __('home.fr_sat_c_n') }}</th>
                    <th style="width:16%">{{ __('home.fr_sat_k_index') }}</th>
                    <th style="width:16%">{{ __('home.fr_sat_k_pct') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($offices[$key] as $o)
                    <tr>
                        <td class="rt-start strong">{{ $o['name'] }}</td>
                        <td class="rt-start">{{ $o['governorate'] }}</td>
                        <td>{{ $o['n'] }}</td>
                        <td>{{ $fmt($o['index']) }}</td>
                        <td>{{ $fmt($o['satisfiedPct']) }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
    @if($offices['insufficient'] > 0)
        <p class="sec-note">{{ __('home.fr_sat_office_insufficient', ['count' => $offices['insufficient'], 'min' => $minCell]) }}</p>
    @endif
</div>
@endif

@endif

<div class="legend">{{ __('home.fr_sat_definition') }}<br>{{ __('home.fr_sat_limits') }}</div>

<div class="page-footer">{{ \App\Support\LocalTime::stamp($generatedAt) }}</div>

</body>
</html>
