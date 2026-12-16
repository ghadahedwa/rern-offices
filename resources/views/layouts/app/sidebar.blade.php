<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="rtl" class="dark">
    <head>
        @include('partials.head')
        <style>
            html { font-size: 17px; }
            /* أحجام الخط: فئات text-* تعمل (العنوان أكبر من التسمية)، والصغير له حدٌّ أدنى
               يُقرأ طول اليوم — xs ≈ 14px و sm ≈ 15px بدل 12.75 و 14.9 على قاعدة 17px.
               خارج طبقات Tailwind عمداً فيغلبها. */
            :root { --text-xs: 0.8125rem; --text-sm: 0.9rem; }
            .text-\[10px\], .text-\[11px\] { font-size: 0.8125rem; }
            [data-flux-sidebar-item],
            [data-flux-sidebar-item] span,
            [data-flux-sidebar-item] a,
            [data-flux-sidebar] .nested-menu-btn,
            [data-flux-sidebar] .nested-menu-btn span { font-size: 0.85rem !important; }
            [data-flux-sidebar]:not([data-flux-sidebar-collapsed-desktop]) { width: 15rem; }
            [data-flux-sidebar] { z-index: 30 !important; }
            /* اللوجو (الهيدر) يفضل ثابت فوق، والقائمة تتوسّع لتحت وتعمل scroll في منطقتها لوحدها
               (نمط Slack/Notion) — بدل ما القائمة كلها تتحرّك وتعدّي فوق اللوجو. */
            [data-flux-sidebar] { overflow: hidden !important; }
            [data-flux-sidebar] [data-flux-sidebar-header] { flex-shrink: 0; }
            [data-flux-sidebar] [data-flux-sidebar-nav] {
                flex: 1 1 auto;
                min-height: 0;
                overflow-y: auto;
                overflow-x: hidden;
            }
            [data-flux-sidebar-item],
            [data-flux-sidebar-item] span,
            [data-flux-sidebar] .nested-menu-btn,
            [data-flux-sidebar] .nested-menu-btn span { white-space: normal !important; word-break: break-word; }
        </style>
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800 text-base">
        <flux:sidebar sticky collapsible class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header class="flex flex-col items-center gap-1 pb-0">
                <div class="w-full flex justify-center">
                    <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                </div>
                <div class="w-full flex justify-end -mt-3">
                    <flux:sidebar.collapse class="text-[#c9a847]" />
                </div>
            </flux:sidebar.header>
            <flux:sidebar.nav class="overflow-y-auto">
                @php
                    $currentBranch      = \App\Support\Branch::current();
                    $accessibleBranches = \App\Support\Branch::accessibleFor();
                    $currentBranchConf  = \App\Support\Branch::config($currentBranch);
                @endphp

                {{-- مبدّل الفرع — يظهر فقط لو المستخدم عنده أكتر من فرع --}}
                @if(count($accessibleBranches) > 1)
                    <flux:dropdown position="bottom" align="start" class="w-full mb-2">
                        <button type="button"
                            class="flex items-center gap-2 w-full px-3 py-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 hover:border-[#c9a847] transition">
                            <span class="text-sm font-semibold text-zinc-800 dark:text-zinc-100 flex-1 text-start">
                                {{ $currentBranchConf ? __($currentBranchConf['label']) : '' }}
                            </span>
                            <svg class="w-4 h-4 text-[#c9a847] shrink-0" viewBox="0 0 20 20" fill="none">
                                <path d="M5 8l5 5 5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <flux:menu>
                            @foreach($accessibleBranches as $bKey)
                                @php $b = \App\Support\Branch::config($bKey); @endphp
                                <flux:menu.item :href="\App\Support\Branch::entryUrlFor($bKey)" icon="{{ $b['icon'] }}"
                                    class="{{ $bKey === $currentBranch ? 'text-[#c9a847]!' : '' }}" wire:navigate>
                                    {{ __($b['label']) }}
                                </flux:menu.item>
                            @endforeach
                        </flux:menu>
                    </flux:dropdown>
                @endif

                <flux:sidebar.group class="grid">
                    @if($currentBranch === 'offices')
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('home.dashboard') }}
                    </flux:sidebar.item>
                    @php
                        $ofU = auth()->user();
                        $ofSuper = $ofU?->hasRole('super-admin');
                        $ofGroupOffices = $ofSuper || $ofU?->can('governorates.index') || $ofU?->can('offices.index') || $ofU?->can('offices.phone-directory');
                        $ofGroupVisits = (Route::has('offices.visit-reports') && count(\App\Support\OfficeVisitReports::viewable(auth()->user())) > 0)
                            || (Route::has('offices.field-visits') && \App\Models\FieldVisit::canView($ofU))
                            || (Route::has('offices.needs') && \App\Models\OfficeNeed::canView($ofU));
                    @endphp

                    @if($ofGroupOffices)
                    <x-sidebar-group :open="true" :label="__('home.offices_grp_offices')" icon="building-office-2">
                    @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->can('offices.index'))
                    <flux:sidebar.item icon="building-office-2" :href="route('offices.index')" :current="request()->routeIs('offices.index') || request()->routeIs('offices.create') || request()->routeIs('offices.show') || request()->routeIs('offices.edit') || request()->routeIs('offices.statistics')" wire:navigate>
                        {{ __('home.offices') }}
                    </flux:sidebar.item>
                    @endif
                    @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->can('governorates.index'))
                    <flux:sidebar.item icon="map-pin" :href="route('governorates.index')" :current="request()->routeIs('governorates.*')" wire:navigate>
                        {{ __('home.governorates') }}
                    </flux:sidebar.item>
                    @endif
                    @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->can('offices.phone-directory'))
                    <flux:sidebar.item icon="phone" :href="route('offices.phone-directory')" :current="request()->routeIs('offices.phone-directory')" wire:navigate>
                        {{ __('home.phone_directory_title') }}
                    </flux:sidebar.item>
                    @endif
                    {{-- المقرات المحذوفة — للسوبر أدمن وحده؛ الحارس Route::has لأن الشريط يُرسم في كل صفحة --}}
                    @if(Route::has('offices.trash') && auth()->user()?->hasRole('super-admin'))
                    <flux:sidebar.item icon="trash" :href="route('offices.trash')" :current="request()->routeIs('offices.trash')" wire:navigate>
                        {{ __('home.office_trash_title') }}
                    </flux:sidebar.item>
                    @endif
                    </x-sidebar-group>
                    @endif

                    @if($ofGroupVisits)
                    <x-sidebar-group :open="request()->routeIs('offices.visit-report*', 'offices.field-visits*', 'offices.needs*')" :label="__('home.offices_grp_visits')" icon="clipboard-document-check">
                    {{-- تقريرا الزيارة — بابهما هنا لا من قائمة المقرات: صلاحيتهما مستقلة عنها --}}
                    @if(Route::has('offices.visit-reports'))
                    @foreach(\App\Support\OfficeVisitReports::viewable(auth()->user()) as $vrType)
                    <flux:sidebar.item icon="clipboard-document-check" :href="route('offices.visit-reports', $vrType)"
                        :current="request()->routeIs('offices.visit-report*') && request()->route('type') === $vrType" wire:navigate>
                        {{ __(\App\Support\OfficeVisitReports::REPORTS[$vrType]['list_label']) }}
                    </flux:sidebar.item>
                    @endforeach
                    @endif
                    @if(Route::has('offices.field-visits') && \App\Models\FieldVisit::canView(auth()->user()))
                    <flux:sidebar.item icon="map-pin" :href="route('offices.field-visits')" :current="request()->routeIs('offices.field-visits*')" wire:navigate>
                        {{ __('home.fv_title') }}
                    </flux:sidebar.item>
                    @endif
                    @if(Route::has('offices.needs') && \App\Models\OfficeNeed::canView(auth()->user()))
                    <flux:sidebar.item icon="clipboard-document-list" :href="route('offices.needs')" :current="request()->routeIs('offices.needs*')" wire:navigate>
                        {{ __('home.nd_title') }}
                    </flux:sidebar.item>
                    @endif
                    </x-sidebar-group>
                    @endif

                    @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->can('vehicles.index'))
                    <flux:sidebar.item icon="truck" :href="route('vehicles.index')" :current="request()->routeIs('vehicles.*')" wire:navigate>
                        {{ __('home.vehicles_title') }}
                    </flux:sidebar.item>
                    @endif
                    @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->can('claims.index'))
                    <flux:sidebar.item icon="banknotes" :href="route('claims.index')" :current="request()->routeIs('claims.*')" wire:navigate>
                        {{ __('home.claims_title') }}
                    </flux:sidebar.item>
                    @endif
                    @php
                        $canOfficeReports  = auth()->user()?->hasRole('super-admin') || auth()->user()?->can('offices.export');
                        $canVehicleReports = auth()->user()?->hasRole('super-admin') || auth()->user()?->can('vehicles.export');
                        $canClaimsReports  = auth()->user()?->hasRole('super-admin') || auth()->user()?->can('claims.export');
                    @endphp
                    {{-- ثلاث قوائم تقارير مستقلة (لا قائمة واحدة بـ١٢ بنداً مسطّحاً).
                         كل قائمة تُفتح وحدها حين تكون الصفحة الحالية من راوتاتها،
                         فلا يبحث المستخدم في تقارير نوع آخر عن التقرير الذي هو فيه.
                         ⚠️ راوت تقرير جديد يُضاف لقائمة `$routes` الخاصة بمجموعته
                            وإلا فُتحت المجموعة الخاطئة (أو لم تُفتح واحدة). --}}
                    @php
                        $reportGroups = [
                            [
                                'can'    => $canOfficeReports,
                                'label'  => 'home.reports_offices',
                                'routes' => ['reports.office-pdf', 'reports.multi-office', 'reports.offices-by-type', 'reports.device-count', 'reports.stats-comparison'],
                                'items'  => [
                                    ['reports.office-pdf',      'document-text',     'home.report_office_pdf_title'],
                                    ['reports.multi-office',    'document-duplicate', 'home.report_multi_title'],
                                    ['reports.offices-by-type', 'table-cells',       'home.report_by_type_menu'],
                                    ['reports.device-count',    'computer-desktop',  'home.report_devices_title'],
                                    ['reports.stats-comparison', 'chart-bar',        'home.report_stats_menu'],
                                ],
                            ],
                            [
                                'can'    => $canVehicleReports,
                                'label'  => 'home.reports_vehicles',
                                'routes' => ['reports.multi-vehicle', 'reports.vehicle-device-count', 'reports.vehicle-status', 'reports.vehicle-friday', 'reports.vehicle-statistics', 'reports.vehicle-statistics-breakdown', 'reports.vehicle-coverage', 'reports.vehicle-licenses'],
                                'items'  => [
                                    ['reports.multi-vehicle',        'truck',               'home.report_vehicle_multi_menu'],
                                    ['reports.vehicle-device-count', 'wrench-screwdriver',  'home.report_vehicle_devices_menu'],
                                    ['reports.vehicle-status',       'chart-pie',           'home.report_vehicle_status_menu'],
                                    ['reports.vehicle-friday',       'calendar',            'home.report_vehicle_friday_menu'],
                                    ['reports.vehicle-statistics',   'chart-bar',           'home.report_vehicle_statistics_menu'],
                                    ['reports.vehicle-statistics-breakdown', 'table-cells', 'home.report_vehicle_breakdown_menu'],
                                    ['reports.vehicle-coverage',     'calendar-days',       'home.report_vehicle_coverage_menu'],
                                    ['reports.vehicle-licenses',     'identification',      'home.report_vehicle_licenses_menu'],
                                ],
                            ],
                            [
                                'can'    => $canClaimsReports,
                                'label'  => 'home.reports_claims',
                                'routes' => ['reports.claims-statement', 'reports.claims-summary'],
                                'items'  => [
                                    ['reports.claims-statement', 'banknotes', 'home.claims_statement_menu'],
                                    ['reports.claims-summary',   'scale',     'home.claims_summary_menu'],
                                ],
                            ],
                        ];
                    @endphp

                    @foreach($reportGroups as $group)
                        @if($group['can'])
                        <div x-data="{ open: {{ request()->routeIs(...$group['routes']) ? 'true' : 'false' }} }">
                            <button @click="open = !open"
                                class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>
                                </svg>
                                <span class="ml-2">{{ __($group['label']) }}</span>
                                <svg class="ml-auto w-4 h-4 transition-transform" :class="{ 'rotate-180': open }" viewBox="0 0 20 20">
                                    <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
                                </svg>
                            </button>
                            <div x-show="open" x-transition class="ml-6 mt-1 space-y-1">
                                @foreach($group['items'] as [$routeName, $icon, $labelKey])
                                {{-- ⚠️ حارس Route::has: route() في الـlayout مع cache راوتات قديم يُسقط كل الصفحات بـ500 --}}
                                @continue(! Route::has($routeName))
                                <flux:sidebar.item :icon="$icon" :href="route($routeName)" :current="request()->routeIs($routeName)" wire:navigate>
                                    {{ __($labelKey) }}
                                </flux:sidebar.item>
                                @endforeach
                            </div>
                        </div>
                        @endif
                    @endforeach
                    @endif {{-- /branch: offices --}}

                    @if($currentBranch === 'meetings')
                    <flux:sidebar.item icon="calendar-days" :href="route('meetings.index')" :current="request()->routeIs('meetings.*')" wire:navigate>
                        {{ __('home.meetings_title') }}
                    </flux:sidebar.item>
                    @endif {{-- /branch: meetings --}}

                    @if($currentBranch === 'warehouses')
                    @php
                        // ثلاث مجموعات بإيقاع العمل: ما عندي ← ما تحرّك ← ما أُخرِجه وأضبطه.
                        // ⚠️ عنوانٌ بلا بنود تحته أسوأ من قائمة مسطّحة — فمجموعة «مخرجات
                        //    وضبط» كلها مشروطة بصلاحيتَي بنديها، تُحسبان مرة هنا.
                        $whUser        = auth()->user();
                        $whCanStatement = (bool) $whUser?->can('warehouses.export');
                        $whCanOpening   = $whUser?->hasRole('super-admin') || $whUser?->can('warehouses.opening');
                    @endphp

                    <flux:sidebar.item icon="squares-2x2" :href="route('warehouses.dashboard')" :current="request()->routeIs('warehouses.dashboard')" wire:navigate>
                        {{ __('home.warehouses_dashboard') }}
                    </flux:sidebar.item>

                    {{-- بندٌ واحد بمسمّيين: مدير الإعدادات **يدير** المخازن، وصاحب المخزن
                         **يطالع** مخازنه ليبلغ بروفايل أحدها — وهو مدخله الوحيد إليه،
                         إذ المخزن الفارغ بلا صفٍّ في جدول الأرصدة يُنقر اسمُه. --}}
                    @if($whUser?->can('warehouses.settings') || $whUser?->can('warehouses.index'))
                    <flux:sidebar.item icon="building-office-2" :href="route('warehouse-manage.index')" :current="request()->routeIs('warehouse-manage.*')" wire:navigate>
                        {{ $whUser?->can('warehouses.settings') ? __('home.warehouses_manage_title') : __('home.wh_my_warehouses') }}
                    </flux:sidebar.item>
                    @endif

                    {{-- بندان لمحورين لا لشاشتين متشابهتين: الأول صفٌّ لكل مخزن×صنف
                         («ما في هذا المخزن؟») والثاني صفٌّ لكل صنف («كم عندنا منه؟»).
                         ومحور المخزن أولاً لأن صاحب المخزن الواحد يبدأ منه. --}}
                    <flux:sidebar.group :heading="__('home.wh_group_balances')">
                        <flux:sidebar.item icon="scale" :href="route('warehouses.stock')" :current="request()->routeIs('warehouses.stock')" wire:navigate>
                            {{ __('home.wh_warehouse_balances_title') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="cube" :href="route('warehouses.item-balances')" :current="request()->routeIs('warehouses.item-balances') || request()->routeIs('warehouses.items.show')" wire:navigate>
                            {{ __('home.wh_item_balances_title') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>

                    {{-- رحلة الصنف: وارد ← نقل ← صرف، ثم سجلّها كلها --}}
                    <flux:sidebar.group :heading="__('home.wh_group_movements')">
                        {{-- الوارد يُسجَّل على المخزن الرئيسي وحده، فبندُه على مَن لا رئيسيَّ
                             في نطاقه **فارغ أبداً** لا فارغ اليوم. والمقياس النطاق لا الصلاحية. --}}
                        @if(\App\Support\WarehouseScope::hasMainWarehouse())
                        <flux:sidebar.item icon="inbox-arrow-down" :href="route('warehouses.incoming.index')" :current="request()->routeIs('warehouses.incoming.*')" wire:navigate>
                            {{ __('home.wh_incoming') }}
                        </flux:sidebar.item>
                        @endif

                        <flux:sidebar.item icon="arrows-right-left" :href="route('warehouses.transfers.index')" :current="request()->routeIs('warehouses.transfers.*')" wire:navigate>
                            {{ __('home.wh_transfers') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="arrow-up-tray" :href="route('warehouses.issues.index')" :current="request()->routeIs('warehouses.issues.*')" wire:navigate>
                            {{ __('home.wh_issues') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="queue-list" :href="route('warehouses.movements')" :current="request()->routeIs('warehouses.movements')" wire:navigate>
                            {{ __('home.wh_movements') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>

                    @if($whCanStatement || $whCanOpening)
                    <flux:sidebar.group :heading="__('home.wh_group_outputs')">
                        @if($whCanStatement)
                        <flux:sidebar.item icon="document-text" :href="route('warehouses.statement')" :current="request()->routeIs('warehouses.statement')" wire:navigate>
                            {{ __('home.wh_statement') }}
                        </flux:sidebar.item>
                        @endif

                        @if($whCanOpening)
                        <flux:sidebar.item icon="clipboard-document-list" :href="route('warehouses.opening-balances')" :current="request()->routeIs('warehouses.opening-balances')" wire:navigate>
                            {{ __('home.wh_opening_balances') }}
                        </flux:sidebar.item>
                        @endif
                    </flux:sidebar.group>
                    @endif

                    @endif {{-- /branch: warehouses --}}

                    @if($currentBranch === 'correspondence')
                    {{-- زر «مكاتبة جديدة»: الإنشاء فعل لا مكان، فزرّ لا بند —
                         وهو نمط المشروع (زرّ «إضافة» في رأس كل قائمة). سقالة حتى تُبنى الشاشة. --}}
                    @if(auth()->user()?->can('correspondence.create'))
                        <div class="px-1 pb-2">
                            <span class="flex items-center justify-center gap-2 w-full bg-[#c9a847]/15 text-[#b8962e] dark:text-[#d8b856] border border-[#c9a847]/40 text-xs font-semibold px-3 py-2 rounded-lg cursor-not-allowed"
                                  title="{{ __('home.corr_placeholder_note') }}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                                </svg>
                                {{ __('home.corr_new') }}
                            </span>
                        </div>
                    @endif

                    {{-- العدّادات مكوّن Livewire بـpoll — داخل الفرع وحده --}}
                    @livewire('correspondence.menu-counters')
                    @endif {{-- /branch: correspondence --}}

                    @if($currentBranch === 'contractors')
                    {{-- كل بند بصلاحيته: مَن له التسجيل وحده لا يرى القائمة والتقارير،
                         ومَن له العرض وحده لا يرى شاشة التسجيل — رابطٌ يؤدي إلى ٤٠٣ أسوأ من غيابه.
                         والمجموعة بلا بندٍ ظاهر لا تُرسم (طلب المستخدمة 2026-12-15: «تقارير الحضور» مجموعةٌ
                         مستقلة، فنوع تقارير آخر يأخذ مجموعةً باسمه بجوارها).
                         ⚠️ حارس Route::has على كل بند: route() في الـlayout مع cache راوتات قديم يُسقط كل الصفحات بـ500 --}}
                    @php
                        $ctUser     = auth()->user();
                        $ctIndex    = (bool) $ctUser?->can('contractors.index');
                        $ctRoster   = Route::has('contractors.roster') && $ctUser?->can('contractors.create') && $ctUser?->can('contractors.delete');
                        $ctAttend   = (bool) $ctUser?->can('contractors.attendance');
                        $ctReports  = $ctIndex ? array_filter([
                            'contractors.reports.governorates' => ['chart-bar', 'ct_rep_governorates_title'],
                            'contractors.reports.office'       => ['building-office', 'ct_rep_offices_title'],
                            'contractors.reports.contractor'   => ['user', 'ct_rep_contractor_title'],
                        ], fn ($item, $route) => Route::has($route), ARRAY_FILTER_USE_BOTH) : [];
                    @endphp

                    @if($ctIndex && Route::has('contractors.dashboard'))
                    <flux:sidebar.item icon="squares-2x2" :href="route('contractors.dashboard')" :current="request()->routeIs('contractors.dashboard')" wire:navigate>
                        {{ __('home.ct_dash_title') }}
                    </flux:sidebar.item>
                    @endif

                    @if($ctIndex || $ctRoster)
                    <x-sidebar-group :open="true" :label="__('home.ct_grp_workers')" icon="user-group">
                        @if($ctIndex)
                        <flux:sidebar.item icon="user-group" :href="route('contractors.index')" :current="request()->routeIs('contractors.index')" wire:navigate>
                            {{ __('home.ct_workers') }}
                        </flux:sidebar.item>
                        @endif
                        @if($ctRoster)
                        <flux:sidebar.item icon="arrow-path" :href="route('contractors.roster')" :current="request()->routeIs('contractors.roster')" wire:navigate>
                            {{ __('home.ct_roster_title') }}
                        </flux:sidebar.item>
                        @endif
                    </x-sidebar-group>
                    @endif

                    @if($ctAttend)
                    <x-sidebar-group :open="true" :label="__('home.ct_grp_attendance')" icon="calendar-days">
                        <flux:sidebar.item icon="calendar-days" :href="route('contractors.attendance')" :current="request()->routeIs('contractors.attendance')" wire:navigate>
                            {{ __('home.ct_attendance') }}
                        </flux:sidebar.item>
                        @if(Route::has('contractors.attendance-file'))
                        <flux:sidebar.item icon="table-cells" :href="route('contractors.attendance-file')" :current="request()->routeIs('contractors.attendance-file')" wire:navigate>
                            {{ __('home.ct_att_file_title') }}
                        </flux:sidebar.item>
                        @endif
                    </x-sidebar-group>
                    @endif

                    @if($ctReports)
                    <x-sidebar-group :open="true" :label="__('home.ct_grp_attendance_reports')" icon="chart-bar">
                        @foreach($ctReports as $route => [$icon, $label])
                        <flux:sidebar.item :icon="$icon" :href="route($route)" :current="request()->routeIs($route)" wire:navigate>
                            {{ __('home.'.$label) }}
                        </flux:sidebar.item>
                        @endforeach
                    </x-sidebar-group>
                    @endif
                    @endif {{-- /branch: contractors --}}

                    @if($currentBranch === 'finance')
                    {{-- ⚠️ حارس Route::has على كل بند: route() في الـlayout مع cache راوتات قديم يُسقط كل الصفحات بـ500 --}}
                    {{-- «الإجمالي العام» — الحسابات الأربعة في صفحة واحدة (المرحلة ٣) --}}
                    @if(Route::has('finance.total') && auth()->user()?->can(\App\Support\Finance\FinanceAccess::TOTAL_VIEW))
                        <flux:sidebar.item icon="table-cells" :href="route('finance.total')" :current="request()->routeIs('finance.total')" wire:navigate>
                            {{ __('home.fin_general_total') }}
                        </flux:sidebar.item>
                    @endif
                    @if(Route::has('finance.reports') && auth()->user()?->can(\App\Support\Finance\FinanceAccess::REPORTS))
                        <flux:sidebar.item icon="document-chart-bar" :href="route('finance.reports')" :current="request()->routeIs('finance.reports')" wire:navigate>
                            {{ __('home.fin_reports') }}
                        </flux:sidebar.item>
                    @endif
                    {{-- «وحدتي» لمن يفتح وحدةً واحدة، ومَن يفتح أكثر (الأدمن · عارض الإجمالي) تُسرد وحداته تحت
                         عنوان «الوحدات» بأسمائها كاملة (قرار المستخدمة 2026-11-15: الوحدات خلف صفحة الإجمالي غير عملية —
                         الشغل كله من صفحة الوحدة). والمفتوحة منها معلَّمة. --}}
                    @php $finUnits = \App\Support\Finance\FinanceAccess::viewableUnits(auth()->user()); @endphp
                    @if($finUnits->count() === 1 && Route::has('finance.unit'))
                        <flux:sidebar.item icon="building-office" :href="route('finance.unit', $finUnits->first())" :current="request()->routeIs('finance.unit*')" wire:navigate>
                            {{ __('home.fin_my_unit') }}
                        </flux:sidebar.item>
                    @elseif($finUnits->isNotEmpty() && Route::has('finance.unit'))
                        <flux:sidebar.group :heading="__('home.fin_units_menu')">
                            @foreach($finUnits as $finUnit)
                                <flux:sidebar.item icon="building-office" :href="route('finance.unit', $finUnit)" :current="request()->routeIs('finance.unit*') && (int) request()->route('financeUnit')?->id === $finUnit->id" wire:navigate>
                                    {{ $finUnit->name }}
                                </flux:sidebar.item>
                            @endforeach
                        </flux:sidebar.group>
                    @endif
                    @endif {{-- /branch: finance --}}

                    @if($currentBranch === 'feedback')
                    {{-- خمس مجموعات قابلة للطيّ (طلب المستخدمة 2026-12-09): الأرقام والتحليل · النصوص الحرة ·
                         الشاشات التفصيلية · البلاغات والرسائل · المراجعة. المجموعة التي لا بند ظاهراً للمستخدم فيها لا تظهر،
                         وتُفتح كلها افتراضياً إلا «المراجعة» (أمنية نادرة الاستعمال) — وأي مجموعة فيها الصفحة الحالية تُفتح.
                         ⚠️ كل بند يبقى بحارس صلاحيته كما كان: رابط يؤدي إلى ٤٠٣ أسوأ من غيابه. --}}
                    @php
                        $fbUser    = auth()->user();
                        $fbView    = $fbUser?->can('feedback.view');
                        $fbOpinions = Route::has('feedback-results.opinions') && \App\Support\FeedbackResults\FeedbackAccess::canViewOpinions($fbUser);
                        $fbSatis   = Route::has('feedback-results.satisfaction') && $fbView;
                        $fbMsgTypes = Route::has('feedback-results.messages')
                            ? \App\Support\FeedbackResults\FeedbackAccess::viewableMessageTypes($fbUser) : [];
                        $fbRejected = $fbUser?->can('feedback.rejected');
                        // آراء جديدة تنتظر إجراءً (بنطاقه) — شارة بند «آراء المواطنين»
                        $fbNew = $fbOpinions ? array_sum(\App\Support\FeedbackResults\OpinionsQuery::newCounts($fbUser)) : 0;

                    @endphp

                    {{-- ١) الأرقام والتحليل --}}
                    @if($fbView || $fbSatis)
                    <x-sidebar-group :open="true" :label="__('home.fr_grp_numbers')" icon="chart-bar">
                        @if($fbView)
                        <flux:sidebar.item icon="squares-2x2" :href="route('feedback-results.dashboard')" :current="request()->routeIs('feedback-results.dashboard')" wire:navigate>
                            {{ __('home.fr_menu_dashboard') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="chart-bar" :href="route('feedback-results.digital-summary')" :current="request()->routeIs('feedback-results.digital-summary')" wire:navigate>
                            {{ __('home.fr_menu_dg_summary') }}
                        </flux:sidebar.item>
                        @endif

                        {{-- مدى رضا المواطن — بالعرض العام ونطاق المحافظات (الكارت بمحافظة ومقر) --}}
                        @if($fbSatis)
                        <flux:sidebar.item icon="face-smile" :href="route('feedback-results.satisfaction')" :current="request()->routeIs('feedback-results.satisfaction')" wire:navigate>
                            {{ __('home.fr_menu_satisfaction') }}
                        </flux:sidebar.item>
                        @endif
                    </x-sidebar-group>
                    @endif

                    {{-- ٢) النصوص الحرة: «آراء المواطنين» بصلاحيتها وحدها أو بالعرض العام --}}
                    @if($fbOpinions)
                    <x-sidebar-group :open="true" :label="__('home.fr_grp_texts')" icon="chat-bubble-left-right">
                        <flux:sidebar.item icon="chat-bubble-left-right" :href="route('feedback-results.opinions')" :current="request()->routeIs('feedback-results.opinions')" :badge="$fbNew ?: null" badge-color="amber" wire:navigate>
                            {{ __('home.fr_opinions') }}
                        </flux:sidebar.item>

                        @if(Route::has('notifications.index') && \Illuminate\Support\Facades\Schema::hasTable('app_notifications') && \App\Support\FeedbackResults\FeedbackAccess::canReceiveNotifications($fbUser))
                        <flux:sidebar.item icon="bell" :href="route('notifications.index')" :current="request()->routeIs('notifications.index')" wire:navigate>
                            {{ __('home.nt_title') }}
                        </flux:sidebar.item>
                        @endif
                    </x-sidebar-group>
                    @endif

                    {{-- ٣) الشاشات التفصيلية (بالعرض العام) --}}
                    @if($fbView)
                    <x-sidebar-group :open="true" :label="__('home.fr_grp_screens')" icon="rectangle-stack">
                        <flux:sidebar.item icon="star" :href="route('feedback-results.ratings')" :current="request()->routeIs('feedback-results.ratings')" wire:navigate>
                            {{ __('home.fr_ratings') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="light-bulb" :href="route('feedback-results.suggestions')" :current="request()->routeIs('feedback-results.suggestions')" wire:navigate>
                            {{ __('home.fr_suggestions') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="device-phone-mobile" :href="route('feedback-results.digital')" :current="request()->routeIs('feedback-results.digital')" wire:navigate>
                            {{ __('home.fr_menu_digital') }}
                        </flux:sidebar.item>
                    </x-sidebar-group>
                    @endif

                    {{-- ٤) البلاغات والرسائل — لكل نوعٍ صلاحيته (الشكر بالعرض، والبلاغات للسوبر أدمن وحده) --}}
                    @if($fbMsgTypes !== [])
                    <x-sidebar-group :open="true" :label="__('home.fr_grp_messages')" icon="inbox">
                        @foreach($fbMsgTypes as $msgType)
                        <flux:sidebar.item :icon="\App\Models\FeedbackMessage::config($msgType)['icon']" :href="route('feedback-results.messages', $msgType)" :current="request()->routeIs('feedback-results.messages') && request()->route('messageType') === $msgType" wire:navigate>
                            {{ __('home.fr_menu_msg_'.$msgType) }}
                        </flux:sidebar.item>
                        @endforeach
                    </x-sidebar-group>
                    @endif

                    {{-- ٥) المراجعة (أمنية) — مطوية افتراضياً، وتُفتح إن كانت الصفحة الحالية فيها --}}
                    @if($fbRejected)
                    <x-sidebar-group :open="request()->routeIs('feedback-results.rejected')" :label="__('home.fr_grp_review')" icon="shield-exclamation">
                        <flux:sidebar.item icon="shield-exclamation" :href="route('feedback-results.rejected')" :current="request()->routeIs('feedback-results.rejected')" wire:navigate>
                            {{ __('home.fr_rejected') }}
                        </flux:sidebar.item>
                    </x-sidebar-group>
                    @endif
                    @endif {{-- /branch: feedback --}}

                    @if($currentBranch === 'system')

                    <flux:sidebar.item icon="squares-2x2" :href="route('system-dashboard')" :current="request()->routeIs('system-dashboard')" wire:navigate>
                        {{ __('home.system_dashboard') }}
                    </flux:sidebar.item>

                    {{-- المستخدمون والأدوار — super-admin فقط حالياً --}}
                    @if(auth()->user()?->hasRole('super-admin'))
                    <div x-data="{ open: {{ request()->routeIs('users.*') || request()->routeIs('roles.*') ? 'true' : 'false' }} }">
                        <button @click="open = !open"
                            class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                            </svg>
                            <span class="ml-2">{{ __('home.users_settings') }}</span>
                            <svg class="ml-auto w-4 h-4 transition-transform" :class="{ 'rotate-180': open }" viewBox="0 0 20 20">
                                <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
                            </svg>
                        </button>
                        <div x-show="open" x-transition class="ml-6 mt-1 space-y-1 overflow-hidden [&_[data-content]]:text-xs! [&_[data-content]]:min-w-0">
                            <flux:sidebar.item icon="users" :href="route('users.index')" :current="request()->routeIs('users.*')" wire:navigate>
                                {{ __('home.users') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="shield-check" :href="route('roles.index')" :current="request()->routeIs('roles.*')" wire:navigate>
                                {{ __('home.roles') }}
                            </flux:sidebar.item>
                        </div>
                    </div>

                    @endif

                    {{-- منشئ الاستبيانات — ⚠️ Route::has: الرابط في الـlayout يُطلب من كل صفحة --}}
                    @if(Route::has('surveys.index') && \App\Models\Survey::canOpenList(auth()->user()))
                    <flux:sidebar.item icon="clipboard-document-list" :href="route('surveys.index')" :current="request()->routeIs('surveys.*')" wire:navigate>
                        {{ __('home.sv_title') }}
                    </flux:sidebar.item>
                    @endif

                    {{-- إعدادات المقرات (القوائم المرجعية للمقرات) --}}
                    @if(auth()->user()?->can('offices.settings'))
                    <div x-data="{ open: {{ request()->routeIs('office-types.*') || request()->routeIs('location-descriptions.*') || request()->routeIs('work-systems.*') || request()->routeIs('working-hours.*') || request()->routeIs('connection-types.*') || request()->routeIs('device-types.*') || request()->routeIs('office-equipment-items.*') || request()->routeIs('contractual-statuses.*') || request()->routeIs('structural-conditions.*') || request()->routeIs('disabilities-access.*') || request()->routeIs('fire-safety.*') || request()->routeIs('document-photocopying-services.*') || request()->routeIs('buffet-services.*') || request()->routeIs('cleanliness-contracts.*') || request()->routeIs('microfilm-options.*') ? 'true' : 'false' }} }">
                        <button @click="open = !open"
                            class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />
                            </svg>
                            <span class="ml-2">{{ __('home.program_settings') }}</span>
                            <svg class="ml-auto w-4 h-4 transition-transform"
                                :class="{ 'rotate-180': open }"
                                viewBox="0 0 20 20">
                                <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
                            </svg>
                        </button>
                        <div x-show="open" x-transition class="ml-6 mt-1 space-y-1 overflow-hidden [&_[data-content]]:text-xs! [&_[data-content]]:min-w-0">
                            <flux:sidebar.item icon="tag" :href="route('office-types.index')" :current="request()->routeIs('office-types.*')" wire:navigate>
                                {{ __('home.offices_type') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="map-pin" :href="route('location-descriptions.index')" :current="request()->routeIs('location-descriptions.*')" wire:navigate>
                                {{ __('home.location_description') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="clock" :href="route('work-systems.index')" :current="request()->routeIs('work-systems.*')" wire:navigate>
                                {{ __('home.work_systems') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="calendar-days" :href="route('working-hours.index')" :current="request()->routeIs('working-hours.*')" wire:navigate>
                                {{ __('home.working_hours_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="signal" :href="route('connection-types.index')" :current="request()->routeIs('connection-types.*')" wire:navigate>
                                {{ __('home.connection_types') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="computer-desktop" :href="route('device-types.index')" :current="request()->routeIs('device-types.*')" wire:navigate>
                                {{ __('home.device_types') }}
                            </flux:sidebar.item>
                            @if(Route::has('office-equipment-items.index'))
                            <flux:sidebar.item icon="wrench-screwdriver" :href="route('office-equipment-items.index')" :current="request()->routeIs('office-equipment-items.*')" wire:navigate>
                                {{ __('home.oe_title') }}
                            </flux:sidebar.item>
                            @endif
                            <flux:sidebar.item icon="document-text" :href="route('contractual-statuses.index')" :current="request()->routeIs('contractual-statuses.*')" wire:navigate>
                                {{ __('home.contractual_statuses') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="building-office-2" :href="route('structural-conditions.index')" :current="request()->routeIs('structural-conditions.*')" wire:navigate>
                                {{ __('home.structural_conditions') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="user-group" :href="route('disabilities-access.index')" :current="request()->routeIs('disabilities-access.*')" wire:navigate>
                                {{ __('home.disabilities_access_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="fire" :href="route('fire-safety.index')" :current="request()->routeIs('fire-safety.*')" wire:navigate>
                                {{ __('home.fire_safety_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="document-duplicate" :href="route('document-photocopying-services.index')" :current="request()->routeIs('document-photocopying-services.*')" wire:navigate>
                                {{ __('home.document_photocopying_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="cake" :href="route('buffet-services.index')" :current="request()->routeIs('buffet-services.*')" wire:navigate>
                                {{ __('home.buffet_service_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="sparkles" :href="route('cleanliness-contracts.index')" :current="request()->routeIs('cleanliness-contracts.*')" wire:navigate>
                                {{ __('home.cleanliness_contract_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="film" :href="route('microfilm-options.index')" :current="request()->routeIs('microfilm-options.*')" wire:navigate>
                                {{ __('home.microfilm_option_title') }}
                            </flux:sidebar.item>
                        </div>
                    </div>
                    @endif

                    {{-- إعدادات السيارات (القوائم المرجعية للسيارات) --}}
                    @if(auth()->user()?->can('offices.settings'))
                    <div x-data="{ open: {{ request()->routeIs('vehicle-types.*', 'vehicle-brands.*', 'vehicle-work-systems.*', 'vehicle-working-hours.*', 'vehicle-device-types.*', 'vehicle-equipment-items.*') ? 'true' : 'false' }} }">
                        <button @click="open = !open"
                            class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />
                            </svg>
                            <span class="ml-2">{{ __('home.vehicle_settings') }}</span>
                            <svg class="ml-auto w-4 h-4 transition-transform"
                                :class="{ 'rotate-180': open }"
                                viewBox="0 0 20 20">
                                <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
                            </svg>
                        </button>
                        <div x-show="open" x-transition class="ml-6 mt-1 space-y-1 overflow-hidden [&_[data-content]]:text-xs! [&_[data-content]]:min-w-0">
                            <flux:sidebar.item icon="truck" :href="route('vehicle-types.index')" :current="request()->routeIs('vehicle-types.*')" wire:navigate>
                                {{ __('home.vehicle_types_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="tag" :href="route('vehicle-brands.index')" :current="request()->routeIs('vehicle-brands.*')" wire:navigate>
                                {{ __('home.vehicle_brands_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="clock" :href="route('vehicle-work-systems.index')" :current="request()->routeIs('vehicle-work-systems.*')" wire:navigate>
                                {{ __('home.vehicle_work_systems_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="calendar-days" :href="route('vehicle-working-hours.index')" :current="request()->routeIs('vehicle-working-hours.*')" wire:navigate>
                                {{ __('home.vehicle_working_hours_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="computer-desktop" :href="route('vehicle-device-types.index')" :current="request()->routeIs('vehicle-device-types.*')" wire:navigate>
                                {{ __('home.vehicle_device_types_title') }}
                            </flux:sidebar.item>
                            @if(Route::has('vehicle-equipment-items.index'))
                            <flux:sidebar.item icon="wrench-screwdriver" :href="route('vehicle-equipment-items.index')" :current="request()->routeIs('vehicle-equipment-items.*')" wire:navigate>
                                {{ __('home.ve_title') }}
                            </flux:sidebar.item>
                            @endif
                        </div>
                    </div>
                    @endif

                    {{-- إعدادات رأي المواطن (المستندات المطلوبة للمعاملات) — سوبر أدمن وحده، و⚠️ Route::has لأن الرابط في الـlayout يُطلب من كل صفحة --}}
                    @if(auth()->user()?->hasRole('super-admin'))
                    <div x-data="{ open: {{ request()->routeIs('portal-transactions.*') ? 'true' : 'false' }} }">
                        <button @click="open = !open"
                            class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 01-2.555-.337A5.972 5.972 0 015.41 20.97a5.969 5.969 0 01-.474-.065 4.48 4.48 0 00.978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z" /></svg>
                            <span class="ml-2">{{ __('home.citizen_settings') }}</span>
                            <svg class="ml-auto w-4 h-4 transition-transform" :class="{ 'rotate-180': open }" viewBox="0 0 20 20">
                                <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
                            </svg>
                        </button>
                        <div x-show="open" x-transition class="ml-6 mt-1 space-y-1 overflow-hidden [&_[data-content]]:text-xs! [&_[data-content]]:min-w-0">
                            @if(Route::has('portal-transactions.index'))
                            <flux:sidebar.item icon="document-text" :href="route('portal-transactions.index')" :current="request()->routeIs('portal-transactions.*')" wire:navigate>
                                {{ __('home.pt_title') }}
                            </flux:sidebar.item>
                            @endif
                        </div>
                    </div>
                    @endif

                    {{-- إعدادات النظام (تجميد النظام · دليل التصميم) — سوبر أدمن وحده، و⚠️ Route::has لأن الرابط في الـlayout يُطلب من كل صفحة --}}
                    @if(auth()->user()?->hasRole('super-admin'))
                    <div x-data="{ open: {{ request()->routeIs('system-freeze', 'design-guide') ? 'true' : 'false' }} }">
                        <button @click="open = !open"
                            class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                            <span class="ml-2">{{ __('home.system_group_settings') }}</span>
                            <svg class="ml-auto w-4 h-4 transition-transform" :class="{ 'rotate-180': open }" viewBox="0 0 20 20">
                                <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
                            </svg>
                        </button>
                        <div x-show="open" x-transition class="ml-6 mt-1 space-y-1 overflow-hidden [&_[data-content]]:text-xs! [&_[data-content]]:min-w-0">
                            @if(Route::has('system-freeze'))
                            <flux:sidebar.item icon="lock-closed" :href="route('system-freeze')" :current="request()->routeIs('system-freeze')" wire:navigate>
                                {{ __('home.freeze_page') }}
                                @if(\App\Support\SystemFreeze::isActive())
                                    <span class="ms-1 inline-block w-2 h-2 rounded-full bg-amber-500 align-middle"></span>
                                @endif
                            </flux:sidebar.item>
                            @endif
                            @if(Route::has('design-guide'))
                            <flux:sidebar.item icon="swatch" :href="route('design-guide')" :current="request()->routeIs('design-guide')" wire:navigate>
                                {{ __('home.design_guide') }}
                            </flux:sidebar.item>
                            @endif
                        </div>
                    </div>
                    @endif

                    {{-- إعدادات المخازن (الأصناف + الأنواع + الوحدات — إدارة المخازن نفسها انتقلت لفرع المخازن) — صلاحية warehouses.settings --}}
                    @if(auth()->user()?->can('warehouses.settings'))
                    <div x-data="{ open: {{ request()->routeIs('items.*') || request()->routeIs('item-categories.*') || request()->routeIs('warehouse-types.*') || request()->routeIs('item-units.*') ? 'true' : 'false' }} }">
                        <button @click="open = !open"
                            class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                            </svg>
                            <span class="ml-2">{{ __('home.warehouse_settings') }}</span>
                            <svg class="ml-auto w-4 h-4 transition-transform" :class="{ 'rotate-180': open }" viewBox="0 0 20 20">
                                <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
                            </svg>
                        </button>
                        <div x-show="open" x-transition class="ml-6 mt-1 space-y-1 overflow-hidden [&_[data-content]]:text-xs! [&_[data-content]]:min-w-0">
                            <flux:sidebar.item icon="cube" :href="route('items.index')" :current="request()->routeIs('items.*')" wire:navigate>
                                {{ __('home.items_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="squares-2x2" :href="route('item-categories.index')" :current="request()->routeIs('item-categories.*')" wire:navigate>
                                {{ __('home.item_categories_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="tag" :href="route('warehouse-types.index')" :current="request()->routeIs('warehouse-types.*')" wire:navigate>
                                {{ __('home.warehouse_types_title') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="scale" :href="route('item-units.index')" :current="request()->routeIs('item-units.*')" wire:navigate>
                                {{ __('home.item_units_title') }}
                            </flux:sidebar.item>
                        </div>
                    </div>
                    @endif

                    {{-- إعدادات العاملين بالتعاقد (حالات الحضور) — صلاحية contractors.settings --}}
                    @if(auth()->user()?->can('contractors.settings'))
                    <div x-data="{ open: {{ request()->routeIs('attendance-statuses.*', 'professions.*', 'official-holidays.*') ? 'true' : 'false' }} }">
                        <button @click="open = !open"
                            class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                            </svg>
                            <span class="ml-2">{{ __('home.ct_settings') }}</span>
                            <svg class="ml-auto w-4 h-4 transition-transform" :class="{ 'rotate-180': open }" viewBox="0 0 20 20">
                                <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
                            </svg>
                        </button>
                        <div x-show="open" x-transition class="ml-6 mt-1 space-y-1 overflow-hidden [&_[data-content]]:text-xs! [&_[data-content]]:min-w-0">
                            <flux:sidebar.item icon="calendar-days" :href="route('attendance-statuses.index')" :current="request()->routeIs('attendance-statuses.*')" wire:navigate>
                                {{ __('home.ct_statuses') }}
                            </flux:sidebar.item>
                            {{-- ⚠️ Route::has: الرابط في الـlayout، وcache راوتات قديم يوقع كل الصفحات بـ500 --}}
                            @if(Route::has('professions.index'))
                            <flux:sidebar.item icon="identification" :href="route('professions.index')" :current="request()->routeIs('professions.*')" wire:navigate>
                                {{ __('home.ct_professions') }}
                            </flux:sidebar.item>
                            @endif
                            {{-- العطلات الرسمية: سوبر أدمن وحده — و⚠️ Route::has لأن الرابط في الـlayout
                                 يُطلب من كل صفحة، فcache راوتات قديم يوقع النظام كله بـ500 --}}
                            @if(auth()->user()?->hasRole('super-admin') && Route::has('official-holidays.index'))
                            <flux:sidebar.item icon="calendar" :href="route('official-holidays.index')" :current="request()->routeIs('official-holidays.*')" wire:navigate>
                                {{ __('home.ct_holidays') }}
                            </flux:sidebar.item>
                            @endif
                        </div>
                    </div>
                    @endif

                    {{-- إعدادات الشئون المالية (عناصر أبنية المحاكم) — سوبر أدمن وحده،
                         و⚠️ Route::has لأن الرابط في الـlayout يُطلب من كل صفحة --}}
                    @if(auth()->user()?->hasRole('super-admin') && Route::has('court-building-items.index'))
                    <div x-data="{ open: {{ request()->routeIs('court-building-items.*', 'finance-units.*') ? 'true' : 'false' }} }">
                        <button @click="open = !open"
                            class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ml-2">{{ __('home.fin_settings') }}</span>
                            <svg class="ml-auto w-4 h-4 transition-transform" :class="{ 'rotate-180': open }" viewBox="0 0 20 20">
                                <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
                            </svg>
                        </button>
                        <div x-show="open" x-transition class="ml-6 mt-1 space-y-1 overflow-hidden [&_[data-content]]:text-xs! [&_[data-content]]:min-w-0">
                            <flux:sidebar.item icon="list-bullet" :href="route('court-building-items.index')" :current="request()->routeIs('court-building-items.*')" wire:navigate>
                                {{ __('home.fin_items_title') }}
                            </flux:sidebar.item>
                            @if(Route::has('finance-units.index'))
                                <flux:sidebar.item icon="building-library" :href="route('finance-units.index')" :current="request()->routeIs('finance-units.*')" wire:navigate>
                                    {{ __('home.fin_units_title') }}
                                </flux:sidebar.item>
                            @endif
                        </div>
                    </div>
                    @endif

                    {{-- إعدادات المراسلات (أطراف المراسلات) — صلاحية correspondence.settings --}}
                    @if(auth()->user()?->can('correspondence.settings'))
                    <div x-data="{ open: {{ request()->routeIs('correspondence-entities.*') ? 'true' : 'false' }} }">
                        <button @click="open = !open"
                            class="nested-menu-btn flex items-center w-full px-3 py-2 font-medium rounded text-zinc-600 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-white transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
                            </svg>
                            <span class="ml-2">{{ __('home.corr_settings') }}</span>
                            <svg class="ml-auto w-4 h-4 transition-transform" :class="{ 'rotate-180': open }" viewBox="0 0 20 20">
                                <path d="M5 8l5 5 5-5" fill="none" stroke="currentColor"/>
                            </svg>
                        </button>
                        <div x-show="open" x-transition class="ml-6 mt-1 space-y-1 overflow-hidden [&_[data-content]]:text-xs! [&_[data-content]]:min-w-0">
                            <flux:sidebar.item icon="building-library" :href="route('correspondence-entities.index')" :current="request()->routeIs('correspondence-entities.*')" wire:navigate>
                                {{ __('home.corr_entities_title') }}
                            </flux:sidebar.item>
                        </div>
                    </div>
                    @endif

                    @endif {{-- /branch: system --}}
                    
                </flux:sidebar.group>
                
            </flux:sidebar.nav>
        </flux:sidebar>

        {{-- Navbar: visible on all screen sizes --}}
        <flux:header class="border-b border-[#b8962e]" style="background-color: #c9a847;">
            {{-- Mobile sidebar toggle --}}
            <flux:sidebar.toggle class="lg:hidden text-[#c9a847]" icon="bars-2" inset="left" />

            <flux:spacer />

            {{-- 📲 تثبيت التطبيق — يظهر حين يقبل المتصفح التثبيت (أندرويد/كمبيوتر) أو على آيفون (تعليمات)،
                 ويختفي داخل التطبيق المثبَّت. المنطق في resources/js/pwa-install.js. --}}
            <div x-data="pwaInstall">
                {{-- display:none مبدئياً: لا يومض قبل أن يقرر Alpine (x-show يزيله حين يظهر) --}}
                <button type="button" x-show="visible" style="display: none" @click="install()"
                        class="flex items-center gap-1.5 h-9 px-2.5 rounded-lg hover:bg-black/10 transition text-white text-sm font-semibold"
                        title="{{ __('home.pwa_install') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2"/>
                    </svg>
                    <span>{{ __('home.pwa_install') }}</span>
                </button>

                <template x-teleport="body">
                    <div x-show="showIos" x-transition.opacity @keydown.escape.window="showIos = false"
                         class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-4"
                         @click.self="showIos = false">
                        <div class="w-full max-w-sm rounded-2xl bg-white dark:bg-zinc-900 shadow-xl p-5 space-y-4" dir="rtl">
                            <div class="flex items-center gap-3">
                                <img src="/icons/icon-192.png" alt="" class="w-11 h-11">
                                <h2 class="text-base font-semibold text-zinc-800 dark:text-zinc-100">{{ __('home.pwa_ios_title') }}</h2>
                            </div>
                            <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('home.pwa_ios_intro') }}</p>
                            <ol class="space-y-3 text-sm text-zinc-700 dark:text-zinc-200">
                                @foreach(['pwa_ios_step1', 'pwa_ios_step2', 'pwa_ios_step3'] as $n => $step)
                                    <li class="flex items-start gap-3">
                                        <span class="shrink-0 w-6 h-6 rounded-full bg-[#c9a847] text-white text-xs font-bold grid place-items-center">{{ $n + 1 }}</span>
                                        <span class="pt-0.5">{{ __('home.'.$step) }}</span>
                                    </li>
                                @endforeach
                            </ol>
                            <p class="text-xs text-zinc-400">{{ __('home.pwa_ios_safari_note') }}</p>
                            <button type="button" @click="showIos = false"
                                    class="w-full py-2 rounded-lg bg-[#c9a847] hover:bg-[#b8962e] text-white text-sm font-medium transition">
                                {{ __('home.close') }}
                            </button>
                        </div>
                    </div>
                </template>
            </div>

            {{-- ✉️ الظرف — المؤشّر الوحيد الظاهر لمن يعمل في فرع آخر.
                 قائمة الفروع dropdown مقفول، فعدّادٌ عليها يكون مدفوناً.
                 blade لا Livewire: يتحدّث مع كل تنقّل (الشريط ليس داخل @persist)،
                 والـpoll محصور في عدّادات منيو الفرع. ولا قائمة منسدلة — تلك شغل الجرس. --}}
            @php $counters = app(\App\Support\CorrespondenceCounters::class); @endphp
            @if($counters->envelopeVisible())
                @php $inboxCount = $counters->inbox(); @endphp
                <a href="{{ route('correspondence.inbox') }}" wire:navigate
                   class="relative flex items-center justify-center w-9 h-9 rounded-lg hover:bg-black/10 transition"
                   title="{{ $inboxCount > 0 ? __('home.corr_envelope_title', ['count' => $inboxCount]) : __('home.corr_envelope_empty') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-white" fill="none"
                         viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/>
                    </svg>
                    @if($inboxCount > 0)
                        <span class="absolute -top-0.5 -end-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold grid place-items-center">
                            {{ $inboxCount > 99 ? '99+' : $inboxCount }}
                        </span>
                    @endif
                </a>
            @endif

            {{-- 📋 «استبيانات مطلوبة منك» — في الشريط لا المنيو: المنيو يتبدّل بالفرع، والاستبيان موجَّهٌ لمن في أي فرع.
                 تظهر لمن له استبيانٌ موجَّه وحده، والعدد ما لم يُملأ بعد (Survey::pendingCountFor).
                 ⚠️ حارس Route::has: route() في الـlayout مع cache راوتات قديم يُسقط كل الصفحات بـ500 --}}
            @if(Route::has('my-surveys') && \Illuminate\Support\Facades\Schema::hasTable('survey_filler_role') && \App\Models\Survey::hasFillableFor(auth()->user()))
                @php $surveysPending = \App\Models\Survey::pendingCountFor(auth()->user()); @endphp
                <a href="{{ route('my-surveys') }}" wire:navigate data-surveys-icon
                   class="relative flex items-center justify-center w-9 h-9 rounded-lg hover:bg-black/10 transition"
                   title="{{ $surveysPending > 0 ? __('home.sv_icon_pending', ['count' => $surveysPending]) : __('home.sv_mine_title') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z"/>
                    </svg>
                    @if($surveysPending > 0)
                        <span class="absolute -top-0.5 -end-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold grid place-items-center">
                            {{ $surveysPending > 99 ? '99+' : $surveysPending }}
                        </span>
                    @endif
                </a>
            @endif

            {{-- 🔔 جرس التنبيهات (مركز التنبيهات): لمن يملك feedback.notifications وحده.
                 ⚠️ الحارس Route::has + Schema::hasTable: الشريط يُرسم في كل صفحة، وبين git pull وmigrate
                 (أو مع cache راوتات قديم) كان سيُسقطها كلها. --}}
            @if(Route::has('notifications.index') && \Illuminate\Support\Facades\Schema::hasTable('app_notifications') && \App\Support\FeedbackResults\FeedbackAccess::canReceiveNotifications(auth()->user()))
                @livewire('notifications.bell')
            @endif

            {{-- User dropdown with gold styling --}}
            <flux:dropdown position="bottom" align="end">
                <button type="button"
                        class="flex items-center gap-2 px-3 py-1.5 rounded-lg hover:bg-black/10 transition">
                    <div class="w-8 h-8 rounded-full flex items-center justify-center text-[#c9a847] text-sm font-bold"
                         style="background-color: rgba(255,255,255,0.25);">
                        {{ auth()->user()->initials() }}
                    </div>
                    <span class="hidden sm:block text-sm font-semibold text-white">
                        {{ auth()->user()->name }}
                    </span>
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-white" fill="none"
                         viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>

                <flux:menu>
                    <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                        <flux:avatar
                            :name="auth()->user()->name"
                            :initials="auth()->user()->initials()"
                        />
                        <div class="grid flex-1 text-start text-sm leading-tight">
                            <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                            <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                        </div>
                    </div>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item
                                as="button"
                                type="submit"
                                icon="arrow-right-start-on-rectangle"
                                class="w-full cursor-pointer"
                                data-test="logout-button"
                            >
                                {{ __('Log out') }}
                            </flux:menu.item>
                        </form>
                    </flux:menu.radio.group>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts

        {{-- حفظ موضع الـ scroll عند النقر على pagination --}}
        <script>
            document.addEventListener('livewire:initialized', function () {
                var savedScroll = null;

                document.addEventListener('click', function (e) {
                    if (e.target.closest('[wire\\:click*="Page"]') || e.target.closest('[wire\\:click*="page"]')) {
                        savedScroll = window.scrollY;
                    }
                });

                Livewire.hook('commit', function (ref) {
                    var succeed = ref.succeed;
                    if (savedScroll !== null) {
                        var scroll = savedScroll;
                        savedScroll = null;
                        succeed(function () {
                            requestAnimationFrame(function () {
                                window.scrollTo({ top: scroll, behavior: 'instant' });
                            });
                        });
                    }
                });
            });
        </script>

        {{-- معالجة "This page has expired" (419): حفظ البيانات وإعادة التحميل بصمت ثم استرجاعها --}}
        <script>
            (function () {
                const fieldSelector = '[wire\\:model], [wire\\:model\\.live], [wire\\:model\\.blur], [wire\\:model\\.lazy], [wire\\:model\\.defer]';

                const backupKey = () => 'form_backup:' + window.location.pathname + window.location.search;

                const modelName = (el) =>
                    el.getAttribute('wire:model')
                    || el.getAttribute('wire:model.live')
                    || el.getAttribute('wire:model.blur')
                    || el.getAttribute('wire:model.lazy')
                    || el.getAttribute('wire:model.defer');

                function collectFields() {
                    const data = {};
                    document.querySelectorAll(fieldSelector).forEach((el) => {
                        const name = modelName(el);
                        if (!name || el.type === 'file') return;
                        if (el.type === 'checkbox') {
                            data[name] = el.checked;
                        } else if (el.type === 'radio') {
                            if (el.checked) data[name] = el.value;
                        } else {
                            data[name] = el.value;
                        }
                    });
                    return data;
                }

                function restoreFields(data) {
                    Object.entries(data).forEach(([name, value]) => {
                        const esc = name.replace(/(["\\])/g, '\\$1');
                        const els = document.querySelectorAll(
                            '[wire\\:model="' + esc + '"],[wire\\:model\\.live="' + esc + '"],[wire\\:model\\.blur="' + esc + '"],[wire\\:model\\.lazy="' + esc + '"],[wire\\:model\\.defer="' + esc + '"]'
                        );
                        els.forEach((el) => {
                            if (el.type === 'file') return;
                            if (el.type === 'checkbox') {
                                el.checked = !!value;
                            } else if (el.type === 'radio') {
                                el.checked = (el.value == value);
                            } else {
                                el.value = value;
                            }
                            el.dispatchEvent(new Event('input', { bubbles: true }));
                            el.dispatchEvent(new Event('change', { bubbles: true }));
                        });
                    });
                }

                // الاسترجاع — يُستدعى بعد ما Livewire يجهّز الحقول فعلاً
                function tryRestore() {
                    if (! document.querySelector('[data-form-recovery]')) return;
                    const saved = sessionStorage.getItem(backupKey());
                    if (! saved) return;
                    try { restoreFields(JSON.parse(saved)); } catch (e) {}
                    sessionStorage.removeItem(backupKey());
                }

                // تسجيل اعتراض الـ 419 (Livewire 4): حفظ البيانات ثم إعادة التحميل
                document.addEventListener('livewire:init', () => {
                    Livewire.interceptRequest(({ onError }) => {
                        onError(({ response, preventDefault }) => {
                            if (! response || response.status !== 419) return;
                            preventDefault(); // يمنع رسالة "This page has expired" الإنجليزية
                            if (document.querySelector('[data-form-recovery]')) {
                                try {
                                    sessionStorage.setItem(backupKey(), JSON.stringify(collectFields()));
                                } catch (e) {}
                            }
                            window.location.reload();
                        });
                    });
                });

                // الاسترجاع يشتغل بعد تجهيز Livewire الكامل (وكذلك بعد تنقّل SPA)
                document.addEventListener('livewire:initialized', tryRestore);
                document.addEventListener('livewire:navigated', tryRestore);
            })();
        </script>
    </body>
</html>
