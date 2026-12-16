@php
    $inp = 'w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-800 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]/40 focus:border-[#c9a847] transition';
    $lbl = 'block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1';
    $preview = $preview ?? false;
@endphp
{{-- العناصر من «إدارة النظام»: صفٌّ ثابت لكل عنصر بخانةٍ بحسب نوعه — فلا يُنسى عنصر --}}
<div class="grid grid-cols-1 md:grid-cols-2 gap-5">
    @foreach($equipmentItems as $item)
    @if($item->kind === \App\Models\VehicleEquipmentItem::KIND_HEADING)
    <div wire:key="equipment-{{ $item->id }}" class="md:col-span-2 flex items-center gap-3 {{ $loop->first ? '' : 'mt-3' }}">
        <div class="w-1 h-4 bg-[#c9a847] rounded-full"></div>
        <h4 class="text-sm font-semibold text-zinc-700 dark:text-zinc-200">{{ $item->name }}</h4>
        <div class="flex-1 border-t border-zinc-200 dark:border-zinc-700"></div>
    </div>
    @continue
    @endif
    <div wire:key="equipment-{{ $item->id }}">
        <label class="{{ $lbl }}">
            {{ $item->name }}
            @unless($item->is_active)
                <span class="ms-1 text-[11px] font-normal text-zinc-400">({{ __('home.ve_inactive_badge') }})</span>
            @endunless
        </label>
        @if($item->kind === \App\Models\VehicleEquipmentItem::KIND_COUNT)
            <input @if (! $preview) wire:model="equipment.{{ $item->id }}" @else disabled @endif type="number" min="0" placeholder="0" class="{{ $inp }}" />
        @else
            <select @if (! $preview) wire:model="equipment.{{ $item->id }}" @else disabled @endif class="{{ $inp }}">
                <option value="">{{ __('home.select_option') }}</option>
                @foreach($item->choiceMap() as $val => $label)
                    <option value="{{ $val }}">{{ $label }}</option>
                @endforeach
            </select>
        @endif
        @if (! $preview) @error('equipment.'.$item->id) <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror @endif
    </div>
    @endforeach
</div>
