{{-- «نوع الاقتراح» — الخطوة الأولى في «تقديم اقتراح»: لمقرٍّ بعينه (feedback.suggestion) أو فكرة عامة
     بلا مقر (feedback.message/idea). صفحتان بعنوانٍ واحد.
     $kind: '' = الخطوة الأولى (كارتان بلا اختيارٍ مسبق — المواطن يختار بنفسه)
            office | idea = النوع المختار: سطرٌ مختصر به «تغيير نوع الاقتراح» يرجع للخطوة الأولى. --}}
@php
    $kinds = [
        'office' => ['اقتراح لمقر معيّن', 'يخصّ مقراً بعينه: خدماته أو تجهيزاته أو طريقة العمل فيه.'],
        'idea'   => ['فكرة لتطوير الخدمات', 'فكرة عامة لتطوير خدمات الشهر العقاري في كل المقرات.'],
    ];
@endphp

@if($kind === '')
  <div class="sec">
    <div class="sec-head"><span class="bar"></span><h2>اختر نوع الاقتراح</h2></div>
    <div class="kinds">
      <button type="button" class="kind" wire:click="chooseOffice">
        <span class="tick"></span><span><b>{{ $kinds['office'][0] }}</b><span class="d">{{ $kinds['office'][1] }}</span></span>
      </button>
      <a href="{{ route('feedback.message', \App\Models\FeedbackMessage::TYPE_IDEA) }}" wire:navigate class="kind">
        <span class="tick"></span><span><b>{{ $kinds['idea'][0] }}</b><span class="d">{{ $kinds['idea'][1] }}</span></span>
      </a>
    </div>
  </div>
@else
  <div class="kind-bar">
    <span>نوع الاقتراح: <b>{{ $kinds[$kind][0] }}</b></span>
    <a href="{{ route('feedback.suggestion') }}" wire:navigate>تغيير نوع الاقتراح</a>
  </div>
@endif
