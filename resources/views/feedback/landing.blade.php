<x-layouts.feedback>

@push('styles')
@verbatim
<style>
/* ============ Hero (خاص بصفحة الـ landing) ============ */
main{position:relative;z-index:1;flex:1;min-height:0;display:flex;flex-direction:column;
  align-items:center;justify-content:center;padding:16px 20px;text-align:center}
.eyebrow{font-family:'Reem Kufi',sans-serif;font-size:13px;font-weight:500;letter-spacing:.14em;
  color:var(--gold-dark);display:inline-flex;align-items:center;gap:10px;margin-bottom:14px}
.eyebrow::before,.eyebrow::after{content:"";width:26px;height:1px;background:var(--gold)}
h1{font-family:'Reem Kufi',sans-serif;font-weight:700;font-size:clamp(30px,5vw,46px);
  color:var(--ink);text-wrap:balance;line-height:1.2}
h1 .accent{color:var(--gold-dark)}
.lead{margin-top:10px;max-width:46ch;font-size:clamp(13px,1.8vw,15px);line-height:1.75;
  color:var(--ink-soft)}

/* ============ Cards — النموذج المعتمَد (2026-11-24): ٤ أعمدة، والمجموعة تأخذ أعمدةً بعدد كروتها (--n) ============ */
/* صفوف تلتفّ وتتوسّط: المجموعة بعرض (--n) أعمدة من أربعة، فالصف الناقص (٣ كروت وحدها) في منتصف الشاشة لا على جنب */
.groups{margin-top:clamp(18px,3vh,30px);width:100%;max-width:1240px;
  display:flex;flex-wrap:wrap;justify-content:center;gap:18px 16px;text-align:start}
.group{--n:1;--col:calc((100% - 48px) / 4);flex:0 0 calc(var(--col) * var(--n) + 16px * (var(--n) - 1));
  min-width:0;display:flex;flex-direction:column}
.group-head{display:flex;align-items:center;gap:10px;margin-bottom:9px}
.group-head::before{content:"";width:4px;height:18px;border-radius:4px;background:var(--gold);flex:none}
.group-head h2{font-family:'Reem Kufi',sans-serif;font-weight:600;font-size:16px;color:var(--ink)}
.cards{flex:1;display:grid;grid-template-columns:repeat(var(--n),minmax(0,1fr));gap:16px}
.card{--c:var(--gold);--tint:var(--rating-tint);
  position:relative;background:var(--paper-2);border:1px solid var(--line);border-radius:18px;
  padding:18px 16px 15px;text-align:center;cursor:pointer;text-decoration:none;color:inherit;
  display:flex;flex-direction:column;align-items:center;
  box-shadow:var(--shadow);overflow:hidden;
  transition:transform .28s cubic-bezier(.2,.7,.2,1),box-shadow .28s,border-color .28s}
.card::before{content:"";position:absolute;top:0;inset-inline:0;height:4px;background:var(--c);
  transform:scaleX(.4);transform-origin:center;transition:transform .3s}
.card:hover,.card:focus-visible{transform:translateY(-6px);box-shadow:var(--shadow-hover);
  border-color:color-mix(in srgb,var(--c) 55%,var(--line));outline:none}
.card:hover::before,.card:focus-visible::before{transform:scaleX(1)}
.card .ic{width:50px;height:50px;border-radius:15px;background:var(--tint);color:var(--c);
  display:grid;place-items:center;margin-bottom:10px;flex:none;transition:transform .28s}
.card:hover .ic{transform:scale(1.06) rotate(-3deg)}
.card .ic svg{width:26px;height:26px}
.card .body{flex:1;display:flex;flex-direction:column;align-items:center;width:100%}
.card h3{font-family:'Reem Kufi',sans-serif;font-weight:600;font-size:17px;line-height:1.45;color:var(--ink)}
/* التفصيل بخط رفيع (طلب العميل) */
/* الرمادي أغمق درجة من --ink-soft: الخط الرفيع بالرمادي الفاتح على الكريمي كان صعب القراءة */
.card p{margin-top:5px;font-size:12.5px;font-weight:300;line-height:1.65;
  color:color-mix(in srgb,var(--ink-soft) 65%,var(--ink));flex:1}
.card .go{margin-top:9px;display:inline-flex;align-items:center;gap:7px;font-size:12.5px;
  font-weight:600;color:var(--c)}
.card .go svg{width:15px;height:15px;transition:transform .28s}
.card:hover .go svg{transform:translateX(-5px)}

/* شاشة متوسطة: المجموعات تحت بعضها، والكروت بعرضٍ ثابت (ثلث الصف) — كارتٌ وحده لا يتمدّد بعرض الشاشة */
@media (max-width:900px) and (min-width:821px){
  .groups{display:grid;grid-template-columns:minmax(0,1fr);max-width:820px}
  .group{flex:none}
  .cards{grid-template-columns:repeat(3,minmax(0,1fr))}
}
@media (max-width:820px){
  .groups{display:grid;grid-template-columns:minmax(0,1fr);max-width:420px;gap:18px}
  .group{flex:none}
  .cards{grid-template-columns:minmax(0,1fr);gap:11px}
  .card{flex-direction:row;text-align:start;padding:14px;align-items:center;gap:13px}
  .card .ic{margin-bottom:0}
  .card .body{align-items:flex-start}
  .card h3{font-size:16px}
  .card .go{display:none}
}

/* ============ شريط إرشادي — الشكاوى الرسمية ============ */
.official-note{margin-top:clamp(16px,2.4vh,26px);width:100%;max-width:1000px;
  display:flex;align-items:flex-start;gap:14px;text-align:start;
  background:var(--paper-2);border:1px solid var(--line);border-inline-start:3px solid var(--danger);
  border-radius:14px;padding:14px 18px;box-shadow:var(--shadow)}
.official-note .on-ic{width:40px;height:40px;flex:none;border-radius:12px;
  background:var(--danger-tint);color:var(--danger);display:grid;place-items:center}
.official-note .on-ic svg{width:22px;height:22px}
.official-note .on-title{font-size:12.5px;line-height:1.6;color:var(--ink);font-weight:500}
.official-note .on-title b{font-weight:700}
.official-note .on-links{margin-top:8px;display:flex;flex-wrap:wrap;gap:7px 16px}
.official-note .on-links a{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;
  color:var(--ink-soft);text-decoration:none;transition:.18s}
.official-note .on-links a:hover{color:var(--danger)}
.official-note .on-links a svg{width:15px;height:15px;flex:none}
@media (max-width:520px){
  .official-note{padding:13px 15px;gap:11px}
  .official-note .on-links{gap:7px 12px}
}

/* ============ شريط تحميل التطبيقات ============ */
.apps{width:100%;max-width:560px;margin-top:clamp(14px,2.4vh,24px)}
.apps-title{font-family:'Reem Kufi',sans-serif;font-size:13px;color:var(--ink-soft);margin-bottom:8px}
.apps-row{display:grid;grid-template-columns:repeat(var(--k,3),minmax(0,1fr));gap:10px}
.app{display:flex;flex-direction:column;align-items:center;gap:5px;padding:9px 6px;border-radius:14px;
  background:var(--paper-2);border:1px solid var(--line);text-decoration:none;color:var(--ink);
  font-size:12.5px;font-weight:600;line-height:1.35;text-align:center;box-shadow:var(--shadow);transition:.2s}
.app:hover,.app:active{border-color:var(--gold)}
.app .ai{width:32px;height:32px;border-radius:10px;display:grid;place-items:center;background:var(--tint);color:var(--c)}
.app .ai svg{width:19px;height:19px}

</style>
@endverbatim
@endpush

{{-- ===== Hero ===== --}}
<main>
  <span class="eyebrow">نسعد بخدمتك</span>
  <h1>رأيك <span class="accent">يهمنا</span></h1>
  <p class="lead">
    شاركنا رأيك في خدماتنا، ولن يستغرق الأمر سوى دقائق.
  </p>

  <div class="groups">

  {{-- ===== قيّم ===== --}}
  <section class="group" style="--n:3" aria-labelledby="group-rate">
    <div class="group-head"><h2 id="group-rate">قيّم تجربتك</h2></div>
    <div class="cards">

    {{-- تقييم --}}
    <a href="{{ route('feedback.rating') }}" wire:navigate class="card" style="--c:var(--rating);--tint:var(--rating-tint)">
      <div class="ic">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8L4.5 9.2l5.9-.9Z"/>
        </svg>
      </div>
      <div class="body">
        <h3>تقييم الخدمة</h3>
        <p>قيّم تجربتك في المقر ليصلنا مدى رضاك عن الخدمة.</p>
        <span class="go">ابدأ الآن
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </span>
      </div>
    </a>

    {{-- تقييم الخدمات الإلكترونية --}}
    <a href="{{ route('feedback.digital') }}" wire:navigate class="card" style="--c:var(--digital);--tint:var(--digital-tint)">
      <div class="ic">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
          <rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M11 18.5h2"/><path d="M9 7.5h6M9 10.5h6M9 13.5h3.5"/>
        </svg>
      </div>
      <div class="body">
        <h3>تقييم الخدمات الإلكترونية</h3>
        <p>حجزت إلكترونياً أو سمعت عن منصات الحجز؟ شاركنا تجربتك.</p>
        <span class="go">ابدأ الآن
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </span>
      </div>
    </a>

    {{-- رضاك عن الخدمة — نجوم فقط بلا بيانات --}}
    <a href="{{ route('feedback.satisfaction') }}" wire:navigate class="card" style="--c:var(--rating);--tint:var(--rating-tint)">
      <div class="ic">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="9.5"/><path d="M8.5 14.5c.9 1.2 2.1 1.8 3.5 1.8s2.6-.6 3.5-1.8"/><path d="M9 9.5h.01M15 9.5h.01"/>
        </svg>
      </div>
      <div class="body">
        <h3>مدى رضائك بشكل عام</h3>
        <p>حدد عدد النجوم تعبيراً عن مدى رضائك عن المقر.</p>
        <span class="go">ابدأ الآن
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </span>
      </div>
    </a>

    </div>
  </section>

  {{-- ===== شارك ===== --}}
  <section class="group" style="--n:2" aria-labelledby="group-share">
    <div class="group-head"><h2 id="group-share">شارك بأفكارك</h2></div>
    <div class="cards">

    {{-- اقتراح --}}
    <a href="{{ route('feedback.suggestion') }}" wire:navigate class="card" style="--c:var(--suggestion);--tint:var(--suggestion-tint)">
      <div class="ic">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
          <path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-4 10.5c.6.6 1 1.4 1 2.5h6c0-1.1.4-1.9 1-2.5A6 6 0 0 0 12 3Z"/>
        </svg>
      </div>
      <div class="body">
        <h3>تقديم اقتراح</h3>
        <p>اقتراح لمقرٍّ بعينه، أو فكرة عامة لتطوير الخدمات.</p>
        <span class="go">ابدأ الآن
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </span>
      </div>
    </a>

    {{-- أصحاب الهمم --}}
    <a href="{{ route('feedback.message', 'needs') }}" wire:navigate class="card" style="--c:var(--needs);--tint:var(--needs-tint)">
      <div class="ic">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="11" cy="4.5" r="2"/><path d="M11 7.5v6h5l2.5 5"/><path d="M11 10h4"/><path d="M8 11.5a5 5 0 1 0 6.5 6.5"/>
        </svg>
      </div>
      <div class="body">
        <h3>اقتراح من أصحاب الهمم</h3>
        <p>سجّل ملاحظاتك واحتياجاتك لتيسير الخدمة داخل المقرات.</p>
        <span class="go">ابدأ الآن
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </span>
      </div>
    </a>

    </div>
  </section>

  {{-- ===== قبل زيارة المقر — يظهر حين توجد معاملة ظاهرة واحدة على الأقل ===== --}}
  @if(\App\Models\PortalTransaction::visible()->exists())
  <section class="group" style="--n:1" aria-labelledby="group-before">
    <div class="group-head"><h2 id="group-before">قبل زيارة المقر</h2></div>
    <div class="cards">

    {{-- المستندات المطلوبة --}}
    <a href="{{ route('feedback.documents') }}" wire:navigate class="card" style="--c:var(--info);--tint:var(--info-tint)">
      <div class="ic">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
          <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>
        </svg>
      </div>
      <div class="body">
        <h3>المستندات المطلوبة</h3>
        <p>اعرف ما تحضره معك لمعاملتك قبل أن تزور المقر.</p>
        <span class="go">اعرف الآن
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </span>
      </div>
    </a>

    </div>
  </section>
  @endif

  {{-- ===== أرسل لنا ===== --}}
  <section class="group" style="--n:3" aria-labelledby="group-report">
    <div class="group-head"><h2 id="group-report">أرسل لنا</h2></div>
    <div class="cards">

    {{-- مشكلة --}}
    <a href="{{ route('feedback.message', 'problem') }}" wire:navigate class="card" style="--c:var(--problem);--tint:var(--problem-tint)">
      <div class="ic">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
          <path d="M10.3 3.9 2.4 17.5A2 2 0 0 0 4.1 20.5h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4.5M12 17h.01"/>
        </svg>
      </div>
      <div class="body">
        <h3>مشكلة</h3>
        <p>التأخير أو تعطّل الخدمة أو أي مشكلة واجهتك داخل أحد المقرات.</p>
        <span class="go">ابدأ الآن
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </span>
      </div>
    </a>

    {{-- سلوك غير لائق --}}
    <a href="{{ route('feedback.message', 'behavior') }}" wire:navigate class="card" style="--c:var(--danger);--tint:var(--danger-tint)">
      <div class="ic">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 2.5 4.5 5.5v6c0 4.7 3.1 8.3 7.5 10 4.4-1.7 7.5-5.3 7.5-10v-6Z"/><path d="M12 8v4.5M12 15.8h.01"/>
        </svg>
      </div>
      <div class="body">
        <h3>سلوك غير لائق</h3>
        <p>سوء المعاملة أو طلب مبالغ غير مستحقة أو الوساطة أو استغلال المواطنين أو أي مخالفة، مع إمكانية الإبلاغ بسرية.</p>
        <span class="go">ابدأ الآن
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </span>
      </div>
    </a>

    {{-- إشادة بمتميز --}}
    <a href="{{ route('feedback.message', 'thanks') }}" wire:navigate class="card" style="--c:var(--thanks);--tint:var(--thanks-tint)">
      <div class="ic">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
          <path d="M20.5 5.6a5 5 0 0 0-7.1 0L12 7l-1.4-1.4a5 5 0 0 0-7.1 7.1L12 21.2l8.5-8.5a5 5 0 0 0 0-7.1Z"/>
        </svg>
      </div>
      <div class="body">
        <h3>إشادة بمتميز</h3>
        <p>سجّل إشادة بموظف قدّم لك خدمة متميزة.</p>
        <span class="go">ابدأ الآن
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </span>
      </div>
    </a>

    </div>
  </section>

  </div>

  {{-- ===== تحميل التطبيقات — الزر يظهر لتطبيقٍ له رابط واحد على الأقل (config/feedback.php) ===== --}}
  @php
    $appDefs = [
      'booking' => ['تطبيق الحجز', '--c:var(--digital);--tint:var(--digital-tint)', '<rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>'],
      'masr'    => ['مصر الرقمية', '--c:var(--danger);--tint:var(--danger-tint)', '<path d="M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6"/>'],
      'id'      => ['الهوية الرقمية', '--c:var(--suggestion);--tint:var(--suggestion-tint)', '<rect x="3" y="5" width="18" height="14" rx="2.5"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.6-1.4 1.7-2 3-2s2.4.6 3 2M14.5 10h4M14.5 13h3"/>'],
    ];
    $apps = collect($appDefs)->filter(fn ($d, $k) => filled(config("feedback.apps.$k.ios")) || filled(config("feedback.apps.$k.android")));
  @endphp
  @if($apps->isNotEmpty())
  <div class="apps">
    <div class="apps-title">حمّل التطبيقات</div>
    <div class="apps-row" style="--k:{{ $apps->count() }}">
      @foreach($apps as $key => [$name, $vars, $icon])
        <a class="app" href="{{ route('feedback.app', $key) }}" style="{{ $vars }}">
          <span class="ai"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $icon !!}</svg></span>
          {{ $name }}
        </a>
      @endforeach
    </div>
  </div>
  @endif

  {{-- ===== شريط إرشادي: الشكاوى الرسمية — مُخفى بمفتاح الإعداد لحين قرار العميل ===== --}}
  @if(config('feedback.show_complaints_bar'))
  <div class="official-note">
    <div class="on-ic">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>
      </svg>
    </div>
    <div class="on-body">
      <p class="on-title">لتقديم شكوى رسمية، توجّه إلى <b>منظومة الشكاوى الحكومية الموحدة بمجلس الوزراء</b></p>
      <div class="on-links">
        <a href="tel:16528">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3-8.6A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.5c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>
          16528
        </a>
        <a href="https://wa.me/201555516528" target="_blank" rel="noopener">
          <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15l-1.3 4.8 4.9-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.1l-.3-.2-2.9.8.8-2.8-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.4-.7-1.7-.8s-.4-.1-.6.1-.6.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-2-1.2 7.4 7.4 0 0 1-1.3-1.7c-.2-.3 0-.4.1-.6l.4-.5.3-.4v-.4c0-.1-.6-1.4-.8-1.9s-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1 2.7 11.8 11.8 0 0 0 4.6 4c.6.3 1.1.4 1.5.6a3.6 3.6 0 0 0 1.6.1 2.7 2.7 0 0 0 1.7-1.2 2.2 2.2 0 0 0 .2-1.2c-.1-.1-.2-.2-.5-.3z"/></svg>
          واتساب ٠١٥٥٥٥١٦٥٢٨
        </a>
        <a href="https://www.shakwa.eg" target="_blank" rel="noopener">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 0 20 15.3 15.3 0 0 1 0-20z"/></svg>
          shakwa.eg
        </a>
      </div>
    </div>
  </div>
  @endif
</main>

</x-layouts.feedback>
