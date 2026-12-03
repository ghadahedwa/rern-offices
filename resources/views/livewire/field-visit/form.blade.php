{{-- فورم البحث الميداني — على قالب البوابة العامة وستايل فورماتها (مجرَّبان على الموبايل)، بلون الذهبي. --}}
@push('styles')
@include('livewire.feedback.includes.form-styles')
<style>
.fb-main{--accent:var(--gold);--accent-strong:var(--gold-dark);--accent-tint:var(--rating-tint)}
/* الاختيارات أزرارٌ ظاهرة (نقرة إبهام) — المختار يُلوَّن من الـCSS بلا طلبٍ للسيرفر مع كل نقرة */
.fv-opts{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.fv-opts.c3{grid-template-columns:1fr 1fr 1fr}
.fv-opts .pill{justify-content:center;text-align:center;padding:10px 6px;font-size:13.5px;line-height:1.45}
.fv-opts .pill .tick{display:none}
.fv-opts .pill:has(input:checked){border-color:var(--accent);background:var(--accent-tint);color:var(--accent-strong);font-weight:700}
.fv-opts .pill:has(input:focus-visible){outline:2px solid var(--accent);outline-offset:2px}
.field label .n{color:var(--accent-strong);font-weight:700;margin-inline-end:5px}
.fv-type{display:inline-block;margin-top:8px;font-size:12.5px;color:var(--ink-soft);background:var(--paper);
  border:1px solid var(--line);border-radius:999px;padding:4px 12px}
.fv-type b{color:var(--ink)}
.fv-staff{display:grid;grid-template-columns:1fr 1fr;gap:9px}
.fv-staff label{display:flex;align-items:center;justify-content:space-between;gap:8px;border:1px solid var(--line);
  border-radius:12px;padding:6px 6px 6px 8px;padding-inline-start:12px;font-size:13px;font-weight:600;color:var(--ink);background:var(--paper)}
.fv-staff input{width:54px;flex:none;text-align:center;padding:8px 6px}
.fv-total{margin-top:10px;display:flex;justify-content:space-between;background:var(--accent-tint);border-radius:12px;
  padding:10px 14px;font-weight:700;color:var(--accent-strong)}
.fv-prefill{margin-top:24px;font-size:13.5px;line-height:1.8;color:var(--ink);background:var(--accent-tint);
  border:1px solid color-mix(in srgb,var(--accent) 40%,var(--line));border-radius:12px;padding:12px 15px}
.fv-prefill b{color:var(--accent-strong)}
.fv-closed{text-align:center;padding:34px 24px}
.fv-closed h2{font-family:'Reem Kufi',sans-serif;font-size:20px;color:var(--ink)}
.fv-closed p{margin-top:8px;font-size:13.5px;color:var(--ink-soft);line-height:1.8}
@media (max-width:520px){
  .fv-opts .pill{font-size:13px}
  .fv-staff{grid-template-columns:1fr 1fr}
}
</style>
@endpush

@php($choices = \App\Models\FieldVisit::CHOICES)

<main class="fb-main">
<div class="fb-wrap">

  @include('livewire.offices-portal.back-link')

  <div class="fb-hero">
    <div class="eyebrow">{{ __('home.fv_eyebrow') }}</div>
    <h1>{{ __('home.fv_form_title') }}</h1>
    <p class="lead">{{ __('home.fv_lead') }}</p>
  </div>

@if(! $this->isOpen() && ! $submitted)
  <div class="fb-card fv-closed">
    <h2>{{ __('home.fv_closed_title') }}</h2>
    <p>{{ __('home.fv_closed_text') }}</p>
  </div>

@elseif($submitted)
  <div class="fb-card thanks">
    <div class="ic">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
    </div>
    <h2>{{ __('home.fv_thanks_title') }}</h2>
    <p>{{ __('home.fv_thanks_text') }}</p>
    @include('livewire.offices-portal.thanks-actions', ['otherLabel' => __('home.op_go_needs'), 'anotherLabel' => __('home.fv_another')])
  </div>

@else
<form wire:submit="submit" class="fb-card" novalidate>

  {{-- honeypot --}}
  <div aria-hidden="true" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0">
    <label>Website</label>
    <input type="text" tabindex="-1" autocomplete="off" wire:model="website" />
  </div>

  {{-- ===== القائم بالزيارة ===== --}}
  <div class="sec">
    <div class="sec-head"><span class="bar"></span><h2>{{ __('home.fv_sec_visitor') }}</h2></div>
    <div class="field">
      <label>{{ __('home.fv_name') }} <span class="req">*</span></label>
      <input type="text" class="inp" wire:model="name" autocomplete="name" />
      @error('name')<p class="err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
      <label>{{ __('home.fv_visited_on') }} <span class="req">*</span></label>
      <input type="date" class="inp" wire:model="visited_on" max="{{ \App\Support\LocalTime::at(now())->format('Y-m-d') }}" />
      @error('visited_on')<p class="err">{{ $message }}</p>@enderror
    </div>
  </div>

  {{-- ===== المقر (البنود ١ · ٢ · ٣) ===== --}}
  <div class="sec">
    <div class="sec-head"><span class="bar"></span><h2>{{ __('home.fv_sec_office') }}</h2></div>
    <div class="field">
      <label><span class="n">1</span>{{ __('home.fv_governorate') }} <span class="req">*</span></label>
      <select class="inp" wire:model.live="governorate_id">
        <option value="">{{ __('home.fv_choose_governorate') }}</option>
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
      <label><span class="n">2</span>{{ __('home.fv_office') }} <span class="req">*</span></label>
      <button type="button" class="inp combo-btn" @disabled(! $governorate_id)
              @click="open = ! open; if (open) $nextTick(() => $refs.q.focus())">
        <span class="{{ $chosenOffice ? '' : 'ph' }}">{{ $chosenOffice?->name ?? ($governorate_id ? __('home.fv_choose_office') : __('home.fv_choose_governorate_first')) }}</span>
      </button>
      <div class="combo-panel" x-show="open" x-cloak>
        <input x-ref="q" type="text" class="inp combo-search" wire:model.live.debounce.300ms="officeSearch"
               placeholder="{{ __('home.fv_search_office') }}" autocomplete="off" />
        <ul class="combo-list">
          @forelse($this->offices as $office)
            <li wire:key="office-opt-{{ $office->id }}">
              <button type="button" class="{{ (int) $office_id === $office->id ? 'sel' : '' }}"
                      wire:click="$set('office_id', {{ $office->id }})" @click="open = false">{{ $office->name }}</button>
            </li>
          @empty
            <li class="combo-empty">{{ __('home.fv_no_office_match') }}</li>
          @endforelse
        </ul>
      </div>
      @if($this->officeType)
        <div class="fv-type"><span class="n" style="color:var(--accent-strong);font-weight:700">3</span> {{ __('home.fv_office_type') }}: <b>{{ $this->officeType }}</b></div>
      @endif
      @error('office_id')<p class="err">{{ $message }}</p>@enderror
    </div>
  </div>

  {{-- عُبّئ من آخر زيارة للمقر — تنبيهٌ لئلا يُرسَل التقرير القديم كما هو بلا مراجعة --}}
  @if($prefilledFrom)
    <div class="fv-prefill" wire:key="fv-prefill-{{ $office_id }}">
      {!! __('home.fv_prefilled', ['date' => '<b dir="ltr">'.e($prefilledFrom['date']).'</b>', 'name' => '<b>'.e($prefilledFrom['name']).'</b>']) !!}
    </div>
  @endif

  {{-- ===== البنود ===== --}}
  @foreach([
      'fv_sec_condition' => ['structural', 'cleanliness', 'archive'],
      'fv_sec_service'   => ['work_schedule', 'citizen_treatment', 'qr_code', 'processing_speed', 'e_booking', 'shift_transfer'],
  ] as $secKey => $columns)
  <div class="sec">
    <div class="sec-head"><span class="bar"></span><h2>{{ __('home.'.$secKey) }}</h2></div>
    @foreach($columns as $column)
      @php([$number, $label, $options] = $choices[$column])
      <div class="field" wire:key="fv-{{ $column }}">
        <label><span class="n">{{ $number }}</span>{{ $label }} <span class="req">*</span></label>
        <div class="fv-opts {{ count($options) === 3 ? 'c3' : '' }}">
          @foreach($options as $value => $optionLabel)
            <label class="pill"><input type="radio" wire:model="choices.{{ $column }}" value="{{ $value }}" /><span class="tick"></span>{{ $optionLabel }}</label>
          @endforeach
        </div>
        @error('choices.'.$column)<p class="err">{{ $message }}</p>@enderror
      </div>
    @endforeach

    @if($secKey === 'fv_sec_service')
      <div class="field">
        <label><span class="n">{{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[0] }}</span>{{ \App\Models\FieldVisit::DAILY_TRANSACTIONS[1] }} <span class="req">*</span></label>
        <input type="text" inputmode="numeric" maxlength="6" class="inp" wire:model="daily_transactions" oninput="this.value = digitsOnly(this.value)" />
        @error('daily_transactions')<p class="err">{{ $message }}</p>@enderror
      </div>
      @php([$number, $label, $options] = $choices['service_level'])
      <div class="field" wire:key="fv-service_level">
        <label><span class="n">{{ $number }}</span>{{ $label }} <span class="req">*</span></label>
        <div class="fv-opts">
          @foreach($options as $value => $optionLabel)
            <label class="pill"><input type="radio" wire:model="choices.service_level" value="{{ $value }}" /><span class="tick"></span>{{ $optionLabel }}</label>
          @endforeach
        </div>
        @error('choices.service_level')<p class="err">{{ $message }}</p>@enderror
      </div>
    @endif
  </div>
  @endforeach

  {{-- ===== البند ١٤: قوة المكتب — الإجمالي من $wire.staff نفسها (لا x-data على حقلٍ فيه wire:model):
       تتغيّر مع الكتابة **ومع تعبئة آخر زيارة من السيرفر** — الجمع من حدث input وحده كان يبقى صفراً بعد التعبئة ===== --}}
  <div class="sec" x-data>
    <div class="sec-head"><span class="bar"></span><h2><span style="color:var(--accent-strong)">{{ \App\Models\FieldVisit::STAFF_ITEM[0] }}</span> {{ \App\Models\FieldVisit::STAFF_ITEM[1] }}</h2></div>
    <div class="fv-staff">
      @foreach(\App\Models\FieldVisit::STAFF as $column => $label)
        <label wire:key="fv-{{ $column }}">{{ $label }}
          <input type="text" inputmode="numeric" maxlength="3" class="inp" wire:model="staff.{{ $column }}" oninput="this.value = digitsOnly(this.value)" />
        </label>
      @endforeach
    </div>
    <div class="fv-total"><span>{{ __('home.fv_total') }}</span><span x-text="Object.values($wire.staff || {}).reduce((s, v) => s + (parseInt(v) || 0), 0)"></span></div>
    @if($errors->has('staff.*'))<p class="err">{{ __('home.fv_staff_required') }}</p>@endif

    {{-- البند ١٦ تحت الأعداد مباشرة — يُجاب بعد كتابتها --}}
    @php([$number, $label, $options] = $choices['staffing_fit'])
    <div class="field" wire:key="fv-staffing_fit" style="margin-top:16px">
      <label><span class="n">{{ $number }}</span>{{ $label }} <span class="req">*</span></label>
      <div class="fv-opts c3">
        @foreach($options as $value => $optionLabel)
          <label class="pill"><input type="radio" wire:model="choices.staffing_fit" value="{{ $value }}" /><span class="tick"></span>{{ $optionLabel }}</label>
        @endforeach
      </div>
      @error('choices.staffing_fit')<p class="err">{{ $message }}</p>@enderror
    </div>
  </div>

  {{-- ===== النصوص (اختيارية) ===== --}}
  <div class="sec">
    <div class="sec-head"><span class="bar"></span><h2>{{ __('home.fv_sec_texts') }} <span class="h2-opt">({{ __('home.fv_optional') }})</span></h2></div>
    @foreach(\App\Models\FieldVisit::TEXTS as $column => $label)
      <div class="field" wire:key="fv-{{ $column }}">
        <label>{{ $label }}</label>
        <textarea class="inp" rows="3" wire:model="texts.{{ $column }}"></textarea>
        @error('texts.'.$column)<p class="err">{{ $message }}</p>@enderror
      </div>
    @endforeach
  </div>

  @if($errors->any())
    <p class="gate-error">{{ $errors->first('link') ?: __('home.fv_fix_errors') }}</p>
  @endif

  <button type="submit" class="submit-btn" wire:loading.attr="disabled" wire:target="submit">{{ __('home.fv_submit') }}</button>
</form>
@endif

</div>

{{-- keepalive: يجدد الـ snapshot والـ CSRF كل 10 دقائق --}}
<div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" style="display:none"></div>
</main>
