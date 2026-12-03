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
    <a href="{{ $portalUrl }}" style="font-size:13px;color:var(--ink-soft);text-decoration:underline">{{ __('home.op_back_to_portal') }}</a>
  @endif
</div>
