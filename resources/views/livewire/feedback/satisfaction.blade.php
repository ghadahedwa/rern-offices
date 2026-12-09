@push('styles')
@include('livewire.feedback.includes.form-styles')
@verbatim
<style>
/* لون الكارت: ذهبي كعائلة «قيّم تجربتك» */
.fb-main{--accent:var(--rating);--accent-strong:var(--gold-dark);--accent-tint:var(--rating-tint)}

/* عشر نجوم ظاهرة مرة واحدة — صفٌّ على الكمبيوتر، وصفّان من خمس على الموبايل (مساحة اللمس ≥ ١٢ مم) */
.sat-grid{display:grid;grid-template-columns:repeat(10,minmax(0,1fr));gap:4px;margin-top:6px}
.sat-star{background:none;border:none;padding:6px 0 4px;cursor:pointer;display:flex;flex-direction:column;align-items:center;
  gap:2px;color:var(--line);touch-action:manipulation;transition:transform .12s,color .12s;-webkit-tap-highlight-color:transparent}
.sat-star svg{width:100%;max-width:34px;aspect-ratio:1;fill:currentColor;stroke:none;display:block}
.sat-star .n{font-size:12.5px;font-weight:600;color:var(--ink-soft);line-height:1}
.sat-star:hover{transform:scale(1.1)}
.sat-star.on{color:var(--accent)}
.sat-star.on .n{color:var(--accent-strong)}
.sat-star:focus-visible{outline:2px solid var(--accent);border-radius:8px}

/* الاسم تحت الاختيار وحده — عشرة أسماء معاً غير مقروءة على كيوسك */
.sat-name{margin-top:14px;min-height:54px;display:grid;place-items:center;text-align:center;border-radius:14px;
  background:var(--accent-tint);border:1px solid color-mix(in srgb,var(--accent) 40%,var(--line));
  font-family:'Reem Kufi',sans-serif;font-size:19px;font-weight:700;color:var(--ink);padding:8px 12px}
.sat-name.empty{background:var(--paper);border:1px dashed var(--line);color:var(--ink-soft);font-size:14px;font-weight:500}
/* الطرفان ثابتان دائماً */
.sat-ends{margin-top:12px;display:flex;justify-content:space-between;gap:10px;font-size:12.5px;color:var(--ink-soft);line-height:1.6}
.sat-ends b{color:var(--ink);font-weight:700}

@media (max-width:520px){
  .sat-grid{grid-template-columns:repeat(5,minmax(0,1fr));gap:6px 4px}
  .sat-star{padding:8px 0 6px}
  .sat-star svg{max-width:44px}
}
</style>
@endverbatim
@endpush

<main class="fb-main">
<div class="fb-wrap">

@if($submitted)
  {{-- ===== شكراً ===== --}}
  <div class="fb-card thanks">
    <div class="ic">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
    </div>
    <h2>شكراً لك</h2>
    <p>وصل رأيك. نقدّر وقتك، وهو يساعدنا على تحسين الخدمة.</p>
    <div class="actions">
      {{-- خطوة اختيارية للتفصيل: يبدأ بالأسهل ثم يكمل من أراد --}}
      <a href="{{ route('feedback.rating') }}" wire:navigate class="also">
        عايز تحكي أكتر؟ قيّم الخدمة بالتفصيل
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
      </a>
      <a href="{{ route('feedback') }}" wire:navigate class="back">العودة للرئيسية</a>
    </div>
  </div>
@else
  @include('livewire.feedback.includes.back-link')
  <div class="fb-hero">
    <span class="eyebrow">رأيك يهمنا</span>
    <h1>مدى رضائك <span class="accent">بشكل عام</span></h1>
    <p class="lead">اختر نجمة واحدة تعبّر عن مدى رضاك عن الخدمة بشكل عام. بلا اسم ولا بيانات.</p>
  </div>

  @if($blocked)
    <div class="blocked">
      <div class="ic">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
      </div>
      <p>
        وصلنا تقييمك من هذا الجهاز مؤخراً، ولا يتيح النظام التقييم أكثر من مرة كل أسبوع.<br>
        يمكنك المحاولة اعتباراً من <span class="date">{{ $retryDate }}</span>.
      </p>
      <div class="alts">
        <a href="{{ route('feedback') }}" wire:navigate class="alt">العودة للرئيسية</a>
      </div>
    </div>
  @else
  <form wire:submit="submit" class="fb-card">
    {{-- honeypot: حقل مصيدة مخفي (visually-hidden كباقي الفورمات) --}}
    <div aria-hidden="true" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0">
      <label>Website</label>
      <input type="text" tabindex="-1" autocomplete="off" wire:model="website" />
    </div>

    <div x-data="{ v: @entangle('score'), hover: 0, labels: @js($labels) }">
      <div class="sat-grid" @mouseleave="hover = 0" role="radiogroup" aria-label="رضاك عن الخدمة">
        <template x-for="i in 10" :key="i">
          <button type="button" class="sat-star" :class="(hover || v) >= i ? 'on' : ''"
                  @mouseenter="hover = i" @click="v = i" :aria-label="i + ' من 10: ' + labels[i]"
                  :aria-checked="v === i" role="radio">
            <svg viewBox="0 0 24 24"><path d="M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8L4.5 9.2l5.9-.9Z"/></svg>
            <span class="n" x-text="i"></span>
          </button>
        </template>
      </div>

      <div class="sat-name" :class="v ? '' : 'empty'" aria-live="polite" x-text="v ? labels[v] : 'اختر نجمة'"></div>
      <div class="sat-ends"><span><b>1</b> غير راضٍ تماماً</span><span><b>10</b> راضٍ تماماً</span></div>
    </div>
    @error('score')<p class="err" style="text-align:center">{{ $message }}</p>@enderror
    @error('gate')<div class="gate-error">{{ $message }}</div>@enderror

    <button type="submit" class="submit-btn" wire:loading.attr="disabled">
      <span wire:loading.remove wire:target="submit">إرسال</span>
      <span wire:loading wire:target="submit">جارٍ الإرسال...</span>
      <svg wire:loading.remove wire:target="submit" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>
    </button>
  </form>
  @endif
@endif

</div>
</main>
