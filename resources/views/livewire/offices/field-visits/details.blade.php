{{-- صف تفاصيل الزيارة تحت سطرها (كصف التفاصيل في نتائج رأي المواطن): البنود بألوانها · قوة المكتب · النصوص.
     النصوص الخمسة كلها بترتيب الفورم، والفارغ يظهر فارغاً (طلب م. محمد عبده: «لو اتسابت تطلع فاضية»). --}}
@php($k = 'text-xs text-zinc-400 dark:text-zinc-500 mb-0.5')

<div class="rounded-lg border border-[#c9a847]/30 bg-white dark:bg-zinc-900 p-5 max-sm:p-3 shadow-sm space-y-5">

    {{-- مَن كتب التقرير أول الصندوق — يُقرأ وحده بلا الرجوع إلى أعمدة السطر (وعمود الاسم يختفي على الموبايل) --}}
    <div class="flex flex-wrap items-center gap-x-6 gap-y-1 rounded-md bg-zinc-50 dark:bg-zinc-800/60 px-3 py-2 text-sm">
        <span><span class="text-zinc-400">{{ __('home.fv_visitor') }}:</span> <b class="text-zinc-800 dark:text-zinc-100">{{ $visit->visitor_name }}</b></span>
        <span><span class="text-zinc-400">{{ __('home.fv_visited_on') }}:</span> <b class="text-zinc-800 dark:text-zinc-100" dir="ltr">{{ $visit->visited_on->format('Y-m-d') }}</b></span>
    </div>

    @include('livewire.offices.field-visits.body')

    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 dark:border-zinc-800 pt-3">
        <p class="text-xs text-zinc-400">
            {{ __('home.fv_received_at') }}: {{ \App\Support\LocalTime::stamp($visit->created_at) }}
            · {{ __('home.fv_ip') }}: <span dir="ltr">{{ $visit->ip_address ?? '—' }}</span>
        </p>
        <a href="{{ route('offices.field-visits.show', $visit) }}" wire:navigate
           class="text-xs px-3 py-1.5 rounded-md border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 transition">{{ __('home.fv_full_page') }}</a>
    </div>
</div>
