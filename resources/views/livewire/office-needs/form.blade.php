{{-- استبيان احتياجات المقرات — على قالب البوابة وستايل فورم البحث الميداني (مجرَّبان على الموبايل)، بلون الذهبي. --}}
@push('styles')
@include('livewire.feedback.includes.form-styles')
<style>
.fb-main{--accent:var(--gold);--accent-strong:var(--gold-dark);--accent-tint:var(--rating-tint)}
/* المعلَّم يُلوَّن من الـCSS بلا انتظار السيرفر مع كل نقرة */
.chip:has(input:checked){border-color:var(--accent);background:var(--accent-tint)}
.chip:has(input:checked) .box{background:var(--accent);border-color:var(--accent)}
.chip:has(input:checked) .box svg{opacity:1;transform:none}
.chip:has(input:focus-visible){outline:2px solid var(--accent);outline-offset:2px}
.nd-counts{display:grid;grid-template-columns:1fr 1fr;gap:9px}
.nd-counts label{display:flex;align-items:center;justify-content:space-between;gap:8px;border:1px solid var(--line);
  border-radius:12px;padding:6px 6px 6px 8px;padding-inline-start:12px;font-size:13px;font-weight:600;color:var(--ink);background:var(--paper)}
.nd-counts input{width:58px;flex:none;text-align:center;padding:8px 6px}
.nd-total{margin-top:10px;display:flex;justify-content:space-between;background:var(--accent-tint);border-radius:12px;
  padding:10px 14px;font-weight:700;color:var(--accent-strong)}
.nd-prefill{margin-top:24px;font-size:13.5px;line-height:1.8;color:var(--ink);background:var(--accent-tint);
  border:1px solid color-mix(in srgb,var(--accent) 40%,var(--line));border-radius:12px;padding:12px 15px}
.nd-prefill b{color:var(--accent-strong)}
.nd-closed{text-align:center;padding:34px 24px}
.nd-closed h2{font-family:'Reem Kufi',sans-serif;font-size:20px;color:var(--ink)}
.nd-closed p{margin-top:8px;font-size:13.5px;color:var(--ink-soft);line-height:1.8}
</style>
@endpush

<main class="fb-main">
<div class="fb-wrap">

  <div class="fb-hero">
    <div class="eyebrow">{{ __('home.nd_eyebrow') }}</div>
    <h1>{{ __('home.nd_form_title') }}</h1>
    <p class="lead">{{ __('home.nd_lead') }}</p>
  </div>

@if(! $this->isOpen() && ! $submitted)
  <div class="fb-card nd-closed">
    <h2>{{ __('home.nd_closed_title') }}</h2>
    <p>{{ __('home.nd_closed_text') }}</p>
  </div>

@elseif($submitted)
  <div class="fb-card thanks">
    <div class="ic">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
    </div>
    <h2>{{ __('home.nd_thanks_title') }}</h2>
    <p>{{ __('home.nd_thanks_text') }}</p>
    <div class="actions">
      <button type="button" wire:click="another" class="also" style="cursor:pointer">{{ __('home.nd_another') }}</button>
    </div>
  </div>

@else
<form wire:submit="submit" class="fb-card" novalidate>

  {{-- honeypot --}}
  <div aria-hidden="true" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0">
    <label>Website</label>
    <input type="text" tabindex="-1" autocomplete="off" wire:model="website" />
  </div>

  {{-- ===== البيانات (الخانات الخمس الإجبارية) ===== --}}
  <div class="sec">
    <div class="sec-head"><span class="bar"></span><h2>{{ __('home.nd_sec_basic') }}</h2></div>
    <div class="field">
      <label>{{ __('home.nd_name') }} <span class="req">*</span></label>
      <input type="text" class="inp" wire:model="name" autocomplete="name" />
      @error('name')<p class="err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
      <label>{{ __('home.nd_reported_on') }} <span class="req">*</span></label>
      <input type="date" class="inp" wire:model="reported_on" max="{{ \App\Support\LocalTime::at(now())->format('Y-m-d') }}" />
      @error('reported_on')<p class="err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
      <label>{{ __('home.nd_governorate') }} <span class="req">*</span></label>
      <select class="inp" wire:model.live="governorate_id">
        <option value="">{{ __('home.nd_choose_governorate') }}</option>
        @foreach($this->governorates as $gov)
          <option value="{{ $gov->id }}">{{ $gov->name }}</option>
        @endforeach
      </select>
      @error('governorate_id')<p class="err">{{ $message }}</p>@enderror
    </div>
    {{-- المقر بعد المحافظة (الأسماء تتكرر بين المحافظات)، ببحثٍ في السيرفر بـArabicText --}}
    @php($chosenOffice = $office_id ? $this->offices->firstWhere('id', (int) $office_id) : null)
    <div class="field combo" wire:key="office-combo"
         x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
      <label>{{ __('home.nd_office') }} <span class="req">*</span></label>
      <button type="button" class="inp combo-btn" @disabled(! $governorate_id)
              @click="open = ! open; if (open) $nextTick(() => $refs.q.focus())">
        <span class="{{ $chosenOffice ? '' : 'ph' }}">{{ $chosenOffice?->name ?? ($governorate_id ? __('home.nd_choose_office') : __('home.nd_choose_governorate_first')) }}</span>
      </button>
      <div class="combo-panel" x-show="open" x-cloak>
        <input x-ref="q" type="text" class="inp combo-search" wire:model.live.debounce.300ms="officeSearch"
               placeholder="{{ __('home.nd_search_office') }}" autocomplete="off" />
        <ul class="combo-list">
          @forelse($this->offices as $office)
            <li wire:key="office-opt-{{ $office->id }}">
              <button type="button" class="{{ (int) $office_id === $office->id ? 'sel' : '' }}"
                      wire:click="$set('office_id', {{ $office->id }})" @click="open = false">{{ $office->name }}</button>
            </li>
          @empty
            <li class="combo-empty">{{ __('home.nd_no_office_match') }}</li>
          @endforelse
        </ul>
      </div>
      @error('office_id')<p class="err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
      <label>{{ __('home.nd_address') }} <span class="req">*</span></label>
      <textarea class="inp" rows="2" wire:model="address"></textarea>
      @error('address')<p class="err">{{ $message }}</p>@enderror
    </div>
  </div>

  {{-- عُبّئ من الاستبيان السابق للمقر — تنبيهٌ لئلا يُرسَل كما هو بلا مراجعة --}}
  @if($prefilledFrom)
    <div class="nd-prefill" wire:key="nd-prefill-{{ $office_id }}">
      {!! __('home.nd_prefilled', ['date' => '<b dir="ltr">'.e($prefilledFrom['date']).'</b>', 'name' => '<b>'.e($prefilledFrom['name']).'</b>']) !!}
    </div>
  @endif

  {{-- ===== الاحتياجات الإنشائية (اختيارٌ متعدد) ===== --}}
  <div class="sec">
    <div class="sec-head"><span class="bar"></span><h2>{{ __('home.nd_sec_construction') }} <span class="h2-opt">({{ __('home.nd_pick_any') }})</span></h2></div>
    <div class="chips">
      @foreach(\App\Models\OfficeNeed::CONSTRUCTION as $column => $label)
        <label class="chip" wire:key="nd-{{ $column }}">
          <input type="checkbox" wire:model="construction.{{ $column }}" />
          <span class="box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg></span>
          {{ $label }}
        </label>
      @endforeach
    </div>
  </div>

  {{-- ===== الأثاث والأجهزة — عددٌ لكل صنف؛ الإجمالي من $wire.counts (لا x-data على حقلٍ فيه wire:model) ===== --}}
  @foreach(['nd_sec_furniture' => \App\Models\OfficeNeed::FURNITURE, 'nd_sec_devices' => \App\Models\OfficeNeed::DEVICES] as $secKey => $group)
  <div class="sec" x-data="{ cols: @js(array_keys($group)) }">
    <div class="sec-head"><span class="bar"></span><h2>{{ __('home.'.$secKey) }} <span class="h2-opt">({{ __('home.nd_count_hint') }})</span></h2></div>
    <div class="nd-counts">
      @foreach($group as $column => $label)
        <label wire:key="nd-{{ $column }}">{{ $label }}
          <input type="text" inputmode="numeric" maxlength="3" class="inp" wire:model="counts.{{ $column }}" oninput="this.value = digitsOnly(this.value)" />
        </label>
      @endforeach
    </div>
    <div class="nd-total"><span>{{ __('home.nd_total') }}</span><span x-text="cols.reduce((s, c) => s + (parseInt(($wire.counts || {})[c]) || 0), 0)"></span></div>
    @foreach(array_keys($group) as $column)
      @error('counts.'.$column)<p class="err">{{ $message }}</p>@enderror
    @endforeach
  </div>
  @endforeach

  {{-- ===== الملاحظات ===== --}}
  <div class="sec">
    <div class="sec-head"><span class="bar"></span><h2>{{ __('home.nd_notes') }} <span class="h2-opt">({{ __('home.nd_optional') }})</span></h2></div>
    <div class="field">
      <textarea class="inp" rows="4" wire:model="notes"></textarea>
      @error('notes')<p class="err">{{ $message }}</p>@enderror
    </div>
  </div>

  @if($errors->any())
    <p class="gate-error">{{ $errors->first('link') ?: __('home.nd_fix_errors') }}</p>
  @endif

  <button type="submit" class="submit-btn" wire:loading.attr="disabled" wire:target="submit">{{ __('home.nd_submit') }}</button>
</form>
@endif

</div>

{{-- keepalive: يجدد الـ snapshot والـ CSRF كل 10 دقائق --}}
<div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" style="display:none"></div>
</main>
