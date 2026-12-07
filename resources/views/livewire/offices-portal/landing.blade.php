{{-- بوابة المقرات — كارتٌ لكل استبيانٍ مفتوح، على قالب البوابة العامة وبطابع كروت رأي المواطن --}}
@push('styles')
@include('livewire.feedback.includes.form-styles')
<style>
.fb-main{--accent:var(--gold);--accent-strong:var(--gold-dark);--accent-tint:var(--rating-tint)}
.op-cards{display:grid;gap:12px}
.op-card{--c:var(--gold);--tint:var(--rating-tint);position:relative;display:flex;align-items:center;gap:14px;
  background:var(--paper-2);border:1px solid var(--line);border-radius:18px;padding:16px;text-decoration:none;color:inherit;
  box-shadow:var(--shadow);overflow:hidden;transition:transform .28s cubic-bezier(.2,.7,.2,1),box-shadow .28s,border-color .28s}
.op-card::before{content:"";position:absolute;top:0;bottom:0;inset-inline-start:0;width:4px;background:var(--c)}
.op-card:hover,.op-card:focus-visible{transform:translateY(-3px);box-shadow:var(--shadow-hover);
  border-color:color-mix(in srgb,var(--c) 55%,var(--line));outline:none}
.op-card .ic{width:50px;height:50px;flex:none;border-radius:15px;background:var(--tint);color:var(--c);display:grid;place-items:center}
.op-card .ic svg{width:26px;height:26px}
.op-card .body{flex:1;min-width:0}
.op-card h3{font-family:'Reem Kufi',sans-serif;font-weight:600;font-size:17px;color:var(--ink)}
.op-card p{margin-top:3px;font-size:12.5px;font-weight:300;line-height:1.65;color:color-mix(in srgb,var(--ink-soft) 65%,var(--ink))}
.op-card .go{flex:none;color:var(--c)}
.op-card .go svg{width:18px;height:18px}
.op-empty{text-align:center;padding:34px 24px}
.op-empty h2{font-family:'Reem Kufi',sans-serif;font-size:20px;color:var(--ink)}
.op-empty p{margin-top:8px;font-size:13.5px;color:var(--ink-soft);line-height:1.8}
</style>
@endpush

<main class="fb-main">
<div class="fb-wrap">

  <div class="fb-hero">
    <div class="eyebrow">{{ __('home.op_eyebrow') }}</div>
    <h1>{{ __('home.op_heading') }}</h1>
    @if($open && $surveys->isNotEmpty())
      <p class="lead">{{ __('home.op_lead') }}</p>
    @endif
  </div>

@if(! $open)
  <div class="fb-card op-empty">
    <h2>{{ __('home.op_closed_title') }}</h2>
    <p>{{ __('home.op_closed_text') }}</p>
  </div>

@elseif($surveys->isEmpty() && $built->isEmpty())
  <div class="fb-card op-empty">
    <h2>{{ __('home.op_none_title') }}</h2>
    <p>{{ __('home.op_none_text') }}</p>
  </div>

@else
  <div class="op-cards">
    @if($surveys->has('field-visit'))
      <a href="{{ $surveys['field-visit'] }}" class="op-card">
        <div class="ic">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
        </div>
        <div class="body">
          <h3>{{ __('home.op_card_field_visit') }}</h3>
          <p>{{ __('home.op_card_field_visit_text') }}</p>
        </div>
        <span class="go"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg></span>
      </a>
    @endif

    @if($surveys->has('office-needs'))
      <a href="{{ $surveys['office-needs'] }}" class="op-card" style="--c:var(--info);--tint:var(--info-tint)">
        <div class="ic">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h18M3 12h18M3 17h12"/></svg>
        </div>
        <div class="body">
          <h3>{{ __('home.op_card_needs') }}</h3>
          <p>{{ __('home.op_card_needs_text') }}</p>
        </div>
        <span class="go"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg></span>
      </a>
    @endif

    {{-- الاستبيانات المبنية (منشئ الاستبيانات) — كارتٌ لكلٍّ بعد الكارتين، ولونها teal لتتفرّق عنهما --}}
    @foreach($built as $survey)
      <a href="{{ route('surveys.public', $survey->token) }}" class="op-card" style="--c:var(--suggestion);--tint:var(--suggestion-tint)" wire:key="op-built-{{ $survey->id }}">
        <div class="ic">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12h6M9 16h6M9 8h6"/><rect x="4" y="3" width="16" height="18" rx="2"/></svg>
        </div>
        <div class="body">
          <h3>{{ $survey->title }}</h3>
          @if($survey->intro)<p style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">{{ $survey->intro }}</p>@endif
        </div>
        <span class="go"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg></span>
      </a>
    @endforeach
  </div>
@endif

</div>
</main>
