<?php

/*
|--------------------------------------------------------------------------
| فروع المنظومة (Branches)
|--------------------------------------------------------------------------
| كل فرع = منظومة ليها sidebar وداشبورد خاص. الفروع مجرد تجميع للتنقّل —
| مفيش صلاحية فرع تتخزّن؛ دخول الفرع مُشتَق من صلاحيات المستخدم:
|   - super_admin_only = true  → الفرع للسوبر أدمن فقط
|   - permissions[]            → المستخدم يدخل لو عنده أي صلاحية منها (أو super-admin)
|
| current branch يتحدد بمطابقة اسم الـ route الحالي مع route_patterns.
| ملاحظة: بدون closures عشان config:cache.
*/

return [

    'offices' => [
        'label'         => 'home.branch_offices',
        'icon'          => 'building-office-2',
        'default_route' => 'dashboard',
        // صفحة الدخول للفرع حسب صلاحية المستخدم (أول متاح). null = متاح لأي حد يدخل الفرع.
        // القيمة الخاصة 'role:super-admin' تعني الدور مش صلاحية.
        'entries' => [
            'dashboard' => null,
        ],
        'route_patterns' => [
            'dashboard',
            'offices.*',
            'vehicles.*',
            'claims.*',
            'reports.*',
            'governorates.*',
        ],
        'super_admin_only' => false,
        'permissions' => [
            'offices.index',
            'offices.export',
            'offices.phone-directory',
            // صاحب تقرير الزيارة وحده يدخل الفرع ليصل إلى قائمته من المنيو
            'offices.inspector-report.view',
            'offices.inspector-report.edit',
            'offices.counselor-report.view',
            'offices.counselor-report.edit',
            // البحث الميداني — صاحبه وحده يدخل الفرع ليصل إلى الزيارات من المنيو
            'offices.field-visits.view',
            'offices.field-visits.delete',
            // احتياجات المقرات — صاحبها وحده يدخل الفرع ليصل إلى شاشتها من المنيو
            'offices.needs.view',
            'offices.needs.delete',
            'vehicles.index',
            'vehicles.export',
            'claims.index',
            'governorates.index',
        ],
    ],

    // نتائج بوابة رأي المواطن — بعد المقرات مباشرة: نطاقه نفس نطاقها (المحافظة)
    // وقارئه هو قارئها، فيقع في المنيو بجوارها لا في آخر القائمة.
    'feedback' => [
        'label'         => 'home.branch_feedback',
        'icon'          => 'chat-bubble-left-right',
        'default_route' => 'feedback-results.dashboard',
        // مَن له المرفوضات أو «آراء المواطنين» وحدهما يدخل عليهما مباشرة — اللوحة تردّه ٤٠٣
        'entries' => [
            'feedback-results.dashboard' => 'feedback.view',
            'feedback-results.opinions'  => 'feedback.opinions',
            'feedback-results.rejected'  => 'feedback.rejected',
        ],
        'route_patterns' => [
            // ملاحظة: البوابة العامة اسمها 'feedback.*' — النمط ده بيخصّ الشاشات الإدارية فقط
            'feedback-results.*',
            // صفحة «كل التنبيهات» — تنبيهاتها كلها من «الإجراء المتخذ» حالياً، فمكانها فرعه لا آخر فرعٍ زاره المستخدم.
            // ⚠️ حين تصل تنبيهات موديولٍ آخر (المراسلات) يُعاد النظر فيها.
            'notifications.*',
        ],
        'super_admin_only' => false,
        'permissions' => [
            'feedback.view',
            'feedback.export',
            'feedback.delete',
            'feedback.rejected',
            'feedback.opinions',
            'feedback.actions',
            'feedback.actions.edit',
            'feedback.actions.delete',
        ],
    ],

    // العاملون بالتعاقد — نطاقه المحافظة كالمقرات ورأي المواطن (نفس pivot governorate_user)،
    // وقارئه هو المفتش نفسه، فموضعه بجوارهما لا في آخر القائمة.
    // ⚠️ مَن له التسجيل وحده (contractors.attendance) يهبط على شاشة الحضور مباشرة —
    //    رابطٌ يؤدي إلى ٤٠٣ أسوأ من غيابه.
    'contractors' => [
        'label'         => 'home.branch_contractors',
        'icon'          => 'user-group',
        'default_route' => 'contractors.dashboard',
        // ⚠️ الخريطة **اسم الراوت => الصلاحية** لا العكس — وتطابقُ الطرفين في
        //    الصيغة القديمة (`contractors.index => contractors.index`) كان يُخفي الاتجاه.
        // ⚠️ صاحب العرض يهبط على اللوحة، وصاحب التسجيل وحده على شاشة الحضور —
        //    اللوحة بصلاحية `contractors.index` فتردّه ٤٠٣ لو صارت مدخله.
        'entries' => [
            'contractors.dashboard'  => 'contractors.index',
            'contractors.attendance' => 'contractors.attendance',
        ],
        'route_patterns' => [
            'contractors.*',
        ],
        'super_admin_only' => false,
        // الإضافة والتعديل والحذف والتصدير لا معنى لها بلا عرضٍ أو تسجيل،
        // فلا تفتح الفرع وحدها — وإلا دخل صاحبها فرعاً بلا صفحة دخول.
        'permissions' => [
            'contractors.index',
            'contractors.attendance',
        ],
    ],

    'meetings' => [
        'label'         => 'home.branch_meetings',
        'icon'          => 'calendar-days',
        'default_route' => 'meetings.index',
        'entries' => [
            'meetings.index' => null,
        ],
        'route_patterns' => [
            'meetings.*',
        ],
        'super_admin_only' => false,
        'permissions' => [
            'meetings.index',
            'meetings.view',
            'meetings.create',
            'meetings.edit',
            'meetings.delete',
        ],
    ],

    'warehouses' => [
        'label'         => 'home.branch_warehouses',
        'icon'          => 'archive-box',
        'default_route' => 'warehouses.dashboard',
        'entries' => [
            'warehouses.dashboard' => null,
        ],
        'route_patterns' => [
            'warehouses.*',
            // إدارة المخازن (تسجيل/تعديل المخازن نفسها) — كيان تشغيلي زي المقرات، مش قائمة مرجعية
            'warehouse-manage.*',
        ],
        'super_admin_only' => false,
        'permissions' => [
            'warehouses.index',
            'warehouses.create',
            'warehouses.export',
            'warehouses.settings',
        ],
    ],

    // المراسلات — الوارد والصادر والمسودات والتكليفات والتفويض.
    // ⚠️ `correspondence-entities.*` (أطراف المراسلات) تبقى في فرع «إدارة النظام»
    //    كباقي القوائم المرجعية — والنمط هنا `correspondence.*` بنقطة، فلا يطابقها.
    'correspondence' => [
        'label'         => 'home.branch_correspondence',
        'icon'          => 'envelope',
        'default_route' => 'correspondence.inbox',
        'entries' => [
            'correspondence.inbox' => 'correspondence.index',
        ],
        'route_patterns' => [
            'correspondence.*',
        ],
        'super_admin_only' => false,
        'permissions' => [
            'correspondence.index',
            'correspondence.create',
            'correspondence.export',
        ],
    ],

    // الشئون المالية — أربعة حسابات بأرقام شهرية للجمهورية (documentation/finance-system.md).
    // ⚠️ بلا نطاق محافظات. و`court-building-items.*` (عناصر أبنية المحاكم) تبقى في
    //    «إدارة النظام» كباقي القوائم المرجعية — والنمط هنا `finance.*` فلا يطابقها.
    'finance' => [
        'label'         => 'home.branch_finance',
        'icon'          => 'banknotes',
        'default_route' => 'finance.total',
        // الهبوط على أول صفحةٍ يملك عرضها (الراوت => الصلاحية)
        'entries' => [
            'finance.total'           => 'finance.total.view',
            // صاحب الوحدات وحدها يهبط على أول وحدةٍ له (راوتٌ بلا معاملات يحوّل إليها)
            'finance.my-unit'         => 'finance.units.view',
        ],
        'route_patterns' => [
            'finance.*',
        ],
        'super_admin_only' => false,
        // صلاحيات العرض وحدها تفتح الفرع (`FinanceAccess::BRANCH`) — الإدخال والتصحيح لا يفتحانه بلا عرض.
        'permissions' => [
            'finance.total.view',
            'finance.units.view',
        ],
    ],

    'system' => [
        'label'         => 'home.branch_system',
        'icon'          => 'cog-6-tooth',
        'default_route' => 'system-dashboard',
        'entries' => [
            // داشبورد النظام هي صفحة الدخول للجميع (متاحة لكل من يدخل الفرع)
            'system-dashboard' => null,
        ],
        'route_patterns' => [
            'system-dashboard',
            'system-freeze',
            'design-guide',
            'portal-transactions.*',
            // منشئ الاستبيانات (القائمة والبناء — صفحة التعبئة بقالب البوابة فلا يلزمها فرع)
            'surveys.*',
            'users.*',
            'roles.*',
            // إعدادات المخازن (الأصناف والأنواع والوحدات — قوائم مرجعية). إدارة المخازن نفسها انتقلت لفرع المخازن.
            'items.*',
            'warehouse-types.*',
            'item-units.*',
            'item-categories.*',
            // إعدادات المقرات (القوائم المرجعية للمقرات والسيارات) — تهيئة يديرها الأدمن
            'office-types.*',
            'location-descriptions.*',
            'work-systems.*',
            'working-hours.*',
            'connection-types.*',
            'device-types.*',
            'office-equipment-items.*',
            'contractual-statuses.*',
            'structural-conditions.*',
            'disabilities-access.*',
            'fire-safety.*',
            'document-photocopying-services.*',
            'buffet-services.*',
            'cleanliness-contracts.*',
            'microfilm-options.*',
            'vehicle-types.*',
            'vehicle-brands.*',
            'vehicle-work-systems.*',
            'vehicle-working-hours.*',
            'vehicle-device-types.*',
            'vehicle-equipment-items.*',
            // إعدادات المراسلات (أطراف المراسلات — قائمة مرجعية).
            // فرع المراسلات المستقل يُنشأ مع شاشات الوارد والصادر لا قبلها.
            'correspondence-entities.*',
            // إعدادات العاملين بالتعاقد (حالات الحضور — قائمة مرجعية).
            // ⚠️ النمط `attendance-statuses.*` لا `contractors.*` — الأخير فرع مستقل بنطاق محافظة
            'attendance-statuses.*',
            // إعدادات الشئون المالية (عناصر أبنية المحاكم — قائمة مرجعية، سوبر أدمن وحده)
            'court-building-items.*',
            // والوحدات الحسابية — ⚠️ النمط `finance-units.*` لا `finance.*` (فرع الشئون المالية)
            'finance-units.*',
        ],
        'super_admin_only' => false,
        'permissions' => [
            // المستخدمون والأدوار للسوبر أدمن فقط حالياً؛ offices.settings/warehouses.settings يفتح الفرع لمدير الإعدادات
            'offices.settings',
            'warehouses.settings',
            'correspondence.settings',
            'contractors.settings',
            'surveys.manage',
            'surveys.responses',
        ],
    ],

];
