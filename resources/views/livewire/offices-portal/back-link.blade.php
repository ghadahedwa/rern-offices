{{-- رابط الرجوع للبوابة أعلى الاستبيان — والبوابة مفتوحة، ولو دخل باللينك القديم — في منتصف الصفحة (طلب المستخدمة).
     حبّةٌ بإطار وخلفية بلون الاستبيان (الرمادي الصغير لم يكن ظاهراً — طلبها) --}}
@if($portalUrl = $this->portalUrl())
  <div style="display:flex;justify-content:center;margin-bottom:14px">
    <a href="{{ $portalUrl }}" style="display:inline-flex;align-items:center;gap:7px;font-size:15px;font-weight:700;color:var(--accent-strong);background:var(--accent-tint);border:1.5px solid var(--accent);border-radius:999px;padding:7px 18px;text-decoration:none">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="width:17px;height:17px"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
      {{ __('home.op_back_to_portal') }}
    </a>
  </div>
@endif
