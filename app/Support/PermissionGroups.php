<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * تجميع الصلاحيات تحت عناوين — المصدر الواحد.
 *
 * تقرأ منه جهتان، ولو بنى كلٌّ منهما تجميعه لافترقا مع أوّل تعديل:
 *   - شبكة الصلاحيات في شاشة الأدوار  (permissions-grid.blade.php)
 *   - الأقسام المشروطة في فورم المستخدم (Users\Create · Users\Edit)
 *
 * ⚠️ المفتاح هو **العنوان** لا بادئة الصلاحية. والبادئة خاطئة في اتجاهين:
 *   - تفوّت: دور صلاحياته `vehicles.*` وحدها يحتاج المحافظات ولا يبدأ بـ`offices.`
 *   - تصطاد خطأً: `offices.settings` تبدأ بـ`offices.` وهي تحت «إدارة النظام» بلا نطاق محافظات
 *
 * ⚠️ كلاس لا config: التجميع يحتاج مطابقة بادئات واستثناءات، وملفات الـconfig
 *    لا تحمل closures (config:cache) — انظر التعليق في config/branches.php.
 */
class PermissionGroups
{
    /** عنوان الفرع => [اسم المجموعة الفرعية => مطابِق] · المطابِق: prefix (+except) أو names */
    public const GROUPS = [
        'home.branch_offices' => [
            'المحافظات'         => ['prefix' => 'governorates.'],
            'المقرات'           => ['prefix' => 'offices.', 'except' => ['offices.settings']],
            'السيارات المتنقلة' => ['prefix' => 'vehicles.'],
            'المطالبات'         => ['prefix' => 'claims.'],
        ],
        // نفس ترتيب config/branches.php — شبكة الأدوار والمنيو يقرآن ترتيباً واحداً
        'home.branch_feedback' => [
            'رأي المواطن'       => ['prefix' => 'feedback.'],
        ],
        'home.branch_contractors' => [
            // ⚠️ `contractors.settings` مستثناة: تحت «إدارة النظام» بلا نطاق محافظات،
            //    ولولا الاستثناء لطالبت البادئةُ مديرَ القوائم المرجعية بمحافظاتٍ لا معنى لها
            'العاملون بالتعاقد'    => ['prefix' => 'contractors.', 'except' => ['contractors.settings']],
        ],
        'home.branch_meetings' => [
            'الاجتماعات'        => ['prefix' => 'meetings.'],
        ],
        'home.branch_warehouses' => [
            'المخازن'           => ['prefix' => 'warehouses.', 'except' => ['warehouses.settings']],
        ],
        'home.branch_correspondence' => [
            'المراسلات'         => ['prefix' => 'correspondence.', 'except' => ['correspondence.settings']],
        ],
        // بلا نطاق محافظات — فليس في GOVERNORATE_BRANCHES
        'home.branch_finance' => [
            'الشئون المالية'    => ['prefix' => 'finance.'],
        ],
        'home.branch_system' => [
            'إعدادات المقرات'   => ['names' => ['offices.settings']],
            'إعدادات المخازن'   => ['names' => ['warehouses.settings']],
            // مدير النظام يدير قائمة الأطراف بلا أن ينتمي لطرف — فهذه لا تُظهر حقل الطرف
            'إعدادات المراسلات' => ['names' => ['correspondence.settings']],
            'إعدادات العاملين بالتعاقد' => ['names' => ['contractors.settings']],
            // بلا نطاق محافظات في البناء — ونطاق الردود (المرحلة ب) من محافظات المستخدم وأدوار الاستبيان
            'الاستبيانات'       => ['prefix' => 'surveys.'],
        ],
    ];

    /**
     * ترتيب العرض داخل المجموعة — `Permission::all()` يعطي ترتيب الإدخال (id)،
     * وهو ترتيب زرعٍ لا ترتيب قراءة. المذكور هنا يظهر بهذا الترتيب،
     * وغير المذكور يليه بترتيبه الأصلي.
     *
     * ترتيب المراسلات مقصود: القدرات المشتركة أولاً، ثم ما يخصّ رئيس الجهة،
     * فيقرأ المدير الفرق بين الأدوار الثلاثة من أعلى الجدول إلى أسفله.
     */
    public const DISPLAY_ORDER = [
        // المقرات: صلاحيات المقر أولاً، ثم تقريرا الزيارة متجاوِرَين (مستقلّان عن صلاحيات المقر)
        'offices.index',
        'offices.view',
        'offices.create',
        'offices.edit',
        'offices.inspector-report.view',
        'offices.inspector-report.edit',
        'offices.counselor-report.view',
        'offices.counselor-report.edit',
        'offices.field-visits.view',
        'offices.field-visits.delete',
        'offices.needs.view',
        'offices.needs.delete',

        'correspondence.index',
        'correspondence.view',
        'correspondence.create',
        'correspondence.attachments',
        'correspondence.export',
        'correspondence.assign',
        'correspondence.approve',
        'correspondence.stamp',
        'correspondence.delegate',
        'correspondence.delete',
        'correspondence.share',

        // المخازن **مرتَّبة بالدور** كترتيب المراسلات أعلاه:
        //   الخمس الأولى دور **المفتش** (وهو أكثر الأدوار حَمَلةً — ثلاثة عشر)،
        //   ثم ما ينفرد به **أمين المخزن الرئيسي**، ثم الحذف.
        // فمَن يُنشئ دور مفتشٍ يعلّم الخمس المتتالية في أعلى الجدول ولا يتخطّى.
        //
        // ⚠️ و`opening` ثانيةً وهي **الأخطر** (تكتب الرصيد كتابةً) — فلا يحرسها
        //    موضعُها بل **نصّها**: «ضبط الرصيد الافتتاحي (يكتب الرصيد كتابةً)».
        'warehouses.index',
        'warehouses.opening',
        'warehouses.issue',
        'warehouses.export',
        'warehouses.attachments',
        'warehouses.incoming',
        'warehouses.transfer',
        'warehouses.delete',

        // العاملون بالتعاقد **بالدور** كسابقتيها: الاثنتان الأوليان دور المفتش اليومي
        // (يطالع القائمة ويسجّل الحضور)، ثم إدارة البيانات، ثم الحذف.
        'contractors.index',
        'contractors.attendance',
        'contractors.create',
        'contractors.edit',
        'contractors.export',
        'contractors.delete',

        // الشئون المالية: العرض والإدخال لكل جزء، ثم التصحيح والحذف والتقارير (FinanceAccess::ALL)
        'finance.total.view',
        'finance.units.view',
        'finance.units.create',
        'finance.edit',
        'finance.delete',
        'finance.reports',
    ];

    /**
     * العناوين التي تستلزم اختيار محافظات (نطاقها محافظة).
     *
     * ⚠️ قائمة لا قيمة واحدة: نتائج رأي المواطن مربوطة بالمحافظات مثل المقرات
     *    تماماً (نفس pivot `governorate_user`)، فدور بـ`feedback.view` وحدها
     *    يحتاج المحافظات — ولولا وجوده هنا لحُفظ المستخدم بلا محافظة فلا يرى شيئاً.
     */
    public const GOVERNORATE_BRANCHES = [
        'home.branch_offices',
        'home.branch_feedback',
        // المفتش يسجّل حضور مدخلي مقرات محافظاته — بلا محافظةٍ لا يرى مقرّاً يسجّل عليه
        'home.branch_contractors',
    ];

    /**
     * صلاحياتٌ بعينها نطاقها محافظة وعنوانها ليس كذلك — ردود الاستبيانات تحت «إدارة النظام»
     * (حيث `offices.settings` بلا نطاق)، لكن صاحبها يرى ردود مقرات محافظاته وحدها.
     */
    public const GOVERNORATE_PERMISSIONS = [
        'surveys.responses',
    ];

    /** العنوان الذي يستلزم اختيار طرف ومسمّى وظيفي (نطاقه جهة). */
    public const ENTITY_BRANCH = 'home.branch_correspondence';

    /**
     * العنوان الذي يستلزم اختيار مخازن (نطاقه مخزن).
     *
     * ⚠️ العنوان لا البادئة: `warehouses.settings` تبدأ بـ`warehouses.` وهي
     *    تحت «إدارة النظام» — ومَن يدير قائمة الأصناف والوحدات لا يلزمه
     *    نطاق مخزن، فلا يُطالَب باختيارٍ لا معنى له.
     */
    public const WAREHOUSE_BRANCH = 'home.branch_warehouses';

    /**
     * الصلاحيات المعطاة مجمَّعة كما تعرضها شبكة الأدوار.
     *
     * @param  Collection<int, \Spatie\Permission\Models\Permission>  $permissions
     * @return array<string, array<string, Collection>>
     */
    public static function group(Collection $permissions): array
    {
        return collect(self::GROUPS)
            ->map(fn (array $subGroups) => collect($subGroups)
                ->map(fn (array $matcher) => $permissions
                    ->filter(fn ($permission) => self::matches($permission->name, $matcher))
                    ->sortBy(fn ($permission) => self::displayRank($permission->name))
                    ->values()
                )
                ->all()
            )
            ->all();
    }

    /** موضع الصلاحية في ترتيب العرض — غير المذكورة تُدفَع إلى الآخر بترتيبها الأصلي. */
    protected static function displayRank(string $permissionName): int
    {
        $rank = array_search($permissionName, self::DISPLAY_ORDER, true);

        return $rank === false ? PHP_INT_MAX : $rank;
    }

    /** هل ضمن هذه الصلاحيات ما يقع تحت العنوان المعطى؟ */
    public static function hasBranch(iterable $permissionNames, string $branchKey): bool
    {
        $matchers = self::GROUPS[$branchKey] ?? [];

        foreach ($permissionNames as $name) {
            foreach ($matchers as $matcher) {
                if (self::matches($name, $matcher)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** هل يستلزم هذا الدور اختيار محافظات؟ (أي عنوان نطاقه محافظة يكفي) */
    public static function needsGovernorates(iterable $permissionNames): bool
    {
        $names = is_array($permissionNames) ? $permissionNames : iterator_to_array($permissionNames);

        foreach (self::GOVERNORATE_BRANCHES as $branchKey) {
            if (self::hasBranch($names, $branchKey)) {
                return true;
            }
        }

        return (bool) array_intersect($names, self::GOVERNORATE_PERMISSIONS);
    }

    /** هل يستلزم هذا الدور اختيار طرف ومسمّى وظيفي؟ */
    public static function needsEntity(iterable $permissionNames): bool
    {
        return self::hasBranch($permissionNames, self::ENTITY_BRANCH);
    }

    /**
     * هل يستلزم هذا الدور اختيار وحدات حسابية؟ — صلاحيتا الوحدات بعينهما لا عنوان الفرع:
     * صاحب الحسابات العامة وحدها لا وحدة له.
     */
    public static function needsFinanceUnits(iterable $permissionNames): bool
    {
        $names = is_array($permissionNames) ? $permissionNames : iterator_to_array($permissionNames);

        return (bool) array_intersect($names, [
            \App\Support\Finance\FinanceAccess::UNITS_VIEW,
            \App\Support\Finance\FinanceAccess::UNITS_CREATE,
        ]);
    }

    /** هل يستلزم هذا الدور اختيار مخازن؟ */
    public static function needsWarehouses(iterable $permissionNames): bool
    {
        return self::hasBranch($permissionNames, self::WAREHOUSE_BRANCH);
    }

    protected static function matches(string $permissionName, array $matcher): bool
    {
        if (isset($matcher['names'])) {
            return in_array($permissionName, $matcher['names'], true);
        }

        if (in_array($permissionName, $matcher['except'] ?? [], true)) {
            return false;
        }

        return str_starts_with($permissionName, $matcher['prefix']);
    }
}
