{{-- تعبئة استبيانٍ مبني — على قالب البوابة وستايل فوراماتها (مجرَّبان على الموبايل)، بلون الذهبي. --}}
@php
    use App\Support\Surveys\QuestionTypes;
    $survey = $this->survey;
    $number = 0;
@endphp

@push('styles')
@include('livewire.feedback.includes.form-styles')
<style>
.fb-main{--accent:var(--gold);--accent-strong:var(--gold-dark);--accent-tint:var(--rating-tint)}
/* المختار يُلوَّن من الـCSS بلا انتظار السيرفر مع كل نقرة */
.pill:has(input:checked){border-color:var(--accent);background:var(--accent-tint)}
.pill:has(input:checked) .tick{border-color:var(--accent)}
.pill:has(input:checked) .tick::after{transform:scale(1)}
.chip:has(input:checked){border-color:var(--accent);background:var(--accent-tint)}
.chip:has(input:checked) .box{background:var(--accent);border-color:var(--accent)}
.chip:has(input:checked) .box svg{opacity:1;transform:none}
.pill:has(input:focus-visible),.chip:has(input:focus-visible){outline:2px solid var(--accent);outline-offset:2px}
.q{padding:16px 0;border-bottom:1px solid var(--line)}
.q:first-child{padding-top:0}
.q:last-child{border-bottom:none;padding-bottom:0}
.q-label{font-size:14px;font-weight:600;line-height:1.75;color:var(--ink);margin-bottom:4px}
.q-label .n{color:var(--ink-soft);font-weight:500;margin-inline-end:4px}
.q-label .req{color:var(--danger);margin-inline-start:2px}
.q-label .opt{font-weight:400;color:var(--ink-soft);font-size:12px;margin-inline-start:4px}
.q-help{font-size:12.5px;color:var(--ink-soft);line-height:1.7;margin-bottom:8px}
.q-body{margin-top:8px}
.q .err{margin-top:8px}
.sv-sec{margin-top:26px;padding-top:4px}
.sv-sec h2{font-family:'Reem Kufi',sans-serif;font-size:16px;font-weight:600;color:var(--ink);display:flex;align-items:center;gap:10px}
.sv-sec h2::before{content:"";width:4px;height:18px;border-radius:99px;background:var(--accent)}
.sv-sec p{font-size:12.5px;color:var(--ink-soft);margin-top:4px;line-height:1.7}
.stars-input{display:flex;gap:4px}
.stars-input .star{background:none;border:none;padding:5px;cursor:pointer;line-height:0;color:var(--line);transition:transform .12s}
.stars-input .star svg{width:30px;height:30px;fill:currentColor;display:block}
.stars-input .star.on{color:var(--accent)}
.scale{display:grid;grid-template-columns:repeat(11,1fr);gap:6px}
.scale label{position:relative;display:grid;place-items:center;height:42px;border-radius:10px;
  border:1px solid var(--line);background:var(--paper);font-size:14px;font-weight:600;color:var(--ink);cursor:pointer;transition:.16s}
.scale input{position:absolute;opacity:0;pointer-events:none}
.scale label:has(input:checked){background:var(--accent);border-color:var(--accent);color:#fff}
.scale-ends{margin-top:7px;display:flex;justify-content:space-between;font-size:11.5px;color:var(--ink-soft)}
.sv-banner{margin-bottom:16px;font-size:13px;line-height:1.8;border-radius:12px;padding:11px 15px;
  background:var(--info-tint);color:var(--ink);border:1px solid color-mix(in srgb,var(--info) 35%,var(--line))}
.sv-banner b{color:var(--info)}
.sv-closed{text-align:center;padding:34px 24px}
.sv-closed h2{font-family:'Reem Kufi',sans-serif;font-size:20px;color:var(--ink)}
.sv-closed p{margin-top:8px;font-size:13.5px;color:var(--ink-soft);line-height:1.8}
@media (max-width:520px){.scale{grid-template-columns:repeat(6,1fr)}}
</style>
@endpush

<main class="fb-main">
<div class="fb-wrap">

  <div class="fb-hero">
    {{-- رجوعٌ بلا إرسال: الداخلي إلى «استبيانات مطلوبة منك» والمعاينة إلى صفحة البناء.
         ⚠️ بلا wire:navigate — الوجهة بقالب النظام، وهذا القالب بلا أصوله فتظهر بلا تنسيق --}}
    @unless($public)
      <a class="fb-back" href="{{ $preview ? route('surveys.edit', $survey) : route('my-surveys') }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
        {{ $preview ? __('home.sv_back_to_builder') : __('home.sv_back_to_mine') }}
      </a>
    @endunless
    {{-- الرجوع للبوابة: للاستبيان العام المعلَّم «يظهر في بوابة المقرات» والبوابة مفتوحة — ولو دخل بلينكه الخاص (نفس قاعدة الاستبيانين الثابتين) --}}
    @include('livewire.offices-portal.back-link')
    <div class="eyebrow">{{ $preview ? __('home.sv_fill_preview_eyebrow') : __('home.sv_fill_eyebrow') }}</div>
    <h1>{{ $survey->title }}</h1>
    @if($survey->intro)<p class="lead" style="white-space:pre-line">{{ $survey->intro }}</p>@endif
  </div>

  @if($preview)
    <div class="sv-banner">{{ __('home.sv_fill_preview_note') }}</div>
  @endif

@if(! $this->isOpen() && ! $submitted)
  <div class="fb-card sv-closed">
    <h2>{{ __('home.sv_fill_closed_title') }}</h2>
    <p>{{ __('home.sv_fill_closed_text') }}</p>
  </div>

@elseif($submitted)
  <div class="fb-card thanks">
    <div class="ic">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
    </div>
    <h2>{{ $preview ? __('home.sv_fill_preview_ok') : __('home.sv_fill_thanks') }}</h2>
    <p>{{ $preview ? __('home.sv_fill_preview_ok_text') : __('home.sv_fill_thanks_text') }}</p>
    <div class="actions">
      @if($preview || $survey->dedupe !== 'device')
        <button type="button" wire:click="another" class="also" style="cursor:pointer">
          {{ $survey->dedupe === 'office' ? __('home.sv_fill_another_office') : __('home.sv_fill_another') }}
        </button>
      @endif
      @if(! $public && ! $preview)
        <a href="{{ route('my-surveys') }}" class="back">{{ __('home.sv_back_to_mine') }}</a>
      @endif
      @if($portalUrl = $this->portalUrl())
        <a href="{{ $portalUrl }}" style="display:inline-flex;align-items:center;gap:7px;font-size:15px;font-weight:700;color:var(--accent-strong);background:var(--accent-tint);border:1.5px solid var(--accent);border-radius:999px;padding:7px 18px;text-decoration:none">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="width:17px;height:17px"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
          {{ __('home.op_back_to_portal') }}
        </a>
      @endif
    </div>
  </div>

@elseif($this->alreadySubmitted())
  <div class="fb-card sv-closed">
    <h2>{{ __('home.sv_fill_already_title') }}</h2>
    <p>{{ __('home.sv_fill_already') }}</p>
  </div>

@else
<form wire:submit="submit" class="fb-card" novalidate>

  {{-- honeypot --}}
  <div aria-hidden="true" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0">
    <label>Website</label>
    <input type="text" tabindex="-1" autocomplete="off" wire:model="website" />
  </div>

  {{-- ===== المحافظة ثم المقر (الأسماء تتكرر بين المحافظات) ===== --}}
  @if($survey->asksOffice())
  <div class="sec" style="margin-top:0">
    <div class="field">
      <label>{{ __('home.sv_governorate') }} <span class="req">*</span></label>
      <select class="inp" wire:model.live="governorate_id">
        <option value="">{{ __('home.sv_choose_governorate') }}</option>
        @foreach($this->governorates as $gov)
          <option value="{{ $gov->id }}">{{ $gov->name }}</option>
        @endforeach
      </select>
      @error('governorate_id')<p class="err">{{ $message }}</p>@enderror
    </div>
    @php($chosenOffice = $office_id ? $this->offices->firstWhere('id', (int) $office_id) : null)
    <div class="field combo" wire:key="sv-office-combo"
         x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
      <label>{{ __('home.sv_office') }} <span class="req">*</span></label>
      <button type="button" class="inp combo-btn" @disabled(! $governorate_id)
              @click="open = ! open; if (open) $nextTick(() => $refs.q.focus())">
        <span class="{{ $chosenOffice ? '' : 'ph' }}">{{ $chosenOffice?->name ?? ($governorate_id ? __('home.sv_choose_office') : __('home.sv_choose_governorate_first')) }}</span>
      </button>
      <div class="combo-panel" x-show="open" x-cloak>
        <input x-ref="q" type="text" class="inp combo-search" wire:model.live.debounce.300ms="officeSearch"
               placeholder="{{ __('home.sv_search_office') }}" autocomplete="off" />
        <ul class="combo-list">
          @forelse($this->offices as $office)
            <li wire:key="sv-office-opt-{{ $office->id }}">
              <button type="button" class="{{ (int) $office_id === $office->id ? 'sel' : '' }}"
                      wire:click="$set('office_id', {{ $office->id }})" @click="open = false">{{ $office->name }}</button>
            </li>
          @empty
            <li class="combo-empty">{{ __('home.sv_no_office_match') }}</li>
          @endforelse
        </ul>
      </div>
      @error('office_id')<p class="err">{{ $message }}</p>@enderror
    </div>
  </div>

  @if($prefilledOn)
    <div class="sv-banner" style="margin-top:18px" wire:key="sv-prefill-{{ $office_id }}">
      {!! __('home.sv_fill_prefilled', ['date' => '<b dir="ltr">'.e($prefilledOn).'</b>']) !!}
    </div>
  @endif
  @endif

  {{-- ===== اسم القائم بالزيارة وتاريخها — بعد المقر وقبل الأسئلة (إن فُعِّلا) ===== --}}
  @if($survey->asks_name || $survey->asks_visit_date)
  <div class="sec" style="margin-top:{{ $survey->asksOffice() ? '18px' : '0' }}">
    @if($survey->asks_name)
      <div class="field">
        <label>{{ __('home.sv_name_question') }} <span class="req">*</span></label>
        <input type="text" class="inp" wire:model="respondent_name" maxlength="100" autocomplete="name" />
        @error('respondent_name')<p class="err">{{ $message }}</p>@enderror
      </div>
    @endif
    @if($survey->asks_visit_date)
      <div class="field">
        <label>{{ __('home.sv_visit_date_question') }} <span class="req">*</span></label>
        <input type="date" class="inp" wire:model="visited_on" max="{{ \App\Support\LocalTime::at(now())->format('Y-m-d') }}" style="max-width:220px" />
        @error('visited_on')<p class="err">{{ $message }}</p>@enderror
      </div>
    @endif
  </div>
  @endif

  {{-- ===== الأسئلة ===== --}}
  {{-- الهامش صريح: حقل المصيدة أول عنصر في الفورم فلا تنطبق قاعدة `.sec:first-child` --}}
  <div class="sec" style="margin-top:{{ $survey->asksOffice() || $survey->asks_name || $survey->asks_visit_date ? '18px' : '0' }}">
  @foreach($this->questions as $question)
    @php($key = 'q'.$question->id)
    @if($question->type === QuestionTypes::SECTION)
      <div class="sv-sec" wire:key="sv-{{ $key }}">
        <h2>{{ $question->label }}</h2>
        @if($question->help)<p>{{ $question->help }}</p>@endif
      </div>
      @continue
    @endif
    @php($number++)
    <div class="q" wire:key="sv-{{ $key }}">
      <div class="q-label">
        <span class="n">{{ $number }}.</span>{{ $question->label }}
        {{-- الرقم الفارغ يُحسب صفراً فلا «إجباري» ولا «اختياري» (القديم المعلَّم إجبارياً يُحفظ ٠ كذلك) --}}
        @if($question->type === QuestionTypes::NUMBER)
          {{-- بلا علامة --}}
        @elseif($question->required)<span class="req">*</span>@else<span class="opt">({{ __('home.sv_optional') }})</span>@endif
        @if($question->type === QuestionTypes::MULTI)<span class="opt">({{ __('home.sv_fill_pick_any') }})</span>@endif
      </div>
      @if($question->help)<div class="q-help">{{ $question->help }}</div>@endif

      <div class="q-body">
      @switch($question->type)
        @case(QuestionTypes::TEXT)
          <div class="field"><input type="text" class="inp" wire:model="answers.{{ $key }}" maxlength="{{ QuestionTypes::MAX_TEXT }}" /></div>
          @break
        @case(QuestionTypes::TEXTAREA)
          <div class="field"><textarea class="inp" rows="4" wire:model="answers.{{ $key }}" maxlength="{{ QuestionTypes::MAX_TEXTAREA }}"></textarea></div>
          @break
        @case(QuestionTypes::NUMBER)
          {{-- أرقامٌ وحدها من أول حرف (العربية تتحوّل، وفاصلةٌ عشرية واحدة) — oninput لا x-data: الحقل فيه wire:model --}}
          <div class="field"><input type="text" inputmode="decimal" class="inp" wire:model="answers.{{ $key }}" oninput="this.value = svNumberOnly(this.value)" placeholder="0" style="max-width:220px" /></div>
          @break
        @case(QuestionTypes::DATE)
          <div class="field"><input type="date" class="inp" wire:model="answers.{{ $key }}" style="max-width:220px" /></div>
          @break
        @case(QuestionTypes::SINGLE)
          <div class="pills">
            @foreach($question->options ?? [] as $option)
              <label class="pill" wire:key="sv-{{ $key }}-{{ $option['key'] }}">
                <input type="radio" wire:model="answers.{{ $key }}" value="{{ $option['key'] }}" />
                <span class="tick"></span>{{ $option['label'] }}
              </label>
            @endforeach
          </div>
          @break
        @case(QuestionTypes::DROPDOWN)
          <div class="field">
            <select class="inp" wire:model="answers.{{ $key }}">
              <option value="">{{ __('home.sv_fill_choose') }}</option>
              @foreach($question->options ?? [] as $option)
                <option value="{{ $option['key'] }}">{{ $option['label'] }}</option>
              @endforeach
            </select>
          </div>
          @break
        @case(QuestionTypes::MULTI)
          <div class="chips">
            @foreach($question->options ?? [] as $option)
              <label class="chip" wire:key="sv-{{ $key }}-{{ $option['key'] }}">
                <input type="checkbox" wire:model="answers.{{ $key }}" value="{{ $option['key'] }}" />
                <span class="box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg></span>
                {{ $option['label'] }}
              </label>
            @endforeach
          </div>
          @break
        @case(QuestionTypes::STARS)
          <div class="stars-input" x-data="{ v: $wire.entangle('answers.{{ $key }}'), hover: 0 }" @mouseleave="hover = 0" role="radiogroup">
            <template x-for="i in {{ QuestionTypes::STARS_MAX }}" :key="i">
              <button type="button" class="star" :class="(hover || parseInt(v) || 0) >= i ? 'on' : ''"
                      @mouseenter="hover = i" @click="v = (parseInt(v) === i && {{ $question->required ? 'false' : 'true' }}) ? '' : i"
                      :aria-label="i + ' / {{ QuestionTypes::STARS_MAX }}'">
                <svg viewBox="0 0 24 24"><path d="M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8L4.5 9.2l5.9-.9Z"/></svg>
              </button>
            </template>
          </div>
          @break
        @case(QuestionTypes::SCALE)
          <div class="scale" role="radiogroup">
            @for($i = 0; $i <= QuestionTypes::SCALE_MAX; $i++)
              <label wire:key="sv-{{ $key }}-{{ $i }}">
                <input type="radio" wire:model="answers.{{ $key }}" value="{{ $i }}" />{{ $i }}
              </label>
            @endfor
          </div>
          <div class="scale-ends"><span>{{ __('home.sv_scale_low') }}</span><span>{{ __('home.sv_scale_high') }}</span></div>
          @break
      @endswitch
      </div>
      @error('answers.'.$key)<p class="err">{{ $message }}</p>@enderror
      @error('answers.'.$key.'.*')<p class="err">{{ $message }}</p>@enderror
    </div>
  @endforeach
  </div>

  @if($errors->any())
    <p class="gate-error">{{ $errors->first('form') ?: __('home.sv_fill_fix_errors') }}</p>
  @endif

  <button type="submit" class="submit-btn" wire:loading.attr="disabled" wire:target="submit">{{ $preview ? __('home.sv_fill_check') : __('home.sv_fill_submit') }}</button>
</form>
@endif

</div>

{{-- keepalive: يجدد الـ snapshot والـ CSRF كل 10 دقائق --}}
<div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" style="display:none"></div>

{{-- داخل <main>: المكوّن جذرٌ واحد --}}
<script>
// خانة الرقم: الأرقام العربية/الفارسية ← إنجليزية، و«٫» فاصلة عشرية، ثم يُحذف كل ما ليس رقماً وتبقى فاصلةٌ واحدة
function svNumberOnly(v) {
  v = String(v)
    .replace(/[٠-٩]/g, d => d.charCodeAt(0) - 0x0660)
    .replace(/[۰-۹]/g, d => d.charCodeAt(0) - 0x06F0)
    .replace(/[٫,]/g, '.')
    .replace(/[^0-9.]/g, '');
  const dot = v.indexOf('.');
  return dot === -1 ? v : v.slice(0, dot + 1) + v.slice(dot + 1).replace(/\./g, '');
}
</script>
</main>
