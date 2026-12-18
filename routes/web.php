<?php

use Illuminate\Support\Facades\Route;

// الجذر يفتح شاشة الدخول؛ بوابة رأي المواطن العامة على /feedback مباشرة
Route::redirect('/', '/login')->name('home');

// بوابة رأي المواطن — صفحات عامة (بدون تسجيل دخول): اقتراح / تقييم
Route::view('feedback', 'feedback.landing')->name('feedback');
// رابط ذكي لتحميل التطبيقات: App Store لجهاز آيفون وGoogle Play لغيره — قبل المسار العام {messageType}
Route::get('feedback/app/{app}', \App\Http\Controllers\FeedbackAppRedirectController::class)->name('feedback.app');
Route::livewire('feedback/rating', \App\Livewire\Feedback\Rating::class)->name('feedback.rating');
Route::livewire('feedback/suggestion', \App\Livewire\Feedback\Suggestion::class)->name('feedback.suggestion');
Route::livewire('feedback/digital', \App\Livewire\Feedback\DigitalPlatforms::class)->name('feedback.digital');
// رضاك عن الخدمة — عشر نجوم بلا هوية (قبل المسار العام {messageType} الذي يطابق أي اسم)
Route::livewire('feedback/satisfaction', \App\Livewire\Feedback\Satisfaction::class)->name('feedback.satisfaction');
// المستندات المطلوبة — صفحة قراءة (المعاملات من «المستندات المطلوبة للمعاملات» في إدارة النظام)
Route::livewire('feedback/documents', \App\Livewire\Feedback\Documents::class)->name('feedback.documents');
// الرسائل النصية (شكر موظف · …) — فورم واحد، والنوع مقيَّد بأنواع FeedbackMessage::TYPES
Route::livewire('feedback/{messageType}', \App\Livewire\Feedback\Message::class)
    ->whereIn('messageType', \App\Models\FeedbackMessage::types())
    ->name('feedback.message');

// البحث الميداني — فورم عام برابطٍ سرّي بلا حسابات (FieldVisitLink)، يُملأ من الموبايل في المقر
Route::livewire('field-visit/{token}', \App\Livewire\FieldVisit\Form::class)
    ->where('token', '[A-Za-z0-9]{'.\App\Support\FieldVisitLink::TOKEN_LENGTH.'}')
    ->name('field-visit.form');

// احتياجات المقرات — استبيانٌ ثانٍ برابطه السرّي (OfficeNeedsLink)، على نمط البحث الميداني
Route::livewire('office-needs/{token}', \App\Livewire\OfficeNeeds\Form::class)
    ->where('token', '[A-Za-z0-9]{'.\App\Support\OfficeNeedsLink::TOKEN_LENGTH.'}')
    ->name('office-needs.form');

// الاستبيانات المبنية — الرابط العام برمز الاستبيان (Survey::token)، بلا حسابات
Route::livewire('s/{token}', \App\Livewire\Surveys\Fill::class)
    ->where('token', '[A-Za-z0-9]{'.\App\Models\Survey::TOKEN_LENGTH.'}')
    ->name('surveys.public');

// بوابة المقرات — لينكٌ واحد بكارتَي الاستبيانين (OfficesPortalLink)، وكل كارت يتبع لينك استبيانه
Route::livewire('offices-portal/{token}', \App\Livewire\OfficesPortal\Landing::class)
    ->where('token', '[A-Za-z0-9]{'.\App\Support\OfficesPortalLink::TOKEN_LENGTH.'}')
    ->name('offices-portal');

Route::middleware(['auth', 'verified'])->group(function () {
    //Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::livewire('dashboard', \App\Livewire\Dashboard::class)->name('dashboard');

    // حساب بلا أي فرع متاح (دورٌ بلا صلاحيات) — بدل لفّ /dashboard إلى نفسه
    Route::get('no-access', \App\Http\Controllers\NoAccessController::class)->name('no-access');

    // Governorates — access controlled per-permission inside component mount()
    Route::livewire('governorates', \App\Livewire\Governorates\Index::class)->name('governorates.index');
    Route::livewire('governorates/create', \App\Livewire\Governorates\Create::class)->name('governorates.create');
    Route::livewire('governorates/{governorate}/edit', \App\Livewire\Governorates\Create::class)->name('governorates.edit');

    // المطالبات على مستوى المحافظة — متاح لكل المستخدمين حالياً (مفلتر بمحافظات اليوزر داخل المكوّن)
    Route::livewire('claims', \App\Livewire\Claims\Index::class)->name('claims.index');

    // Offices — access controlled per-permission inside component mount()
    Route::livewire('offices', \App\Livewire\Offices\Index::class)->name('offices.index');
    Route::livewire('offices/trash', \App\Livewire\Offices\Trash::class)->middleware('role:super-admin')->name('offices.trash');
    Route::livewire('offices/create', \App\Livewire\Offices\Create::class)->name('offices.create');
    Route::livewire('offices/{office}', \App\Livewire\Offices\Show::class)->withTrashed()->name('offices.show');
    Route::livewire('offices/{office}/edit', \App\Livewire\Offices\Create::class)->name('offices.edit');
    Route::livewire('offices/{office}/statistics', \App\Livewire\Offices\Statistics::class)->name('offices.statistics');

    // تقريرا الزيارة (المفتش · المستشار) — صلاحيتان مستقلتان عن offices.* تُفحصان داخل mount()
    Route::livewire('visit-reports/{type}', \App\Livewire\Offices\VisitReportsIndex::class)
        ->whereIn('type', ['inspector', 'counselor'])->name('offices.visit-reports');
    Route::livewire('offices/{office}/visit-reports/{type}', \App\Livewire\Offices\VisitReport::class)
        ->whereIn('type', ['inspector', 'counselor'])->name('offices.visit-report');

    // البحث الميداني — ما وصل من الرابط العام · الحارس في mount() والكنترولر (offices.field-visits.view)
    Route::livewire('field-visits', \App\Livewire\Offices\FieldVisits::class)->name('offices.field-visits');
    Route::get('field-visits/pdf', \App\Http\Controllers\FieldVisitsPdfController::class)->name('offices.field-visits.pdf');
    Route::livewire('field-visits/{fieldVisit}', \App\Livewire\Offices\FieldVisitShow::class)
        ->whereNumber('fieldVisit')->name('offices.field-visits.show');

    // احتياجات المقرات — ما وصل من رابطها العام · الحارس في mount() والكنترولر (offices.needs.view)
    Route::livewire('office-needs', \App\Livewire\Offices\OfficeNeeds::class)->name('offices.needs');
    Route::get('office-needs-pdf', \App\Http\Controllers\OfficeNeedsPdfController::class)->name('offices.needs.pdf');

    // Vehicles — access controlled per-permission inside component mount()
    Route::livewire('vehicles', \App\Livewire\Vehicles\Index::class)->name('vehicles.index');
    Route::livewire('vehicles/create', \App\Livewire\Vehicles\Create::class)->name('vehicles.create');
    Route::livewire('vehicles/{vehicle}', \App\Livewire\Vehicles\Show::class)->name('vehicles.show');
    Route::livewire('vehicles/{vehicle}/edit', \App\Livewire\Vehicles\Create::class)->name('vehicles.edit');

    // Meetings — فرع الاجتماعات
    Route::livewire('meetings', \App\Livewire\Meetings\Index::class)
        ->middleware('permission:meetings.index')
        ->name('meetings.index');
    Route::get('meetings/print', \App\Http\Controllers\MeetingsDayPrintController::class)
        ->middleware('permission:meetings.index')
        ->name('meetings.print');
    Route::livewire('meetings/create', \App\Livewire\Meetings\Create::class)
        ->middleware('permission:meetings.create')
        ->name('meetings.create');
    Route::livewire('meetings/{meeting}/edit', \App\Livewire\Meetings\Create::class)
        ->middleware('permission:meetings.edit')
        ->name('meetings.edit');

    // Warehouses — فرع المخازن
    Route::livewire('warehouses/dashboard', \App\Livewire\Warehouses\Dashboard::class)
        ->middleware('permission:warehouses.index')
        ->name('warehouses.dashboard');

    Route::livewire('warehouses/opening-balances', \App\Livewire\Warehouses\OpeningBalances::class)
        ->middleware('permission:warehouses.opening')
        ->name('warehouses.opening-balances');

    // شاشتا الرصيد ومحوراهما: صفٌّ لكل صنف · وصفٌّ لكل (مخزن × صنف)
    Route::livewire('warehouses/item-balances', \App\Livewire\Warehouses\ItemBalances::class)
        ->middleware('permission:warehouses.index')
        ->name('warehouses.item-balances');

    Route::livewire('warehouses/stock', \App\Livewire\Warehouses\Stock::class)
        ->middleware('permission:warehouses.index')
        ->name('warehouses.stock');

    Route::livewire('warehouses/incoming', \App\Livewire\Warehouses\Incoming\Index::class)
        ->middleware('permission:warehouses.index')
        ->name('warehouses.incoming.index');

    Route::livewire('warehouses/incoming/create', \App\Livewire\Warehouses\Incoming\Create::class)
        ->middleware('permission:warehouses.incoming')
        ->name('warehouses.incoming.create');

    Route::livewire('warehouses/transfers', \App\Livewire\Warehouses\Transfers\Index::class)
        ->middleware('permission:warehouses.index')
        ->name('warehouses.transfers.index');

    Route::livewire('warehouses/transfers/create', \App\Livewire\Warehouses\Transfers\Create::class)
        ->middleware('permission:warehouses.transfer')
        ->name('warehouses.transfers.create');

    // الصرف إلى المقار — النوع الخامس من الحركة، وبه ينقص مخزن المحافظة
    Route::livewire('warehouses/issues', \App\Livewire\Warehouses\Issues\Index::class)
        ->middleware('permission:warehouses.index')
        ->name('warehouses.issues.index');

    Route::livewire('warehouses/issues/create', \App\Livewire\Warehouses\Issues\Create::class)
        ->middleware('permission:warehouses.issue')
        ->name('warehouses.issues.create');

    Route::livewire('warehouses/movements', \App\Livewire\Warehouses\Movements::class)
        ->middleware('permission:warehouses.index')
        ->name('warehouses.movements');

    // صفحة الصنف — «أين هذا الصنف؟»: رصيده في كل المخازن وسجل حركاته.
    // ⚠️ اسمها `warehouses.items.show` لا `items.show`: النمط `items.*` يضع
    //    الشاشة في فرع «إدارة النظام»، وهي شاشة قراءة تشغيلية مدخلها الأرصدة.
    // ⚠️ ومصفاة الصلاحية خشنة هنا، والحارس الفعلي في mount() — الشاشة تُفتح
    //    بأيٍّ من الصلاحيتين لأن لها مدخلين في فرعين.
    Route::livewire('warehouses/items/{item}', \App\Livewire\Warehouses\Items\Show::class)
        ->middleware('role_or_permission:super-admin|warehouses.index|warehouses.settings')
        ->name('warehouses.items.show');

    // بيان بأرصدة القسم — شاشة معاينة وكنترولر طباعة، وفلتراهما في الرابط
    Route::livewire('warehouses/statement', \App\Livewire\Warehouses\Statement::class)
        ->middleware('permission:warehouses.export')
        ->name('warehouses.statement');

    Route::get('warehouses/statement/pdf', \App\Http\Controllers\WarehouseCategoryStatementPdfController::class)
        ->middleware('permission:warehouses.export')
        ->name('warehouses.statement.pdf');

    // دليل الهاتف للمقرات — صلاحية offices.phone-directory (تُفحص داخل mount)
    Route::livewire('offices-phone-directory', \App\Livewire\Reports\PhoneDirectory::class)->name('offices.phone-directory');

    Route::livewire('reports/office-pdf', \App\Livewire\Reports\OfficePdf::class)->name('reports.office-pdf');
    Route::livewire('reports/multi-office', \App\Livewire\Reports\MultiOffice::class)->name('reports.multi-office');
    Route::get('reports/multi-office/pdf', \App\Http\Controllers\OfficesReportPdfController::class)->name('reports.multi-office.pdf');
    Route::get('reports/multi-office/custom-pdf', \App\Http\Controllers\MultiOfficeCustomPdfController::class)->name('reports.multi-office.custom-pdf');
    Route::livewire('reports/offices-by-type', \App\Livewire\Reports\OfficesByType::class)->name('reports.offices-by-type');
    Route::get('reports/offices-by-type/pdf', \App\Http\Controllers\OfficesByTypePdfController::class)->name('reports.offices-by-type.pdf');
    Route::livewire('reports/devices', \App\Livewire\Reports\DeviceCount::class)->name('reports.device-count');
    Route::get('reports/devices/pdf', \App\Http\Controllers\DeviceCountPdfController::class)->name('reports.device-count.pdf');
    Route::livewire('reports/stats-comparison', \App\Livewire\Reports\StatsComparison::class)->name('reports.stats-comparison');
    Route::livewire('reports/multi-vehicle', \App\Livewire\Reports\MultiVehicle::class)->name('reports.multi-vehicle');
    Route::get('reports/multi-vehicle/custom-pdf', \App\Http\Controllers\MultiVehicleCustomPdfController::class)->name('reports.multi-vehicle.custom-pdf');
    Route::livewire('reports/vehicle-devices', \App\Livewire\Reports\VehicleDeviceCount::class)->name('reports.vehicle-device-count');
    Route::get('reports/vehicle-devices/pdf', \App\Http\Controllers\VehicleDeviceCountPdfController::class)->name('reports.vehicle-device-count.pdf');
    Route::livewire('reports/vehicle-status', \App\Livewire\Reports\VehicleStatus::class)->name('reports.vehicle-status');
    Route::get('reports/vehicle-status/pdf', \App\Http\Controllers\VehicleStatusPdfController::class)->name('reports.vehicle-status.pdf');
    Route::livewire('reports/vehicle-friday', \App\Livewire\Reports\VehicleFridayWork::class)->name('reports.vehicle-friday');
    Route::get('reports/vehicle-friday/pdf', \App\Http\Controllers\VehicleFridayWorkPdfController::class)->name('reports.vehicle-friday.pdf');
    Route::livewire('reports/vehicle-statistics', \App\Livewire\Reports\VehicleStatistics::class)->name('reports.vehicle-statistics');
    Route::get('reports/vehicle-statistics/pdf', \App\Http\Controllers\VehicleStatisticsPdfController::class)->name('reports.vehicle-statistics.pdf');
    Route::livewire('reports/vehicle-statistics-breakdown', \App\Livewire\Reports\VehicleStatisticsBreakdown::class)->name('reports.vehicle-statistics-breakdown');
    Route::get('reports/vehicle-statistics-breakdown/pdf', \App\Http\Controllers\VehicleStatisticsBreakdownPdfController::class)->name('reports.vehicle-statistics-breakdown.pdf');
    Route::livewire('reports/vehicle-coverage', \App\Livewire\Reports\VehicleCoverage::class)->name('reports.vehicle-coverage');
    Route::get('reports/vehicle-coverage/pdf', \App\Http\Controllers\VehicleCoveragePdfController::class)->name('reports.vehicle-coverage.pdf');
    Route::livewire('reports/vehicle-licenses', \App\Livewire\Reports\VehicleLicenses::class)->name('reports.vehicle-licenses');
    Route::get('reports/vehicle-licenses/pdf', \App\Http\Controllers\VehicleLicensesPdfController::class)->name('reports.vehicle-licenses.pdf');
    Route::livewire('reports/claims-statement', \App\Livewire\Reports\ClaimsStatement::class)->name('reports.claims-statement');
    Route::get('reports/claims-statement/pdf', \App\Http\Controllers\ClaimsStatementPdfController::class)->name('reports.claims-statement.pdf');
    Route::livewire('reports/claims-summary', \App\Livewire\Reports\ClaimsSummary::class)->name('reports.claims-summary');
    Route::get('reports/claims-summary/pdf', \App\Http\Controllers\ClaimsSummaryPdfController::class)->name('reports.claims-summary.pdf');
    Route::get('offices/{office}/pdf', [\App\Http\Controllers\OfficePdfController::class, '__invoke'])->name('offices.pdf');

    // لوحة تحكم النظام — متاحة لمن يدخل فرع إدارة النظام (super-admin أو offices.settings)
    Route::livewire('system-dashboard', \App\Livewire\SystemDashboard::class)
        ->middleware('role_or_permission:super-admin|offices.settings|warehouses.settings')
        ->name('system-dashboard');

    // نتائج بوابة رأي المواطن — فرع مستقل. الدخول بـfeedback.view،
    // والمستخدم غير السوبر أدمن يرى **بيانات محافظاته وحدها** (FeedbackScope).
    // ⚠️ التصدير وطباعة الـPDF بـfeedback.export والحذف بـfeedback.delete —
    //    محروسة داخل الإجراء نفسه لأنها تصل في طلب مستقل عن فتح الشاشة.
    // ⚠️ الـmiddleware مصفاة خشنة (مَن يدخل الفرع أصلاً)، والحارس الفعلي في mount()
    //    لكل شاشة — لأن «المحاولات المرفوضة» تُفتح بـfeedback.rejected وحدها.
    Route::middleware('role_or_permission:super-admin|feedback.view|feedback.rejected|feedback.opinions')
        ->prefix('feedback-results')
        ->name('feedback-results.')
        ->group(function () {
            Route::livewire('/', \App\Livewire\FeedbackResults\Dashboard::class)->name('dashboard');
            Route::livewire('ratings', \App\Livewire\FeedbackResults\Ratings::class)->name('ratings');
            Route::livewire('suggestions', \App\Livewire\FeedbackResults\Suggestions::class)->name('suggestions');
            Route::livewire('opinions', \App\Livewire\FeedbackResults\Opinions::class)->name('opinions');
            // تقرير «الإجراء المتخذ» — الحارس في mount() كشاشة «آراء المواطنين» نفسها
            Route::livewire('opinions/actions', \App\Livewire\FeedbackResults\OpinionActionsReport::class)->name('opinions.actions');
            Route::livewire('digital', \App\Livewire\FeedbackResults\DigitalRatings::class)->name('digital');
            Route::livewire('digital/summary', \App\Livewire\FeedbackResults\DigitalSummary::class)->name('digital-summary');
            // مدى رضا المواطن — بـfeedback.view ونطاق المحافظات (الكارت صار بمحافظة ومقر، 2026-12-09)؛ الحارس في mount()
            Route::livewire('satisfaction', \App\Livewire\FeedbackResults\SatisfactionSummary::class)->name('satisfaction');
            Route::livewire('messages/{messageType}', \App\Livewire\FeedbackResults\Messages::class)
                ->whereIn('messageType', \App\Models\FeedbackMessage::types())
                ->name('messages');
            Route::livewire('rejected', \App\Livewire\FeedbackResults\RejectedAttempts::class)->name('rejected');

            // تقارير PDF — الفلاتر تصل في الـ query string نفسه الذي على الشاشة
            // (لا session)، فرابط التقرير قابل للمشاركة والحفظ.
            Route::get('pdf', \App\Http\Controllers\FeedbackDashboardPdfController::class)->name('dashboard.pdf');
            Route::get('ratings/pdf', \App\Http\Controllers\FeedbackRatingsPdfController::class)->name('ratings.pdf');
            Route::get('suggestions/pdf', \App\Http\Controllers\FeedbackSuggestionsPdfController::class)->name('suggestions.pdf');
            Route::get('opinions/pdf', \App\Http\Controllers\FeedbackOpinionsPdfController::class)->name('opinions.pdf');
            Route::get('opinions/actions/pdf', \App\Http\Controllers\FeedbackOpinionActionsPdfController::class)->name('opinions.actions.pdf');
            Route::get('satisfaction/pdf', \App\Http\Controllers\FeedbackSatisfactionPdfController::class)->name('satisfaction.pdf');
            Route::get('digital/summary/pdf', \App\Http\Controllers\FeedbackDigitalSummaryPdfController::class)->name('digital-summary.pdf');
            Route::get('messages/{messageType}/pdf', \App\Http\Controllers\FeedbackMessagesPdfController::class)
                ->whereIn('messageType', \App\Models\FeedbackMessage::types())
                ->name('messages.pdf');
        });

    // المستخدمون والأدوار — super-admin فقط حالياً (users.manage مؤجّلة)
    Route::middleware('role:super-admin')->group(function () {
        Route::livewire('users', \App\Livewire\Users\Index::class)->name('users.index');
        Route::livewire('users/create', \App\Livewire\Users\Create::class)->name('users.create');
        Route::livewire('users/{user}/edit', \App\Livewire\Users\Edit::class)->name('users.edit');

        Route::livewire('roles', \App\Livewire\Roles\Index::class)->name('roles.index');
        Route::livewire('roles/create', \App\Livewire\Roles\Create::class)->name('roles.create');
        Route::livewire('roles/{role}/edit', \App\Livewire\Roles\Edit::class)->name('roles.edit');
    });

    // إعدادات المخازن (المخازن + الأصناف + الأنواع + الوحدات) — فرع النظام، صلاحية warehouses.settings
    Route::middleware('permission:warehouses.settings')->group(function () {
        Route::livewire('warehouse-manage/create', \App\Livewire\Warehouses\Manage\Create::class)->name('warehouse-manage.create');
        Route::livewire('warehouse-manage/{warehouse}/edit', \App\Livewire\Warehouses\Manage\Create::class)->name('warehouse-manage.edit');

        Route::livewire('items', \App\Livewire\Warehouses\Items\Index::class)->name('items.index');
        Route::livewire('items/create', \App\Livewire\Warehouses\Items\Create::class)->name('items.create');
        Route::livewire('items/{item}/edit', \App\Livewire\Warehouses\Items\Create::class)->name('items.edit');

        Route::livewire('item-categories', \App\Livewire\Warehouses\Categories\Index::class)->name('item-categories.index');
        Route::livewire('item-categories/create', \App\Livewire\Warehouses\Categories\Create::class)->name('item-categories.create');
        Route::livewire('item-categories/{itemCategory}/edit', \App\Livewire\Warehouses\Categories\Create::class)->name('item-categories.edit');

        Route::livewire('warehouse-types', \App\Livewire\Warehouses\Types\Index::class)->name('warehouse-types.index');
        Route::livewire('warehouse-types/create', \App\Livewire\Warehouses\Types\Create::class)->name('warehouse-types.create');
        Route::livewire('warehouse-types/{warehouseType}/edit', \App\Livewire\Warehouses\Types\Create::class)->name('warehouse-types.edit');

        Route::livewire('item-units', \App\Livewire\Warehouses\Units\Index::class)->name('item-units.index');
        Route::livewire('item-units/create', \App\Livewire\Warehouses\Units\Create::class)->name('item-units.create');
        Route::livewire('item-units/{itemUnit}/edit', \App\Livewire\Warehouses\Units\Create::class)->name('item-units.edit');
    });

    // قائمة المخازن وبروفايلها: مدخلان لكلٍّ منهما — مدير الإعدادات يدير، وصاحب
    // المخزن يطالع قائمة مخازنه ليبلغ بروفايل أحدها. والنطاق يُفحص في المكوّن لا هنا.
    // ⚠️ وموضعه **بعد** مجموعة الإعدادات مقصود: مسارُه حرفٌ بدل، ولو سبق
    //    `warehouse-manage/create` لالتقطه فصار إنشاء المخزن بحثاً عن مخزنٍ اسمه create.
    Route::middleware('permission:warehouses.index|warehouses.settings')->group(function () {
        Route::livewire('warehouse-manage', \App\Livewire\Warehouses\Manage\Index::class)->name('warehouse-manage.index');
        Route::livewire('warehouse-manage/{warehouse}', \App\Livewire\Warehouses\Manage\Show::class)->name('warehouse-manage.show');
    });

    // فرع المراسلات — الشاشات سقالة حتى تُنشأ جداول المكاتبات (س٦).
    // الحراسة حقيقية من الآن: كل شاشة بصلاحيتها، والفرع له default_route قائم.
    Route::livewire('correspondence/inbox', \App\Livewire\Correspondence\Inbox::class)->name('correspondence.inbox');
    Route::livewire('correspondence/outbox', \App\Livewire\Correspondence\Outbox::class)->name('correspondence.outbox');
    Route::livewire('correspondence/drafts', \App\Livewire\Correspondence\Drafts::class)->name('correspondence.drafts');
    Route::livewire('correspondence/assignments', \App\Livewire\Correspondence\Assignments::class)->name('correspondence.assignments');
    Route::livewire('correspondence/delegations', \App\Livewire\Correspondence\Delegations::class)->name('correspondence.delegations');

    // فرع العاملين بالتعاقد — الشاشات سقالة حتى يُنشأ جدولا العاملين والحضور.
    // الحراسة حقيقية من الآن: كل شاشة بصلاحيتها لا بصلاحية الفرع كله — التسجيل
    // اليومي (`attendance`) قد يُسنَد لمن لا يملك تعديل بيانات العاملين.
    // ⚠️ والنطاق (محافظات المفتش) يُفحص في المكوّن لا هنا، كنمط المخازن.
    // ⚠️ الروابط المحفوظة عند المستخدمين من قبل إعادة التسمية (2026-09-06):
    //    /data-entry كان مدخل الفرع، وبلا هذه التحويلات يجد صاحبه ٤٠٤ بلا تفسير.
    Route::permanentRedirect('data-entry', 'contractors');
    Route::permanentRedirect('data-entry/operators/create', 'contractors/create');
    Route::permanentRedirect('data-entry/operators/import', 'contractors/import');
    Route::permanentRedirect('data-entry/attendance', 'contractors/attendance');
    Route::permanentRedirect('data-entry/reports', 'contractors/reports');

    Route::livewire('contractors', \App\Livewire\Contractors\Index::class)->name('contractors.index');
    // ⚠️ الإضافة والتعديل بصلاحيتيهما في المكوّن لا في الراوت — الأولى create والثانية edit،
    //    ولا تفتحان الفرع وحدهما فيبقى دخوله من contractors.index.
    Route::livewire('contractors/create', \App\Livewire\Contractors\Create::class)->name('contractors.create');
    Route::livewire('contractors/import', \App\Livewire\Contractors\Import::class)->name('contractors.import');
    // تحديث بيانات العاملين — ملف المحافظة يحلّ محلّ عامليها (create + delete في المكوّن)
    Route::livewire('contractors/roster', \App\Livewire\Contractors\Roster::class)->name('contractors.roster');
    // بيان العاملين المطبوع بفلاتر الشاشة — الحارس (`contractors.export`) داخل الكنترولر
    Route::get('contractors/list/pdf', \App\Http\Controllers\Contractors\ContractorsListPdfController::class)->name('contractors.list.pdf');
    Route::livewire('contractors/{contractor}/edit', \App\Livewire\Contractors\Create::class)->name('contractors.edit');
    Route::livewire('contractors/attendance', \App\Livewire\Contractors\Attendance::class)->name('contractors.attendance');
    // كشف الشهر بالإكسيل — صفحةٌ مستقلة عن الشبكة (طلب العميلة 2026-09-17)، بصلاحية التسجيل نفسها في المكوّن
    Route::livewire('contractors/attendance/file', \App\Livewire\Contractors\AttendanceFile::class)->name('contractors.attendance-file');
    // لوحة الفرع — صفحة دخوله (قرار العميل)، بصلاحية `contractors.index` في المكوّن.
    Route::livewire('contractors/dashboard', \App\Livewire\Contractors\Reports\BranchDashboard::class)->name('contractors.dashboard');

    // تقارير الحضور الثلاثة — ⚠️ الحراسة `contractors.index` في المكوّن، والتصدير
    //    وحده بـ`contractors.export` داخل إجراء التصدير (يصل في طلبٍ مستقلٍّ عن mount).
    Route::livewire('contractors/reports/governorates', \App\Livewire\Contractors\Reports\GovernorateReport::class)->name('contractors.reports.governorates');
    Route::livewire('contractors/reports/office', \App\Livewire\Contractors\Reports\OfficeReport::class)->name('contractors.reports.office');
    Route::livewire('contractors/reports/contractor', \App\Livewire\Contractors\Reports\ContractorReport::class)->name('contractors.reports.contractor');
    // التقرير المطبوع — كنترولر واحد للمستويات الثلاثة، والفلاتر في الـquery string
    // فالرابط قابل للمشاركة. الحارس (`contractors.export`) داخل الكنترولر: الرابط يُفتح منسوخاً.
    Route::get('contractors/reports/pdf', \App\Http\Controllers\Contractors\AttendanceReportPdfController::class)->name('contractors.reports.pdf');

    // الاسم القديم يبقى حيّاً: يقصده السايدبار القديم وتحويلة `data-entry/reports`.
    Route::permanentRedirect('contractors/reports', 'contractors/reports/governorates')->name('contractors.reports');

    // إعدادات المراسلات (أطراف المراسلات) — صلاحية correspondence.settings
    // تسكن فرع «إدارة النظام» كباقي القوائم المرجعية، لا فرعاً خاصاً — فرع المراسلات
    // يُنشأ مع شاشات الوارد والصادر لا قبلها.
    Route::middleware('permission:correspondence.settings')->group(function () {
        Route::livewire('correspondence-entities', \App\Livewire\Correspondence\Entities\Index::class)->name('correspondence-entities.index');
        Route::livewire('correspondence-entities/create', \App\Livewire\Correspondence\Entities\Create::class)->name('correspondence-entities.create');
        Route::livewire('correspondence-entities/{entity}/edit', \App\Livewire\Correspondence\Entities\Create::class)->name('correspondence-entities.edit');
    });

    // إعدادات العاملين بالتعاقد (حالات الحضور — قائمة مرجعية) — صلاحية contractors.settings
    // ⚠️ تسكن «إدارة النظام» لا فرع العاملين بالتعاقد: مدير القوائم المرجعية بلا نطاق محافظات.
    Route::middleware('permission:contractors.settings')->group(function () {
        Route::livewire('attendance-statuses', \App\Livewire\Contractors\Statuses\Index::class)->name('attendance-statuses.index');
        Route::livewire('attendance-statuses/create', \App\Livewire\Contractors\Statuses\Create::class)->name('attendance-statuses.create');
        Route::livewire('attendance-statuses/{attendanceStatus}/edit', \App\Livewire\Contractors\Statuses\Create::class)->name('attendance-statuses.edit');

        // صفات العاملين (مدخل بيانات · مترجم · عامل · سائق · مساحي) — قائمة مرجعية كحالات الحضور
        Route::livewire('professions', \App\Livewire\Contractors\Professions\Index::class)->name('professions.index');
        Route::livewire('professions/create', \App\Livewire\Contractors\Professions\Create::class)->name('professions.create');
        Route::livewire('professions/{profession}/edit', \App\Livewire\Contractors\Professions\Create::class)->name('professions.edit');
    });

    // فرع الشئون المالية — صفحة لكل حساب. الحراسة `FinanceAccess::canView` في المكوّن،
    // و`create`/`edit`/`delete` داخل إجراءاتها (المرحلة ب فما بعد).
    // ⚠️ بلا نطاق محافظات: الأرقام للجمهورية كلها.
    // «الإجمالي العام» — جداول الحسابات الأربعة في صفحة واحدة (المرحلة ٣)
    Route::livewire('finance/total', \App\Livewire\Finance\Total::class)->name('finance.total');
    // التقارير (المرحلة ٥) — الحارس `finance.reports` في المكوّن والكنترولر
    Route::livewire('finance/reports', \App\Livewire\Finance\Reports::class)->name('finance.reports');
    Route::get('finance/reports/pdf', \App\Http\Controllers\Finance\FinanceReportPdfController::class)->name('finance.reports.pdf');
    // صفحات الإجمالي الأربع القديمة ← الإجمالي العام على جدول حسابها (الروابط المحفوظة لا تنكسر)
    foreach (['court-buildings', 'mechanization', 'telecom', 'ministry-of-finance'] as $finSlug) {
        Route::get('finance/'.$finSlug, fn () => redirect(route('finance.total', request()->query()).'#fin-'.$finSlug))
            ->name('finance.'.$finSlug);
    }
    // إدخال الشهر التالي — `FinanceAccess::canEnter` في المكوّن، والحساب بقائمةٍ بيضاء من الرابط
    Route::livewire('finance/{account}/entry', \App\Livewire\Finance\MonthEntry::class)
        ->whereIn('account', ['court-buildings', 'mechanization', 'telecom', 'ministry-of-finance'])
        ->name('finance.entry');
    // تصحيح شهرٍ محفوظ — المكوّن نفسه، و`finance.edit` فيه
    Route::livewire('finance/{account}/{period}/correct', \App\Livewire\Finance\MonthEntry::class)
        ->whereIn('account', ['court-buildings', 'mechanization', 'telecom', 'ministry-of-finance'])
        ->where('period', '\d{4}-\d{2}')
        ->name('finance.correct');
    // الوحدات الحسابية — صفحة الوحدة تبويبٌ لكل حساب، وصفحة الحساب إجماليها. الصفحة والإدخال
    // والتصحيح بحارس الصلاحية **والربط** (`FinanceAccess::canViewUnit`/`canEnterUnit`) في المكوّنين.
    $unitAccounts = \App\Models\FinanceAccount::unitSlugs();
    Route::livewire('finance/units/{financeUnit}/{account?}', \App\Livewire\Finance\Unit::class)
        ->whereIn('account', $unitAccounts)
        ->name('finance.unit');
    Route::livewire('finance/units/{financeUnit}/{account}/entry', \App\Livewire\Finance\MonthEntry::class)
        ->whereIn('account', $unitAccounts)
        ->name('finance.unit-entry');
    Route::livewire('finance/units/{financeUnit}/{account}/{period}/correct', \App\Livewire\Finance\MonthEntry::class)
        ->whereIn('account', $unitAccounts)
        ->where('period', '\d{4}-\d{2}')
        ->name('finance.unit-correct');
    // هبوط صاحب الوحدات وحدها على أول وحدةٍ يفتحها (الفرع يهبط براوتٍ بلا معاملات)
    Route::get('finance/my-unit', function () {
        $unit = \App\Support\Finance\FinanceAccess::viewableUnits(auth()->user())->first();
        abort_if($unit === null, 403);

        return redirect()->route('finance.unit', $unit);
    })->name('finance.my-unit');

    // صورة أمر الدفع — على القرص الخاص، بحارس عرض حسابها في الكنترولر
    Route::get('finance/attachments/{attachment}', \App\Http\Controllers\Finance\FinanceAttachmentController::class)
        ->name('finance.attachments.show');

    // عناصر أبنية المحاكم — قائمة مرجعية تحت «إدارة النظام»، **سوبر أدمن وحده**:
    // العنصر يدخل في مجموع حسابٍ يصدر به أمر دفع (نمط العطلات الرسمية).
    Route::middleware('role:super-admin')->group(function () {
        Route::livewire('court-building-items', \App\Livewire\Finance\CourtBuildingItems\Index::class)->name('court-building-items.index');
        Route::livewire('court-building-items/create', \App\Livewire\Finance\CourtBuildingItems\Create::class)->name('court-building-items.create');
        Route::livewire('court-building-items/{courtBuildingItem}/edit', \App\Livewire\Finance\CourtBuildingItems\Create::class)->name('court-building-items.edit');

        // الوحدات الحسابية — أبنية المحاكم مجموع ما تُدخله (بالنمط والحارس نفسيهما)
        Route::livewire('finance-units', \App\Livewire\Finance\Units\Index::class)->name('finance-units.index');
        Route::livewire('finance-units/create', \App\Livewire\Finance\Units\Create::class)->name('finance-units.create');
        Route::livewire('finance-units/{financeUnit}/edit', \App\Livewire\Finance\Units\Create::class)->name('finance-units.edit');
    });

    // تجميد النظام — سوبر أدمن وحده (App\Support\SystemFreeze؛ شكٌّ في سرقة حسابات 2026-11-24)
    Route::livewire('system-freeze', \App\Livewire\System\Freeze::class)
        ->middleware('role:super-admin')
        ->name('system-freeze');

    // دليل التصميم الموحّد — سوبر أدمن وحده. الصفحة إطار، والملف يُخدم كما هو (بلا بيانات من الجداول)
    Route::middleware('role:super-admin')->group(function () {
        Route::livewire('design-guide', \App\Livewire\System\DesignGuide::class)->name('design-guide');
        Route::get('design-guide/file', fn () => response()->file(
            base_path('documentation/design-guide.html'),
            ['Content-Type' => 'text/html; charset=UTF-8'],
        ))->name('design-guide.file');
    });

    // منشئ الاستبيانات — الحارس في mount() وكل إجراء (Survey::canManage). التعبئة الداخلية لكل داخلٍ
    // على المنشور الداخلي، ومعاينةٌ للمدير (الحارس في Fill::mount)
    Route::livewire('surveys', \App\Livewire\Surveys\Index::class)->name('surveys.index');
    Route::livewire('surveys/create', \App\Livewire\Surveys\Builder::class)->name('surveys.create');
    Route::livewire('surveys/{survey}/edit', \App\Livewire\Surveys\Builder::class)->whereNumber('survey')->name('surveys.edit');
    Route::livewire('surveys/{survey}/fill', \App\Livewire\Surveys\Fill::class)->whereNumber('survey')->name('surveys.fill');
    // «استبيانات مطلوبة منك» لكل داخل — ⚠️ الاسم خارج نمط 'surveys.*' (فرع إدارة النظام) فيبقى المستخدم في فرعه
    Route::livewire('my-surveys', \App\Livewire\Surveys\Mine::class)->name('my-surveys');
    // «كل التنبيهات» (الجرس) — الحارس FeedbackAccess::canReceiveNotifications في mount. الاسم في أنماط فرع رأي المواطن
    Route::livewire('notifications', \App\Livewire\Notifications\Index::class)->name('notifications.index');
    // إشعارات الموبايل: تسجيل الجهاز وإلغاؤه (JSON من المتصفح) — الحراس في الكنترولر
    Route::post('push-subscriptions', [\App\Http\Controllers\PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('push-subscriptions', [\App\Http\Controllers\PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
    // الضغط على إشعار الموبايل: يعلّمه مقروءاً ثم يفتح رابطه (تنبيه غيره ← «كل التنبيهات»)
    Route::get('notifications/{notification}/open', \App\Http\Controllers\OpenNotificationController::class)->whereNumber('notification')->name('notifications.open');
    // الردود — الحارس Survey::canViewResponses في mount والتصدير والكنترولر
    Route::livewire('surveys/{survey}/responses', \App\Livewire\Surveys\Responses::class)->whereNumber('survey')->name('surveys.responses');
    Route::get('surveys/{survey}/responses/pdf', \App\Http\Controllers\SurveyResponsesPdfController::class)->whereNumber('survey')->name('surveys.responses.pdf');

    // معاملات البوابة («المستندات المطلوبة» للمواطن) — سوبر أدمن وحده: ما يُكتب يقرؤه المواطنون في الجمهورية كلها
    Route::middleware('role:super-admin')->group(function () {
        Route::livewire('portal-transactions', \App\Livewire\PortalTransactions\Index::class)->name('portal-transactions.index');
        Route::livewire('portal-transactions/create', \App\Livewire\PortalTransactions\Create::class)->name('portal-transactions.create');
        Route::livewire('portal-transactions/{portalTransaction}/edit', \App\Livewire\PortalTransactions\Create::class)->name('portal-transactions.edit');
    });

    // العطلات الرسمية — **سوبر أدمن وحده** (قرار العميل)، أضيق من contractors.settings:
    // ⚠️ القائمة قومية لا محلية، وعطلةٌ بتاريخ خاطئ تغيّر أيام العمل في تقارير المحافظات جميعاً.
    Route::middleware('role:super-admin')->group(function () {
        Route::livewire('official-holidays', \App\Livewire\OfficialHolidays\Index::class)->name('official-holidays.index');
        Route::livewire('official-holidays/create', \App\Livewire\OfficialHolidays\Create::class)->name('official-holidays.create');
        Route::livewire('official-holidays/{officialHoliday}/edit', \App\Livewire\OfficialHolidays\Create::class)->name('official-holidays.edit');
    });

    // إعدادات المقرات (القوائم المرجعية للمقرات والسيارات) — صلاحية offices.settings
    Route::middleware('permission:offices.settings')->group(function () {
        Route::livewire('office-types', \App\Livewire\OfficeTypes\Index::class)->name('office-types.index');
        Route::livewire('office-types/create', \App\Livewire\OfficeTypes\Create::class)->name('office-types.create');
        Route::livewire('office-types/{officeType}/edit', \App\Livewire\OfficeTypes\Create::class)->name('office-types.edit');

        Route::livewire('location-descriptions', \App\Livewire\LocationDescriptions\Index::class)->name('location-descriptions.index');
        Route::livewire('location-descriptions/create', \App\Livewire\LocationDescriptions\Create::class)->name('location-descriptions.create');
        Route::livewire('location-descriptions/{locationDescription}/edit', \App\Livewire\LocationDescriptions\Create::class)->name('location-descriptions.edit');

        Route::livewire('work-systems', \App\Livewire\WorkSystems\Index::class)->name('work-systems.index');
        Route::livewire('work-systems/create', \App\Livewire\WorkSystems\Create::class)->name('work-systems.create');
        Route::livewire('work-systems/{workSystem}/edit', \App\Livewire\WorkSystems\Create::class)->name('work-systems.edit');

        Route::livewire('working-hours', \App\Livewire\WorkingHours\Index::class)->name('working-hours.index');
        Route::livewire('working-hours/create', \App\Livewire\WorkingHours\Create::class)->name('working-hours.create');
        Route::livewire('working-hours/{workingHour}/edit', \App\Livewire\WorkingHours\Create::class)->name('working-hours.edit');

        Route::livewire('connection-types', \App\Livewire\ConnectionTypes\Index::class)->name('connection-types.index');
        Route::livewire('connection-types/create', \App\Livewire\ConnectionTypes\Create::class)->name('connection-types.create');
        Route::livewire('connection-types/{connectionType}/edit', \App\Livewire\ConnectionTypes\Create::class)->name('connection-types.edit');

        Route::livewire('device-types', \App\Livewire\DeviceTypes\Index::class)->name('device-types.index');
        Route::livewire('device-types/create', \App\Livewire\DeviceTypes\Create::class)->name('device-types.create');
        Route::livewire('device-types/{deviceType}/edit', \App\Livewire\DeviceTypes\Create::class)->name('device-types.edit');

        Route::livewire('office-equipment-items', \App\Livewire\OfficeEquipmentItems\Index::class)->name('office-equipment-items.index');

        Route::livewire('contractual-statuses', \App\Livewire\ContractualStatuses\Index::class)->name('contractual-statuses.index');
        Route::livewire('contractual-statuses/create', \App\Livewire\ContractualStatuses\Create::class)->name('contractual-statuses.create');
        Route::livewire('contractual-statuses/{contractualStatus}/edit', \App\Livewire\ContractualStatuses\Create::class)->name('contractual-statuses.edit');

        Route::livewire('structural-conditions', \App\Livewire\StructuralConditions\Index::class)->name('structural-conditions.index');
        Route::livewire('structural-conditions/create', \App\Livewire\StructuralConditions\Create::class)->name('structural-conditions.create');
        Route::livewire('structural-conditions/{structuralCondition}/edit', \App\Livewire\StructuralConditions\Create::class)->name('structural-conditions.edit');

        Route::livewire('disabilities-access', \App\Livewire\DisabilitiesAccess\Index::class)->name('disabilities-access.index');
        Route::livewire('disabilities-access/create', \App\Livewire\DisabilitiesAccess\Create::class)->name('disabilities-access.create');
        Route::livewire('disabilities-access/{disabilitiesAccess}/edit', \App\Livewire\DisabilitiesAccess\Create::class)->name('disabilities-access.edit');

        Route::livewire('fire-safety', \App\Livewire\FireSafety\Index::class)->name('fire-safety.index');
        Route::livewire('fire-safety/create', \App\Livewire\FireSafety\Create::class)->name('fire-safety.create');
        Route::livewire('fire-safety/{fireSafety}/edit', \App\Livewire\FireSafety\Create::class)->name('fire-safety.edit');

        Route::livewire('document-photocopying-services', \App\Livewire\DocumentPhotocopyingServices\Index::class)->name('document-photocopying-services.index');
        Route::livewire('document-photocopying-services/create', \App\Livewire\DocumentPhotocopyingServices\Create::class)->name('document-photocopying-services.create');
        Route::livewire('document-photocopying-services/{documentPhotocopyingService}/edit', \App\Livewire\DocumentPhotocopyingServices\Create::class)->name('document-photocopying-services.edit');

        Route::livewire('buffet-services', \App\Livewire\BuffetServices\Index::class)->name('buffet-services.index');
        Route::livewire('buffet-services/create', \App\Livewire\BuffetServices\Create::class)->name('buffet-services.create');
        Route::livewire('buffet-services/{buffetService}/edit', \App\Livewire\BuffetServices\Create::class)->name('buffet-services.edit');

        Route::livewire('cleanliness-contracts', \App\Livewire\CleanlinessContracts\Index::class)->name('cleanliness-contracts.index');
        Route::livewire('cleanliness-contracts/create', \App\Livewire\CleanlinessContracts\Create::class)->name('cleanliness-contracts.create');
        Route::livewire('cleanliness-contracts/{cleanlinessContract}/edit', \App\Livewire\CleanlinessContracts\Create::class)->name('cleanliness-contracts.edit');

        Route::livewire('microfilm-options', \App\Livewire\MicrofilmOptions\Index::class)->name('microfilm-options.index');
        Route::livewire('microfilm-options/create', \App\Livewire\MicrofilmOptions\Create::class)->name('microfilm-options.create');
        Route::livewire('microfilm-options/{microfilmOption}/edit', \App\Livewire\MicrofilmOptions\Create::class)->name('microfilm-options.edit');

        Route::livewire('vehicle-types', \App\Livewire\VehicleTypes\Index::class)->name('vehicle-types.index');
        Route::livewire('vehicle-types/create', \App\Livewire\VehicleTypes\Create::class)->name('vehicle-types.create');
        Route::livewire('vehicle-types/{vehicleType}/edit', \App\Livewire\VehicleTypes\Create::class)->name('vehicle-types.edit');

        Route::livewire('vehicle-brands', \App\Livewire\VehicleBrands\Index::class)->name('vehicle-brands.index');
        Route::livewire('vehicle-brands/create', \App\Livewire\VehicleBrands\Create::class)->name('vehicle-brands.create');
        Route::livewire('vehicle-brands/{vehicleBrand}/edit', \App\Livewire\VehicleBrands\Create::class)->name('vehicle-brands.edit');

        Route::livewire('vehicle-work-systems', \App\Livewire\VehicleWorkSystems\Index::class)->name('vehicle-work-systems.index');
        Route::livewire('vehicle-work-systems/create', \App\Livewire\VehicleWorkSystems\Create::class)->name('vehicle-work-systems.create');
        Route::livewire('vehicle-work-systems/{vehicleWorkSystem}/edit', \App\Livewire\VehicleWorkSystems\Create::class)->name('vehicle-work-systems.edit');

        Route::livewire('vehicle-working-hours', \App\Livewire\VehicleWorkingHours\Index::class)->name('vehicle-working-hours.index');
        Route::livewire('vehicle-working-hours/create', \App\Livewire\VehicleWorkingHours\Create::class)->name('vehicle-working-hours.create');
        Route::livewire('vehicle-working-hours/{vehicleWorkingHour}/edit', \App\Livewire\VehicleWorkingHours\Create::class)->name('vehicle-working-hours.edit');

        Route::livewire('vehicle-device-types', \App\Livewire\VehicleDeviceTypes\Index::class)->name('vehicle-device-types.index');
        Route::livewire('vehicle-device-types/create', \App\Livewire\VehicleDeviceTypes\Create::class)->name('vehicle-device-types.create');
        Route::livewire('vehicle-device-types/{vehicleDeviceType}/edit', \App\Livewire\VehicleDeviceTypes\Create::class)->name('vehicle-device-types.edit');

        Route::livewire('vehicle-equipment-items', \App\Livewire\VehicleEquipmentItems\Index::class)->name('vehicle-equipment-items.index');
    });
});

require __DIR__.'/settings.php';
