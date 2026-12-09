@php
    use App\Support\Surveys\QuestionTypes;
    $survey   = $this->survey;
    $editable = $this->isEditable();      // الإعدادات: المسودّة وحدها
    $additive = $this->isAdditive();      // منشورٌ/مغلق: إضافة أسئلة وخيارات وترتيب فقط
    $inp = 'w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-2 focus:ring-[#c9a847] disabled:bg-zinc-50 disabled:text-zinc-500 dark:disabled:bg-zinc-800/60';
    $lbl = 'block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1';
    // زرّ اختيارٍ ظاهر (قطعة ٤ في دليل التصميم): ذهبيّ حين يكون مختاراً
    $seg = fn (bool $on) => 'rounded-lg px-2 py-2 text-sm text-center transition border '.($on
        ? 'border-2 border-[#c9a847] bg-[#c9a847]/10 text-zinc-800 dark:text-zinc-100 font-semibold'
        : 'border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:border-[#c9a847]');
@endphp

<div class="p-6 space-y-6">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4 min-w-0">
            <a href="{{ route('surveys.index') }}" wire:navigate
               class="w-8 h-8 shrink-0 rounded-lg border border-zinc-300 dark:border-zinc-600 flex items-center justify-center text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-100 transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
            <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100 truncate">{{ $survey ? $survey->title : __('home.sv_new') }}</h1>
            <span class="shrink-0 text-xs px-2.5 py-0.5 rounded-full font-medium {{ match ($survey?->status) {
                'published' => 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
                'closed'    => 'bg-zinc-300 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-300',
                default     => 'bg-zinc-200 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300',
            } }}">{{ __('home.sv_status_'.($survey?->status ?? 'draft')) }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($survey)
                <a href="{{ $survey->isDraft() ? route('surveys.fill', $survey) : $survey->fillUrl() }}" target="_blank"
                   class="border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-sm rounded-lg px-4 py-2 transition">
                    {{ $survey->isDraft() ? __('home.sv_preview') : __('home.sv_open_form') }}
                </a>
            @endif
            @if($editable)
                <button type="button" wire:click="saveDraft" wire:loading.attr="disabled"
                        class="border border-[#c9a847] text-[#c9a847] hover:bg-[#c9a847]/10 text-sm font-semibold rounded-lg px-4 py-2 transition">
                    {{ __('home.sv_save_draft') }}
                </button>
                <button type="button" @click="$wire.confirmingPublish = true"
                        class="bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-semibold rounded-lg px-4 py-2 transition">
                    {{ __('home.sv_publish') }}
                </button>
            @else
                <button type="button" wire:click="saveChanges" wire:loading.attr="disabled"
                        class="bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-semibold rounded-lg px-4 py-2 transition">
                    {{ __('home.sv_save_changes') }}
                </button>
                @if($survey->canViewResponses(auth()->user()))
                    <a href="{{ route('surveys.responses', $survey) }}" wire:navigate
                       class="border border-[#c9a847] text-[#c9a847] hover:bg-[#c9a847]/10 text-sm font-semibold rounded-lg px-4 py-2 transition">
                        {{ __('home.sv_responses_btn') }} ({{ \App\Support\Surveys\SurveyResponsesQuery::fromInput($survey, [])->query(auth()->user())->count() }})
                    </a>
                @endif
                <button type="button" wire:click="newCopy"
                        class="border border-[#c9a847] text-[#c9a847] hover:bg-[#c9a847]/10 text-sm font-semibold rounded-lg px-4 py-2 transition">
                    {{ __('home.sv_new_copy') }}
                </button>
                @if($survey->isPublished())
                    <button type="button" wire:click="close"
                            class="border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-sm rounded-lg px-4 py-2 transition">
                        {{ __('home.sv_close') }}
                    </button>
                @else
                    <button type="button" wire:click="reopen"
                            class="bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-semibold rounded-lg px-4 py-2 transition">
                        {{ __('home.sv_reopen') }}
                    </button>
                @endif
            @endif
        </div>
    </div>

    @if($additive)
        <div class="rounded-lg border border-amber-300 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-700 px-4 py-3 text-sm text-amber-800 dark:text-amber-300">
            {{ __('home.sv_additive_note') }}
        </div>
    @endif

    @error('questions')
        <div class="rounded-lg border border-red-300 bg-red-50 dark:bg-red-900/20 px-4 py-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</div>
    @enderror

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

        {{-- ===== الإعدادات ===== --}}
        <div class="lg:col-span-4 space-y-4">
            @if($this->shareLink)
                <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5 space-y-3"
                     x-data="{ copied: false }">
                    <div class="flex items-center gap-3"><div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
                        <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400">{{ $survey->isPublic() ? __('home.sv_public_link') : __('home.sv_internal_link') }}</h3></div>
                    <div class="flex gap-2">
                        <input type="text" readonly value="{{ $this->shareLink['url'] }}" dir="ltr" class="{{ $inp }} text-xs" x-ref="link" />
                        <button type="button" @click="navigator.clipboard.writeText($refs.link.value); copied = true; setTimeout(() => copied = false, 1500)"
                                class="shrink-0 border border-[#c9a847] text-[#c9a847] hover:bg-[#c9a847]/10 text-xs font-semibold rounded-lg px-3">
                            <span x-show="! copied">{{ __('home.sv_copy') }}</span><span x-show="copied" style="display:none">✓</span>
                        </button>
                    </div>
                    @if($this->shareLink['qr'])
                        <div class="flex justify-center">{!! $this->shareLink['qr'] !!}</div>
                    @endif
                    @if($survey->isClosed())
                        <p class="text-xs text-zinc-500">{{ __('home.sv_closed_link_note') }}</p>
                    @endif
                </div>
            @endif

            {{-- كارت الإعدادات: مجموعتان مقفولتان بعد النشر (fieldset معطَّل) **بينهما مفتاح «بوابة المقرات» الحرّ** —
                 لتقع تحت «مَن يجيب؟» مباشرةً (طلب المستخدمة) وهو يعمل بعد النشر (ظهورٌ لا بنية) --}}
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5 space-y-4">
                <div class="flex items-center gap-3"><div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
                    <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400">{{ __('home.sv_settings') }}</h3></div>

            <fieldset @disabled(! $editable) class="space-y-4 border-0 p-0 m-0 min-w-0">
                <div>
                    <label class="{{ $lbl }}">{{ __('home.sv_f_title') }} <span class="text-red-500">*</span></label>
                    <input type="text" wire:model="title" class="{{ $inp }}" maxlength="200" />
                    @error('title')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="{{ $lbl }}">{{ __('home.sv_f_intro') }}</label>
                    <textarea wire:model="intro" rows="3" class="{{ $inp }}" placeholder="{{ __('home.sv_f_intro_ph') }}"></textarea>
                    @error('intro')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $lbl }}">{{ __('home.sv_f_audience') }}</label>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach(\App\Models\Survey::AUDIENCES as $value)
                            <button type="button" wire:click="$set('audience', '{{ $value }}')" class="{{ $seg($audience === $value) }}">{{ __('home.sv_audience_'.$value) }}</button>
                        @endforeach
                    </div>
                    <p class="text-xs text-zinc-500 mt-1">{{ __('home.sv_audience_hint_'.$audience) }}</p>
                </div>
            </fieldset>

            {{-- «يظهر في بوابة المقرات» تحت «مَن يجيب؟» مباشرةً — للاستبيان العام وحده، خارج الـfieldset المعطَّل عمداً --}}
            @if($audience === 'public')
                <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 px-3 py-2.5 flex items-center gap-3">
                    <button type="button" role="switch" aria-checked="{{ $in_portal ? 'true' : 'false' }}" wire:click="togglePortal"
                            class="relative shrink-0 w-10 h-6 rounded-full transition cursor-pointer {{ $in_portal ? 'bg-[#c9a847]' : 'bg-zinc-300 dark:bg-zinc-600' }}">
                        <span class="absolute top-0.5 {{ $in_portal ? 'start-0.5' : 'end-0.5' }} w-5 h-5 rounded-full bg-white shadow transition"></span>
                    </button>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.sv_portal_title') }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.sv_portal_hint') }}</p>
                    </div>
                </div>
            @endif

            <fieldset @disabled(! $editable) class="space-y-4 border-0 p-0 m-0 min-w-0">
                @if($audience === 'internal')
                    <div>
                        <label class="{{ $lbl }}">{{ __('home.sv_f_fillers') }}</label>
                        <p class="text-xs text-zinc-500 mb-2">{{ __('home.sv_f_fillers_hint') }}</p>
                        <div class="grid grid-cols-2 gap-1.5 max-h-48 overflow-y-auto">
                            @forelse($this->roles as $role)
                                <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300" wire:key="sv-filler-{{ $role->id }}">
                                    <input type="checkbox" wire:model="fillerRoleIds" value="{{ $role->id }}" class="rounded border-zinc-300 text-[#c9a847] focus:ring-[#c9a847]" />
                                    <span class="truncate" title="{{ $role->name }}">{{ $role->name }}</span>
                                </label>
                            @empty
                                <p class="text-xs text-zinc-400 col-span-2">—</p>
                            @endforelse
                        </div>
                    </div>
                @endif

                <div>
                    <label class="{{ $lbl }}">{{ __('home.sv_f_roles') }}</label>
                    <p class="text-xs text-zinc-500 mb-2">{{ __('home.sv_f_roles_hint') }}</p>
                    <div class="grid grid-cols-2 gap-1.5 max-h-48 overflow-y-auto">
                        @forelse($this->roles as $role)
                            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300" wire:key="sv-role-{{ $role->id }}">
                                <input type="checkbox" wire:model="roleIds" value="{{ $role->id }}" class="rounded border-zinc-300 text-[#c9a847] focus:ring-[#c9a847]" />
                                <span class="truncate" title="{{ $role->name }}">{{ $role->name }}</span>
                            </label>
                        @empty
                            <p class="text-xs text-zinc-400 col-span-2">—</p>
                        @endforelse
                    </div>
                </div>
            </fieldset>
            </div>
        </div>

        {{-- ===== الأسئلة ===== --}}
        <div class="lg:col-span-8 space-y-3">

            {{-- ===== بيانات أول الاستبيان — **ظاهرةٌ دائماً** وبمفتاحٍ لكلٍّ (لا تختفي حتى تُفعَّل ولا تُدفن في الإعدادات).
                 ثابتةٌ بهذا الترتيب قبل الأسئلة ولا تتحرك معها. الاسم والتاريخ إعدادٌ جاهز يُخزَّن على الرد فيُفلتر ويُصدَّر. --}}
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-4 space-y-2">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mb-1">
                    <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
                    <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400">{{ __('home.sv_top_fields_title') }}</h3>
                    <span class="text-xs text-zinc-400">{{ __('home.sv_top_fields_hint') }}</span>
                </div>
                @php
                    $topFields = [
                        ['asks_office',     $asks_office,                 'sv_office_question',     __('home.sv_f_asks_office_hint'), false],
                        ['asks_name',       $asks_name,                    'sv_name_question',       __('home.sv_f_asks_name_hint_'.$audience), false],
                        ['asks_visit_date', $asks_visit_date,              'sv_visit_date_question', __('home.sv_f_asks_visit_date_hint'), false],
                    ];
                @endphp
                @foreach($topFields as [$flag, $on, $labelKey, $hint])
                    <div class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition
                                {{ $on ? 'bg-[#c9a847]/10 border border-[#c9a847]/40' : 'border border-dashed border-zinc-300 dark:border-zinc-600' }}"
                         wire:key="sv-top-{{ $flag }}">
                        {{-- المفتاح حرٌّ دائماً في المسودّة (مقفولٌ في المنشور وحده). والمقر يتبادل التعديل مع «منع التكرار»:
                             قفله يُرجع «مرة لكل مقر» إلى «بلا قفل» — بلا مفتاحٍ مقفولٍ يُفكّ بتغيير غيره --}}
                        <button type="button" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}"
                                @if($editable) wire:click="{{ $flag === 'asks_office' ? 'toggleOffice' : "\$toggle('".$flag."')" }}" @else disabled @endif
                                class="relative shrink-0 w-10 h-6 rounded-full transition {{ $on ? 'bg-[#c9a847]' : 'bg-zinc-300 dark:bg-zinc-600' }} {{ $editable ? 'cursor-pointer' : 'opacity-70 cursor-not-allowed' }}">
                            <span class="absolute top-0.5 {{ $on ? 'start-0.5' : 'end-0.5' }} w-5 h-5 rounded-full bg-white shadow transition"></span>
                        </button>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold {{ $on ? 'text-zinc-800 dark:text-zinc-100' : 'text-zinc-500 dark:text-zinc-400' }}">{{ __('home.'.$labelKey) }}</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $hint }}</p>
                        </div>
                        <span class="shrink-0 text-xs {{ $on ? 'text-[#8a6f1f] dark:text-[#e0c56a] font-semibold' : 'text-zinc-400' }}">{{ $on ? __('home.sv_top_on') : __('home.sv_top_off') }}</span>
                    </div>

                    {{-- «منع التكرار» تحت المحافظة والمقر مباشرةً (طلب المستخدمة): هو ما يقرّر ماذا يحدث حين يختار المجيب مقراً له رد.
                         الأساسي «مرة لكل مقر» (واختياره يفعّل المقر)، وسطرٌ واحد يشرح الخيار المختار --}}
                    @if($flag === 'asks_office')
                        <div class="ms-6 ps-4 border-s-2 border-[#c9a847]/40 space-y-1.5 pb-1" wire:key="sv-dedupe">
                            <p class="text-xs font-medium text-zinc-600 dark:text-zinc-400">{{ __('home.sv_f_dedupe') }}</p>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach(\App\Models\Survey::DEDUPES as $value)
                                    <button type="button" @if($editable) wire:click="setDedupe('{{ $value }}')" @else disabled @endif
                                            class="{{ $seg($dedupe === $value) }} {{ $editable ? '' : 'cursor-not-allowed opacity-70' }}">{{ __('home.sv_dedupe_'.$value) }}</button>
                                @endforeach
                            </div>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('home.sv_dedupe_hint_'.$dedupe) }}</p>
                        </div>
                    @endif
                @endforeach
            </div>

            @forelse($questions as $i => $q)
                @php($isOpen = $editing === $q['uid'])
                @php($locked = $additive && $this->questionLocked($q['id'] ?? null))   {{-- عليه إجابات: ترتيب وخيارٌ جديدٌ فقط --}}
                @php($savedKeys = $this->savedOptionKeys[$q['id'] ?? 0] ?? [])
                @php($isSection = $q['type'] === QuestionTypes::SECTION)
                <div wire:key="sv-q-{{ $q['uid'] }}"
                     class="rounded-xl border bg-white dark:bg-zinc-900 shadow-sm {{ $isOpen ? 'border-2 border-[#c9a847] p-4 space-y-3' : 'border-zinc-200 dark:border-zinc-700 p-4' }}
                            {{ $errors->has('questions.'.$i.'.*') && ! $isOpen ? 'border-red-400' : '' }}">

                    @if($isOpen)
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-[#b8962e]">{{ $i + 1 }} · {{ QuestionTypes::icon($q['type']) }} {{ QuestionTypes::label($q['type']) }}</span>
                            <div class="flex items-center gap-2">
                                <button type="button" wire:click="cancelEditing" class="text-xs px-3 py-1 rounded-full border border-zinc-300 text-zinc-600 hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-300 dark:hover:bg-zinc-800">{{ __('home.cancel') }}</button>
                                <button type="button" wire:click="doneEditing" class="text-xs px-3 py-1 rounded-full bg-zinc-200 text-zinc-700 hover:bg-zinc-300 dark:bg-zinc-700 dark:text-zinc-200">{{ __('home.sv_done') }}</button>
                            </div>
                        </div>
                        @if($locked)
                            <p class="text-xs rounded-md bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-300 px-3 py-2">🔒 {{ __('home.sv_q_locked_note') }}</p>
                        @endif
                        <div>
                            <label class="text-xs text-zinc-500">{{ $isSection ? __('home.sv_section_title') : __('home.sv_q_label') }}</label>
                            <input type="text" wire:model.blur="questions.{{ $i }}.label" class="{{ $inp }}" maxlength="500" />
                            @error('questions.'.$i.'.label')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="text-xs text-zinc-500">{{ __('home.sv_q_help') }}</label>
                            <input type="text" wire:model.blur="questions.{{ $i }}.help" class="{{ $inp }}" maxlength="500" />
                        </div>

                        @if(QuestionTypes::hasOptions($q['type']))
                            <div>
                                <label class="text-xs text-zinc-500">{{ __('home.sv_q_options') }}</label>
                                <div class="space-y-1.5 mt-1">
                                    @foreach($q['options'] as $j => $option)
                                        {{-- الخيار المحفوظ في سؤالٍ مقفول: مسمّاه يتعدّل ولا ✕ (ناسٌ اختاروه) — المضاف الجديد حرّ --}}
                                        @php($optionLocked = $locked && in_array($option['key'], $savedKeys, true))
                                        <div class="flex items-center gap-2" wire:key="sv-q-{{ $q['uid'] }}-o-{{ $option['key'] }}">
                                            <span class="text-zinc-300">{{ $q['type'] === 'multi' ? '☐' : '○' }}</span>
                                            <input type="text" wire:model.blur="questions.{{ $i }}.options.{{ $j }}.label" class="{{ $inp }} py-1.5" maxlength="200"
                                                   placeholder="{{ __('home.sv_option_n', ['n' => $j + 1]) }}" />
                                            @if($optionLocked)
                                                <span class="px-1 text-zinc-300" title="{{ __('home.sv_q_locked_note') }}">🔒</span>
                                            @else
                                                <button type="button" wire:click="removeOption('{{ $q['uid'] }}', {{ $j }})" class="text-zinc-400 hover:text-red-600 px-1" title="{{ __('home.delete') }}">✕</button>
                                            @endif
                                        </div>
                                        @error('questions.'.$i.'.options.'.$j.'.label')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                                    @endforeach
                                    <button type="button" wire:click="addOption('{{ $q['uid'] }}')"
                                            class="w-full text-start text-sm border border-dashed border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-1.5 text-zinc-500 hover:border-[#c9a847] hover:text-[#b8962e]">
                                        + {{ __('home.sv_add_option') }}
                                    </button>
                                </div>
                                @error('questions.'.$i.'.options')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                            </div>
                        @endif

                        @if($q['type'] === QuestionTypes::NUMBER)
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="text-xs text-zinc-500">{{ __('home.sv_q_min') }}</label>
                                    <input type="text" inputmode="decimal" wire:model.blur="questions.{{ $i }}.min" class="{{ $inp }}" @disabled($locked) />
                                    @error('questions.'.$i.'.min')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="text-xs text-zinc-500">{{ __('home.sv_q_max') }}</label>
                                    <input type="text" inputmode="decimal" wire:model.blur="questions.{{ $i }}.max" class="{{ $inp }}" @disabled($locked) />
                                    @error('questions.'.$i.'.max')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        @endif

                        @if(QuestionTypes::canBeRequired($q['type']))
                            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300 border-t border-zinc-200 dark:border-zinc-700 pt-3">
                                <input type="checkbox" wire:model="questions.{{ $i }}.required" @disabled($locked) class="rounded border-zinc-300 text-[#c9a847] focus:ring-[#c9a847]" />
                                {{ __('home.sv_q_required') }}
                            </label>
                        @elseif($q['type'] === QuestionTypes::NUMBER)
                            {{-- الرقم الفارغ يُحسب صفراً — فلا خانة «إجباري» --}}
                            <p class="text-xs text-zinc-500 border-t border-zinc-200 dark:border-zinc-700 pt-3">{{ __('home.sv_number_empty_zero') }}</p>
                        @endif

                    @else
                        <div class="flex items-start gap-3">
                            <button type="button" wire:click="edit('{{ $q['uid'] }}')"
                                    class="flex-1 min-w-0 text-start cursor-pointer">
                                @if($isSection)
                                    <div class="flex items-center gap-2">
                                        <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
                                        <span class="font-semibold {{ trim($q['label']) !== '' ? 'text-zinc-800 dark:text-zinc-100' : 'text-red-500' }}">{{ trim($q['label']) !== '' ? $q['label'] : __('home.sv_untitled') }}</span>
                                    </div>
                                @else
                                    <div class="flex items-center gap-2">
                                        <span class="text-zinc-400 text-sm">{{ $i + 1 }}</span>
                                        <span class="font-semibold truncate {{ trim($q['label']) !== '' ? 'text-zinc-800 dark:text-zinc-100' : 'text-red-500' }}">{{ trim($q['label']) !== '' ? $q['label'] : __('home.sv_untitled') }}</span>
                                        @if($q['required'] && QuestionTypes::canBeRequired($q['type']))<span class="text-red-500">*</span>@endif
                                    </div>
                                @endif
                                <div class="text-xs text-zinc-500 mt-1 truncate">
                                    {{ QuestionTypes::label($q['type']) }}@if(QuestionTypes::hasOptions($q['type'])) · {{ collect($q['options'])->pluck('label')->filter()->implode(' / ') ?: '—' }}@endif
                                    @if($q['type'] === QuestionTypes::NUMBER) · {{ __('home.sv_number_zero_short') }}
                                    @elseif(! $isSection && ! $q['required']) · {{ __('home.sv_optional') }}@endif
                                </div>
                            </button>
                            <div class="flex items-center gap-1 text-xs shrink-0">
                                <button type="button" wire:click="move('{{ $q['uid'] }}', -1)" @disabled($loop->first) class="px-1.5 py-1 text-zinc-400 hover:text-zinc-700 disabled:opacity-30" title="{{ __('home.sv_move_up') }}">↑</button>
                                <button type="button" wire:click="move('{{ $q['uid'] }}', 1)" @disabled($loop->last) class="px-1.5 py-1 text-zinc-400 hover:text-zinc-700 disabled:opacity-30" title="{{ __('home.sv_move_down') }}">↓</button>
                                <button type="button" wire:click="duplicateQuestion('{{ $q['uid'] }}')" class="px-1.5 py-1 text-zinc-500 hover:text-zinc-800">{{ __('home.sv_duplicate_q') }}</button>
                                @if($locked)
                                    <span class="px-1.5 py-1 text-amber-600" title="{{ __('home.sv_q_locked_note') }}">🔒 {{ __('home.sv_q_has_answers') }}</span>
                                    @role('super-admin')
                                        <button type="button" wire:click="removeQuestion('{{ $q['uid'] }}')" class="px-1.5 py-1 text-red-500 hover:text-red-700">{{ __('home.delete') }}</button>
                                    @endrole
                                @else
                                    <button type="button" wire:click="removeQuestion('{{ $q['uid'] }}')" class="px-1.5 py-1 text-red-500 hover:text-red-700">{{ __('home.delete') }}</button>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            @empty
                <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-4 py-8 text-center text-sm text-zinc-400">
                    {{ __('home.sv_no_questions') }}
                </div>
            @endforelse

                <div class="rounded-xl border-2 border-dashed border-zinc-300 dark:border-zinc-600 p-4">
                    <div class="text-sm font-semibold text-zinc-600 dark:text-zinc-300 mb-3">+ {{ __('home.sv_add_question') }}</div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 2xl:grid-cols-5 gap-2 text-sm">
                        @foreach(QuestionTypes::keys() as $type)
                            <button type="button" wire:click="addQuestion('{{ $type }}')"
                                    class="rounded-lg border border-zinc-200 dark:border-zinc-700 px-3 py-2 text-start whitespace-nowrap truncate text-zinc-700 dark:text-zinc-200 hover:border-[#c9a847] hover:bg-[#c9a847]/5 transition">
                                <span class="text-zinc-400">{{ QuestionTypes::icon($type) }}</span> {{ QuestionTypes::label($type) }}
                            </button>
                        @endforeach
                    </div>
                </div>
        </div>
    </div>

    {{-- حذف سؤالٍ عليه إجابات (سوبر أدمن) — نهائيٌّ ويحذف إجاباته --}}
    @if($deletingUid !== null)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" wire:click.self="cancelRemoveAnswered">
        <div class="w-full max-w-md rounded-2xl shadow-2xl overflow-hidden border-2 border-red-500 bg-white dark:bg-zinc-900">
            <div class="px-5 py-3.5 bg-red-600 text-white text-sm font-semibold">{{ __('home.sv_q_delete_answered_title') }}</div>
            <div class="px-5 py-6 space-y-5">
                <p class="text-sm text-zinc-600 dark:text-zinc-300 leading-relaxed">{{ __('home.sv_q_delete_answered_confirm', ['n' => $this->deletingAnswersCount]) }}</p>
                <div class="flex gap-2 justify-end">
                    <button type="button" wire:click="cancelRemoveAnswered"
                            class="border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 text-sm rounded-lg px-4 py-2">{{ __('home.cancel') }}</button>
                    <button type="button" wire:click="confirmRemoveAnswered" wire:loading.attr="disabled"
                            class="bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-lg px-4 py-2">{{ __('home.delete') }}</button>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- تأكيد النشر — الأسئلة تُقفل بعده، فلا يقع بضغطةٍ عابرة --}}
    @if($editable)
    <div x-show="$wire.confirmingPublish" x-transition.opacity @click.self="$wire.confirmingPublish = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" style="display:none">
        <div class="w-full max-w-md rounded-2xl shadow-2xl overflow-hidden border-2 border-[#c9a847] bg-white dark:bg-zinc-900">
            <div class="px-5 py-3.5 bg-[#c9a847] text-white text-sm font-semibold">{{ __('home.sv_publish') }}</div>
            <div class="px-5 py-6 space-y-5">
                <p class="text-sm text-zinc-600 dark:text-zinc-300 leading-relaxed">{{ __('home.sv_publish_confirm') }}</p>
                <div class="flex gap-2 justify-end">
                    <button type="button" @click="$wire.confirmingPublish = false"
                            class="border border-zinc-300 dark:border-zinc-600 text-zinc-600 dark:text-zinc-300 text-sm rounded-lg px-4 py-2">{{ __('home.cancel') }}</button>
                    <button type="button" wire:click="publish" wire:loading.attr="disabled"
                            class="bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-semibold rounded-lg px-4 py-2">{{ __('home.sv_publish') }}</button>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- keepalive: يجدد الـ snapshot والـ CSRF كل 10 دقائق --}}
    <div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" class="hidden"></div>
</div>
