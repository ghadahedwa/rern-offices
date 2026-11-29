@push('styles')
@include('livewire.feedback.includes.form-styles')
<style>
/* أزرق «معلومة» (دليل التصميم) — صفحة قراءة لا فورم */
.fb-main{--accent:var(--info);--accent-strong:color-mix(in srgb,var(--info) 78%,#000);--accent-tint:var(--info-tint)}

.tx-card{margin-top:16px}
.tx-card h2.tx-name{font-family:'Reem Kufi',sans-serif;font-weight:700;font-size:clamp(19px,3.4vw,23px);color:var(--ink);line-height:1.45}
.tx-card .tx-service{margin-top:6px;font-size:13.5px;line-height:1.85;color:var(--ink-soft)}
.tx-block{margin-top:22px}
.tx-block .tx-head{display:flex;align-items:center;gap:9px;margin-bottom:8px}
.tx-block .tx-ic{width:30px;height:30px;border-radius:9px;background:var(--accent-tint);color:var(--accent);
  display:grid;place-items:center;flex:none}
.tx-block .tx-ic svg{width:17px;height:17px}
.tx-block .tx-head b{font-family:'Reem Kufi',sans-serif;font-weight:600;font-size:15px;color:var(--accent-strong)}
/* النص كما كُتب في الإدارة: سطوره وترقيمه */
.tx-text{white-space:pre-line;font-size:14.5px;line-height:2;color:var(--ink);padding-inline-start:39px}
.tx-note{margin-top:22px;border-radius:14px;padding:14px 16px;
  background:color-mix(in srgb,#e0a526 13%,var(--paper-2));border:1px solid color-mix(in srgb,#e0a526 38%,var(--line))}
.tx-note .tx-head{display:flex;align-items:center;gap:8px;margin-bottom:4px}
.tx-note .tx-head svg{width:18px;height:18px;color:#a8740a}
.tx-note .tx-head b{font-family:'Reem Kufi',sans-serif;font-weight:600;font-size:15px;color:#94660f}
.tx-note .tx-text{padding-inline-start:0;font-size:14px;line-height:1.95}
.tx-branches{margin-top:22px;padding-top:16px;border-top:1px solid var(--line);display:flex;align-items:flex-start;gap:9px;flex-wrap:wrap}
.tx-branches .tx-ic{width:30px;height:30px;border-radius:9px;background:var(--accent-tint);color:var(--accent);display:grid;place-items:center;flex:none}
.tx-branches .tx-ic svg{width:17px;height:17px}
.tx-branches .lbl{font-size:13px;color:var(--ink-soft);padding-top:5px}
.tx-branches b{font-size:14.5px;color:var(--ink);padding-top:3px}
.tx-empty{text-align:center;color:var(--ink-soft);font-size:14px;line-height:1.8}
@media (prefers-color-scheme: dark){
  :root:not([data-theme="light"]) .tx-note{background:color-mix(in srgb,#e0a526 12%,var(--paper-2))}
  :root:not([data-theme="light"]) .tx-note .tx-head b,:root:not([data-theme="light"]) .tx-note .tx-head svg{color:#e6b65a}
}
:root[data-theme="dark"] .tx-note .tx-head b,:root[data-theme="dark"] .tx-note .tx-head svg{color:#e6b65a}
@media (max-width:520px){ .tx-text{padding-inline-start:0} }
</style>
@endpush

<main class="fb-main">
<div class="fb-wrap">

  @include('livewire.feedback.includes.back-link')
  <div class="fb-hero">
    <span class="eyebrow">قبل زيارة المقر</span>
    <h1>المستندات <span class="accent">المطلوبة</span></h1>
    <p class="lead">اختر المعاملة لتعرف ما تحضره معك وأين تُقدَّم.</p>
  </div>

  @if(! $hasAny)
    <div class="fb-card tx-empty">لا توجد معاملات متاحة الآن.</div>
  @else
    {{-- المعاملة: منسدلة ببحثٍ داخلها (البحث في السيرفر بـArabicText) --}}
    @php($chosen = $this->chosen)
    <div class="fb-card">
      <div class="field combo" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
        <label>المعاملة</label>
        <button type="button" class="inp combo-btn" @click="open = ! open; if (open) $nextTick(() => $refs.q.focus())">
          <span class="{{ $chosen ? '' : 'ph' }}">{{ $chosen?->name ?? 'اختر المعاملة' }}</span>
        </button>
        <div class="combo-panel" x-show="open" x-cloak>
          <input x-ref="q" type="text" class="inp combo-search" wire:model.live.debounce.300ms="search"
                 placeholder="ابحث باسم المعاملة..." autocomplete="off" />
          <ul class="combo-list">
            @forelse($this->transactions as $tx)
              <li wire:key="tx-opt-{{ $tx->id }}">
                <button type="button" class="{{ $chosen?->id === $tx->id ? 'sel' : '' }}"
                        wire:click="choose({{ $tx->id }})" @click="open = false">{{ $tx->name }}</button>
              </li>
            @empty
              <li class="combo-empty">لا توجد معاملة بهذا الاسم.</li>
            @endforelse
          </ul>
        </div>
      </div>
    </div>

    @if($chosen)
      <article class="fb-card tx-card" wire:key="tx-{{ $chosen->id }}">
        <h2 class="tx-name">{{ $chosen->name }}</h2>
        @if($chosen->service)
          <p class="tx-service">{{ $chosen->service }}</p>
        @endif

        <div class="tx-block">
          <div class="tx-head">
            <span class="tx-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg></span>
            <b>المستندات المطلوبة</b>
          </div>
          <div class="tx-text">{{ $chosen->documents }}</div>
        </div>

        @if($chosen->notes)
          <div class="tx-note">
            <div class="tx-head">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.9 2.4 17.5A2 2 0 0 0 4.1 20.5h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4.5M12 17h.01"/></svg>
              <b>خلي بالك</b>
            </div>
            <div class="tx-text">{{ $chosen->notes }}</div>
          </div>
        @endif

        <div class="tx-branches">
          <span class="tx-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6"/></svg></span>
          <span class="lbl">الفروع التي تقدم الخدمة:</span>
          <b>{{ $chosen->branches }}</b>
        </div>
      </article>
    @endif
  @endif

</div>
</main>
