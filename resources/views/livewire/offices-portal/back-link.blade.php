{{-- رابط الرجوع للبوابة أعلى الاستبيان — والبوابة مفتوحة، ولو دخل باللينك القديم — في منتصف الصفحة (طلب المستخدمة) --}}
@if($portalUrl = $this->portalUrl())
  <div style="display:flex;justify-content:center;margin-bottom:10px">
    <a href="{{ $portalUrl }}" style="display:inline-flex;align-items:center;gap:6px;font-size:13.5px;font-weight:600;color:var(--ink-soft);text-decoration:none">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
      {{ __('home.op_back_to_portal') }}
    </a>
  </div>
@endif
