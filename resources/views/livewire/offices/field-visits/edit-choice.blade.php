{{-- بندٌ باختيارٍ واحد في خطوة الزيارة بفورم المقر — قائمة منسدلة كباقي الفورم (قرار المستخدمة 2026-12-02؛
     فورم الرابط يبقى أزراراً للموبايل). $column · و$inp · $lbl · $err من create.blade --}}
@php([$number, $label, $options] = \App\Models\FieldVisit::CHOICES[$column])
<div wire:key="fv-{{ $column }}">
    <label class="{{ $lbl }}"><span class="text-[#b8962e] font-bold me-1">{{ $number }}</span>{{ $label }} <span class="text-red-500">*</span></label>
    <select wire:model="visit.choices.{{ $column }}" class="{{ $inp }}">
        <option value="">{{ __('home.select_option') }}</option>
        @foreach($options as $value => $optionLabel)
            <option value="{{ $value }}">{{ $optionLabel }}</option>
        @endforeach
    </select>
    @error('visit.choices.'.$column)<p class="{{ $err }}">{{ $message }}</p>@enderror
</div>
