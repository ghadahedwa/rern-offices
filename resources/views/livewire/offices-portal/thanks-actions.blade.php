{{-- أزرار شاشة الشكر في الاستبيانين: الانتقال للاستبيان الآخر بالاسم والمقر (لمن دخل من البوابة) · مقرٌّ آخر · الرجوع للبوابة.
     $otherLabel · $anotherLabel --}}
@php($canContinue = $this->canContinueToOther())
@php($portalUrl = $this->portalUrl())
<div class="actions">
  @if($canContinue)
    <button type="button" wire:click="continueToOther" class="also" style="cursor:pointer">{{ $otherLabel }}</button>
    <span style="font-size:12px;color:var(--ink-soft);margin-top:-4px">{{ __('home.op_carry_hint') }}</span>
  @endif
  <button type="button" wire:click="another" class="{{ $canContinue ? 'back' : 'also' }}" style="cursor:pointer">{{ $anotherLabel }}</button>
  @if($portalUrl)
    <a href="{{ $portalUrl }}" style="display:inline-flex;align-items:center;gap:7px;font-size:15px;font-weight:700;color:var(--accent-strong);background:var(--accent-tint);border:1.5px solid var(--accent);border-radius:999px;padding:7px 18px;text-decoration:none">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="width:17px;height:17px"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
      {{ __('home.op_back_to_portal') }}
    </a>
  @endif
</div>
