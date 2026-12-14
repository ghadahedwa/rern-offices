<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    @include('print.includes.contractors-styles')
    <style>
        /*
         * كل محافظةٍ كتلةٌ بعرض الصفحة وأسماؤها نصفان متقابلان (`ColumnPages`)، خط 10pt بقرار المستخدمة.
         * ⚠️ كل خليةٍ سطرٌ واحد (`nowrap`) وبالخط والحشوة نفسيهما — التوزيع بعددٍ
         *    ثابت من الأسطر، فسطرٌ أطول يُفيض العمود إلى صفحةٍ زائدة.
         */
        .cp { width: 100%; border-collapse: collapse; }
        .cp td { font-size: 10pt; padding: 1px 4px; height: 15pt; white-space: nowrap; vertical-align: middle; }
        .cp td.n { border: 1px solid #ddd; text-align: center; color: #666; }
        .cp td.nm { border: 1px solid #ddd; text-align: right; }
        .cp td.h { background-color: #c9a847; color: #fff; font-weight: bold; border: 1px solid #b8962e; text-align: right; }
        .cp td.h .cont { font-weight: normal; }
        /* قسم الصفة داخل المحافظة — أخفّ من عنوانها */
        .cp td.s { background-color: #f3ead0; color: #8a6d1d; font-weight: bold; border: 1px solid #ede3c2; text-align: right; padding-right: 10px; }
        .cp td.s .cont { font-weight: normal; }
        .cp td.st { color: #8a6d1d; border: 1px solid #ede3c2; text-align: center; }
        .cp td.t { background-color: #faf6ea; font-weight: bold; color: #8a6d1d; border: 1px solid #ede3c2; text-align: center; }
        .grand { margin-top: 10px; font-size: 11pt; font-weight: bold; color: #b8962e; text-align: center; border: 1px solid #c9a847; padding: 6px; }
    </style>
</head>
<body>

@php
    // ⚠️ مجموع النِّسَب ١٠٠٪ (الناقص يوزّعه mpdf عشوائياً). بلا عمود صفة — بقرار المستخدمة 2026-12-14،
    //    والصفات المختارة في العنوان وسطر الفلاتر.
    $widths = ['n' => 7, 'nm' => 39, 'gap' => 8];
    $span = 2;
    $full = $span * 2 + 1;

    // نصف سطرٍ (رقم · اسم) — والفارغ خانةٌ بلا إطار
    $half = function (?array $item) use ($span) {
        if (! $item) {
            return '<td colspan="'.$span.'"></td>';
        }
        [$n, $row] = $item;

        return '<td class="n">'.$n.'</td><td class="nm">'.e($row['name']).'</td>';
    };
@endphp

{{-- الترويسة --}}
<table class="header-table">
    <tr>
        @if($logoBase64)
            <td style="width:44px;"><img class="logo-img" src="{{ $logoBase64 }}" alt=""></td>
        @endif
        <td>
            <div class="app-title">{{ __('home.app_name') }}</div>
            <div class="app-subtitle">{{ $title }}</div>
        </td>
        <td class="meta-cell">
            <div>{{ __('home.ct_rep_generated_at') }}: {{ \App\Support\LocalTime::stamp($generatedAt) }}</div>
            <div>{{ __('home.ct_list_pdf_total') }}: {{ $total }}</div>
        </td>
    </tr>
</table>

<div class="filter-bar">
    @foreach($filters as $label => $value)
        {{ $label }}: <b>{{ $value }}</b>@if(! $loop->last) &nbsp;·&nbsp; @endif
    @endforeach
</div>

@if($truncated)
    <div class="warn">{{ __('home.ct_list_pdf_truncated', ['max' => $maxRows]) }}</div>
@endif

@forelse($pages as $p => $lines)
    @if($p > 0)<pagebreak />@endif
    <table class="cp">
        <tr>
            @foreach([1, 2] as $side)
                <td style="width:{{ $widths['n'] }}%; height:0; padding:0;"></td>
                <td style="width:{{ $widths['nm'] }}%; height:0; padding:0;"></td>
                @if($side === 1)<td style="width:{{ $widths['gap'] }}%; height:0; padding:0;"></td>@endif
            @endforeach
        </tr>
        @foreach($lines as $line)
            <tr>
                @switch($line['type'])
                    @case('head')
                        <td class="h" colspan="{{ $full }}">{{ $line['title'] }}@if($line['continued']) <span class="cont">({{ __('home.ct_list_pdf_continued') }})</span>@endif</td>
                        @break
                    @case('sub')
                        <td class="s" colspan="{{ $full }}">{{ $line['title'] }}@if($line['continued']) <span class="cont">({{ __('home.ct_list_pdf_continued') }})</span>@endif</td>
                        @break
                    @case('subtotal')
                        <td class="st" colspan="{{ $full }}">{{ $line['text'] }}</td>
                        @break
                    @case('total')
                        <td class="t" colspan="{{ $full }}">{{ $line['text'] }}</td>
                        @break
                    @case('pair')
                        {!! $half($line['right']) !!}
                        <td></td>
                        {!! $half($line['left']) !!}
                        @break
                    @default
                        <td colspan="{{ $full }}"></td>
                @endswitch
            </tr>
        @endforeach
    </table>
@empty
    <div class="empty">{{ __('home.ct_list_pdf_empty') }}</div>
@endforelse

@if(count($groups) > 1)
    <div class="grand">{{ __('home.ct_list_pdf_grand_total') }}: {{ $total }}</div>
@endif

</body>
</html>
