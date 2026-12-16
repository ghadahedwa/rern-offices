@php
    use App\Models\OfficeEquipmentItem;

    $inp = 'w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847]';
    $lbl = 'block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1';
    // زرّ اختيارٍ ظاهر (قطعة ٤ في دليل التصميم): ذهبيّ حين يكون مختاراً — كمنشئ الاستبيانات
    $seg = fn (bool $on) => 'rounded-lg px-2 py-2 text-sm text-center transition border '.($on
        ? 'border-2 border-[#c9a847] bg-[#c9a847]/10 text-zinc-800 dark:text-zinc-100 font-semibold'
        : 'border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:border-[#c9a847]');
    $kindIcon = ['count' => '#', 'status' => '◐', 'list' => '☰', 'heading' => '§'];
@endphp

<div class="max-w-4xl mx-auto p-6 space-y-6">

    {{-- Header --}}
    <div class="space-y-2">
        <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.oe_title') }}</h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400 leading-relaxed">{{ __('home.oe_hint') }}</p>
        <button type="button" wire:click="openPreview"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium rounded-lg border border-[#c9a847] text-[#b8962e] hover:bg-[#c9a847]/10 transition">
            👁 {{ __('home.oe_preview') }}
        </button>
    </div>

    {{-- معاينة الفورم: القطعة نفسها التي تُرسم بها خطوة «الخدمات والتجهيزات» بلا حفظ --}}
    @if($showPreview)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/50 p-4" wire:click.self="closePreview">
            <div class="w-full max-w-3xl my-8 rounded-xl bg-white dark:bg-zinc-900 shadow-xl border border-zinc-200 dark:border-zinc-700 p-5 space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.oe_preview_title') }}</h2>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">{{ __('home.oe_preview_note') }}</p>
                    </div>
                    <button type="button" wire:click="closePreview" class="text-xs px-3 py-1 rounded-full border border-zinc-300 text-zinc-600 hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-300 dark:hover:bg-zinc-800">{{ __('home.close') }}</button>
                </div>
                @include('livewire.offices.includes.equipment-fields', ['equipmentItems' => $previewItems, 'preview' => true])
            </div>
        </div>
    @endif

    {{-- العناصر بترتيب ظهورها في خطوة الخدمات والتجهيزات --}}
    <div class="space-y-3">
        @php($num = 0)
        @forelse($items as $item)
            @php($isHeading = $item->kind === OfficeEquipmentItem::KIND_HEADING)
            @php($num += $isHeading ? 0 : 1)
            @php($isOpen = $editing === $item->id)
            @php($inUse = $item->values_count > 0)
            <div wire:key="oe-{{ $item->id }}"
                 class="rounded-xl border shadow-sm {{ $isHeading && ! $isOpen ? 'bg-[#c9a847]/10 dark:bg-[#c9a847]/10 border-[#c9a847]/40 border-s-4 border-s-[#c9a847] p-3' : 'bg-white dark:bg-zinc-900' }} {{ $isOpen ? 'border-2 border-[#c9a847] p-4 space-y-3' : ($isHeading ? '' : 'border-zinc-200 dark:border-zinc-700 p-4') }} {{ ! $item->is_active && ! $isOpen ? 'opacity-70' : '' }}">

                @if($isOpen)
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-[#b8962e]">{{ $isHeading ? '' : $num.' · ' }}{{ $kindIcon[$item->kind] }} {{ __('home.oe_kind_'.$item->kind) }}</span>
                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="cancelEditing" class="text-xs px-3 py-1 rounded-full border border-zinc-300 text-zinc-600 hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-300 dark:hover:bg-zinc-800">{{ __('home.cancel') }}</button>
                            <button type="button" wire:click="doneEditing" class="text-xs px-3 py-1 rounded-full bg-zinc-200 text-zinc-700 hover:bg-zinc-300 dark:bg-zinc-700 dark:text-zinc-200">{{ __('home.sv_done') }}</button>
                        </div>
                    </div>

                    <div>
                        <label class="{{ $lbl }}">{{ __('home.name') }}</label>
                        <input type="text" wire:model="draftName" wire:keydown.enter="doneEditing" autocomplete="off"
                               placeholder="{{ __('home.oe_name_placeholder') }}" class="{{ $inp }}" autofocus />
                        @error('draftName')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>

                    {{-- النوع: خياران يُريان معاً — يُقفل بعد تسجيل قيم --}}
                    <div>
                        <label class="{{ $lbl }}">{{ __('home.oe_kind') }}</label>
                        @if($inUse)
                            <p class="text-xs rounded-md bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-300 px-3 py-2 mb-2">🔒 {{ __('home.oe_kind_locked') }}</p>
                        @endif
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            @foreach(OfficeEquipmentItem::KINDS as $option)
                                <button type="button" wire:click="setKind({{ $item->id }}, '{{ $option }}')" @disabled($inUse)
                                        class="{{ $seg($item->kind === $option) }} {{ $inUse && $item->kind !== $option ? 'opacity-40 cursor-not-allowed' : '' }}">
                                    <span class="text-zinc-400">{{ $kindIcon[$option] }}</span> {{ __('home.oe_kind_'.$option) }}
                                </button>
                            @endforeach
                        </div>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1.5">{{ __('home.oe_kind_hint') }}</p>
                        @if($item->kind === OfficeEquipmentItem::KIND_HEADING)
                            <p class="text-xs rounded-md bg-zinc-50 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 px-3 py-2 mt-2">§ {{ __('home.oe_heading_hint') }}</p>
                        @endif
                    </div>

                    {{-- خيارات القائمة: يكتبها المدير كخيارات سؤال الاختيار في الاستبيان --}}
                    @if($item->kind === OfficeEquipmentItem::KIND_LIST)
                        <div>
                            <label class="{{ $lbl }}">{{ __('home.oe_options') }}</label>
                            <div class="space-y-2">
                                @foreach($draftOptions as $i => $opt)
                                    <div class="flex items-center gap-2" wire:key="oe-opt-{{ $item->id }}-{{ $i }}">
                                        <span class="text-zinc-400 text-sm w-5 text-center">{{ $loop->iteration }}</span>
                                        <input type="text" wire:model="draftOptions.{{ $i }}.label" autocomplete="off" maxlength="100"
                                               placeholder="{{ __('home.oe_option_placeholder') }}" class="{{ $inp }}" />
                                        <button type="button" wire:click="moveOption({{ $i }}, -1)" @disabled($loop->first) class="px-1.5 py-1 text-zinc-400 hover:text-zinc-700 disabled:opacity-30">↑</button>
                                        <button type="button" wire:click="moveOption({{ $i }}, 1)" @disabled($loop->last) class="px-1.5 py-1 text-zinc-400 hover:text-zinc-700 disabled:opacity-30">↓</button>
                                        <button type="button" wire:click="removeOption({{ $i }})" class="px-1.5 py-1 text-red-500 hover:text-red-700">✕</button>
                                    </div>
                                @endforeach
                            </div>
                            @error('draftOptions')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                            <button type="button" wire:click="addOption" class="mt-2 text-xs px-3 py-1.5 rounded-lg border border-dashed border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:border-[#c9a847]">+ {{ __('home.oe_option_add') }}</button>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1.5">{{ __('home.oe_options_hint') }}</p>
                        </div>
                    @endif

                    {{-- التفعيل: مفتاح كمفتاح «بوابة المقرات» في الاستبيان --}}
                    <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 px-3 py-2.5 flex items-center gap-3">
                        <button type="button" role="switch" aria-checked="{{ $item->is_active ? 'true' : 'false' }}" wire:click="toggleActive({{ $item->id }})"
                                class="relative shrink-0 w-10 h-6 rounded-full transition cursor-pointer {{ $item->is_active ? 'bg-[#c9a847]' : 'bg-zinc-300 dark:bg-zinc-600' }}">
                            <span class="absolute top-0.5 {{ $item->is_active ? 'start-0.5' : 'end-0.5' }} w-5 h-5 rounded-full bg-white shadow transition"></span>
                        </button>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.oe_active') }}</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.oe_active_hint') }}</p>
                        </div>
                    </div>
                @else
                    <div class="flex items-start gap-3">
                        <button type="button" wire:click="edit({{ $item->id }})" class="flex-1 min-w-0 text-start cursor-pointer">
                            <div class="flex items-center gap-2">
                                @if($isHeading)
                                    <span class="text-[#b8962e] text-sm">§</span>
                                    <span class="font-bold text-base truncate text-[#8a6f1f] dark:text-[#c9a847]">{{ $item->name }}</span>
                                @else
                                    <span class="text-zinc-400 text-sm">{{ $num }}</span>
                                    <span class="font-semibold truncate text-zinc-800 dark:text-zinc-100">{{ $item->name }}</span>
                                @endif
                                @unless($item->is_active)
                                    <span class="shrink-0 text-[11px] font-medium px-2 py-0.5 rounded-full bg-zinc-200 dark:bg-zinc-700 text-zinc-600 dark:text-zinc-300">{{ __('home.oe_inactive_badge') }}</span>
                                @endunless
                            </div>
                            <div class="text-xs text-zinc-500 mt-1 truncate">
                                @if($isHeading) {{ __('home.oe_kind_heading') }} @else {{ $kindIcon[$item->kind] }} {{ __('home.oe_kind_'.$item->kind) }} @endif
                                @if($item->kind === OfficeEquipmentItem::KIND_LIST) · {{ collect($item->optionList())->pluck('label')->implode('، ') }} @endif
                                @if($inUse) · {{ trans_choice('home.oe_used_on', $item->values_count, ['count' => $item->values_count]) }} @endif
                            </div>
                        </button>
                        <div class="flex items-center gap-1 text-xs shrink-0">
                            <button type="button" wire:click="move({{ $item->id }}, -1)" @disabled($loop->first) class="px-1.5 py-1 text-zinc-400 hover:text-zinc-700 disabled:opacity-30" title="{{ __('home.oe_move_up') }}">↑</button>
                            <button type="button" wire:click="move({{ $item->id }}, 1)" @disabled($loop->last) class="px-1.5 py-1 text-zinc-400 hover:text-zinc-700 disabled:opacity-30" title="{{ __('home.oe_move_down') }}">↓</button>
                            {{-- المستعمَل بلا زرّ حذف — والحارس في الإجراء كذلك --}}
                            @unless($inUse)
                                <button type="button" wire:click="askDelete({{ $item->id }})" class="px-1.5 py-1 text-red-500 hover:text-red-700">{{ __('home.delete') }}</button>
                            @endunless
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-6 text-center text-zinc-400 text-sm">{{ __('home.oe_empty') }}</div>
        @endforelse

        {{-- + إضافة: كل زرّ نوعٌ، والضغط يُنشئ العنصر ويفتحه للكتابة --}}
        <div class="rounded-xl border-2 border-dashed border-zinc-300 dark:border-zinc-600 p-4">
            <div class="text-sm font-semibold text-zinc-600 dark:text-zinc-300 mb-3">+ {{ __('home.oe_add') }}</div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-sm">
                @foreach(OfficeEquipmentItem::KINDS as $option)
                    <button type="button" wire:click="addItem('{{ $option }}')"
                            class="rounded-lg border border-zinc-200 dark:border-zinc-700 px-3 py-2 text-start text-zinc-700 dark:text-zinc-200 hover:border-[#c9a847] hover:bg-[#c9a847]/5 transition">
                        <span class="text-zinc-400">{{ $kindIcon[$option] }}</span> {{ __('home.oe_kind_'.$option) }}
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    @include('livewire.partials.delete-modal')

</div>
