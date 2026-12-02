<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * تقرير زيارة ميدانية — صفٌّ لكل زيارة (طلب العميل 2026-11-29).
 *
 * البنود ومسمّياتها هنا **مصدرٌ واحد** يقرأ منه الفورم العام وشاشة النتائج والـPDF والـExcel
 * (بيانات لا واجهة، كـOffice::CLEANLINESS_RATINGS). الرقم = رقم البند في ورقة العميل.
 * ⚠️ مستقل عن تقريري المفتش والمستشار (OfficeVisitReports) — الدمج لاحقاً بقرار العميل.
 * تُعدَّل من الرابط (FieldVisit\Form) ومن داخل النظام (خطوة في فورم المقر — Offices\Concerns\EditsFieldVisit)، و`updated_via` يقول من أين.
 */
class FieldVisit extends Model
{
    use HasFactory;

    /** بنود الاختيار الواحد بترتيب الفورم: العمود => [رقم البند · المسمّى · الخيارات] */
    public const CHOICES = [
        'structural' => [4, 'الحالة الإنشائية', [
            'suitable'   => 'ملائمة لاستقبال المواطنين',
            'unsuitable' => 'غير ملائمة لاستقبال المواطنين',
        ]],
        'cleanliness' => [5, 'تقييم نظافة المقر', [
            'good' => 'جيدة', 'average' => 'متوسطة', 'bad' => 'سيئة',
        ]],
        'archive' => [6, 'تقييم غرفة الحفظ', [
            'good' => 'جيدة', 'average' => 'متوسطة', 'bad' => 'سيئة', 'none' => 'لا توجد غرفة حفظ',
        ]],
        'work_schedule' => [7, 'مدى الالتزام بمواعيد العمل', [
            'good' => 'جيد', 'average' => 'متوسط', 'bad' => 'سيئ',
        ]],
        'citizen_treatment' => [8, 'مدى الالتزام بحسن معاملة المواطنين', [
            'excellent' => 'ممتازة', 'good' => 'جيدة', 'average' => 'متوسطة', 'bad' => 'سيئة',
        ]],
        'qr_code' => [9, 'الكيو آر كود «رأيكم يهمنا»', [
            'active' => 'مفعّل', 'inactive' => 'غير مفعّل',
        ]],
        'processing_speed' => [10, 'سرعة إنجاز المعاملات', [
            'good' => 'جيدة', 'average' => 'متوسطة', 'slow' => 'بطيئة',
        ]],
        'e_booking' => [11, 'الحجز الإلكتروني', [
            'none' => 'لا يوجد حجز', 'regular' => 'حجز منتظم', 'irregular' => 'حجز غير منتظم',
        ]],
        'shift_transfer' => [12, 'ترحيل أعداد المعاملات من الفترة الصباحية إلى المسائية دون مبرر', [
            'yes' => 'يوجد', 'no' => 'لا يوجد',
        ]],
        // ١٤ لا ١٥: يلي «عدد المعاملات» في الفورم، وقوة المكتب بعده ١٥ (م. محمد عبده 2026-11-29: «١٣ بعدها ١٥ — غلطة»)
        'service_level' => [14, 'مستوى الخدمات المقدمة للمواطنين', [
            'excellent' => 'ممتازة', 'good' => 'جيدة', 'average' => 'متوسطة', 'bad' => 'سيئة',
        ]],
        // ١٦ — أُضيف بعد قوة المكتب ويُجاب بعد كتابة أعدادها (م. محمد عبده 2026-11-29)
        'staffing_fit' => [16, 'تناسب قوة المكتب مع عدد المعاملات', [
            'fit' => 'مناسب', 'surplus' => 'زيادة في عدد العاملين', 'shortage' => 'عجز في عدد العاملين',
        ]],
    ];

    /** البند ١٣ */
    public const DAILY_TRANSACTIONS = [13, 'عدد المعاملات اليومية'];

    /** البند ١٥ «إجمالي قوة المكتب» — عددٌ لكل وظيفة */
    public const STAFF_ITEM = [15, 'إجمالي قوة المكتب'];

    /**
     * بالمسمّيات الوظيفية لا الدرجات وبترتيب رسالة العميل (م. محمد عبده 2026-11-29: «٨ بس»).
     * الترتيب هنا ترتيب الفورم والعرض والـPDF والـExcel.
     */
    public const STAFF = [
        'staff_branch_head'     => 'رئيس فرع',
        'staff_notary'          => 'موثق',
        'staff_finance'         => 'تمويل ومحاسبة',
        'staff_admin_dev'       => 'باحث تنمية إدارية',
        'staff_data_entry'      => 'مدخل بيانات',
        'staff_worker'          => 'عامل',
        'staff_clerk'           => 'كاتب',
        'staff_survey_reviewer' => 'مراجع مساحي',
    ];

    /** النصوص الحرّة (اختيارية) */
    public const TEXTS = [
        // كانت «مقترحات التطوير» — ضمّت إليها المستخدمة احتياجات المقر 2026-12-02 (بديل خانة تقرير المفتش)
        'development_proposals' => 'مقترحات التطوير واحتياجات المقر',
        'citizen_harm'          => 'رصد أي تلاعب بشأن الإضرار بالمواطنين',
        'booking_obstacles'     => 'معوقات الحجز الإلكتروني',
        'unjustified_obstacles' => 'معوقات غير مبررة',
        // كانت «ملاحظات» — غيّرتها المستخدمة 2026-11-29، وهي آخر خانة في الفورم
        'actions_taken'         => 'الإجراءات المتخذة',
    ];

    /** أقصى عدد لوظيفةٍ واحدة — رقمٌ أكبر خطأ كتابة لا مكتب */
    public const MAX_STAFF = 999;

    public const VIEW_PERMISSION   = 'offices.field-visits.view';
    public const DELETE_PERMISSION = 'offices.field-visits.delete';

    protected $guarded = ['id'];

    /** العرض يشمل الطباعة والتصدير — طلب العميل الأول طباعة تقرير المحافظة */
    public static function canView(?User $user): bool
    {
        return (bool) $user && ($user->hasRole('super-admin') || $user->can(self::VIEW_PERMISSION));
    }

    public static function canDelete(?User $user): bool
    {
        return (bool) $user && ($user->hasRole('super-admin') || $user->can(self::DELETE_PERMISSION));
    }

    /** إدارة الرابط (نسخ · QR · إيقاف · تغيير) للسوبر أدمن وحده */
    public static function canManageLink(?User $user): bool
    {
        return (bool) $user?->hasRole('super-admin');
    }

    /**
     * إضافة زيارة المقر أو تعديلها من داخل النظام (تاب «الزيارة الميدانية») — لمن يعدّل المقر نفسه
     * (قرار المستخدمة 2026-12-02) وفي نطاقه، والرابط موقوفاً أو مفتوحاً.
     */
    public static function canEditFor(?User $user, Office $office): bool
    {
        return (bool) $user
            && ($user->hasRole('super-admin') || $user->can('offices.edit'))
            && \App\Support\OfficeScope::allows($user, $office);
    }

    /** هل تقع الزيارة في نطاق المستخدم؟ — زيارةٌ حُذف مقرها يراها السوبر أدمن وحده */
    public function inScopeOf(?User $user): bool
    {
        if ($user?->hasRole('super-admin')) {
            return true;
        }

        return $this->office && \App\Support\OfficeScope::allows($user, $this->office);
    }

    protected $casts = [
        'visited_on' => 'date',
    ];

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /** آخر مَن عدّل من داخل النظام — null لما جاء من الرابط */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** مسمّى إجابة بندٍ مخزَّنة — «—» لما لم يُجَب */
    public function choiceLabel(string $column): string
    {
        return self::CHOICES[$column][2][$this->{$column}] ?? '—';
    }

    /**
     * لون الإجابة بمعنى ألوان الحالة في دليل التصميم: ok (أخضر) · warn (كهرماني) · bad (أحمر) · '' (محايد).
     * «لا يوجد» ترحيلٌ دون مبرر جيدٌ لا سيئ — فالمعنى لكل بندٍ لا للمفتاح وحده.
     */
    public static function tone(string $column, ?string $value): string
    {
        return match (true) {
            $value === null                                   => '',
            $column === 'structural'                          => $value === 'suitable' ? 'ok' : 'bad',
            $column === 'qr_code'                             => $value === 'active' ? 'ok' : 'bad',
            $column === 'shift_transfer'                      => $value === 'no' ? 'ok' : 'bad',
            $column === 'e_booking'                           => ['regular' => 'ok', 'irregular' => 'warn', 'none' => 'bad'][$value] ?? '',
            $column === 'staffing_fit'                        => ['fit' => 'ok', 'surplus' => 'warn', 'shortage' => 'bad'][$value] ?? '',
            in_array($value, ['excellent', 'good'], true)     => 'ok',
            $value === 'average'                              => 'warn',
            in_array($value, ['bad', 'slow', 'none'], true)   => 'bad',
            default                                           => '',
        };
    }

    /** مجموع قوة المكتب — null إن لم تُسجَّل أي وظيفة */
    public function staffTotal(): ?int
    {
        $values = array_filter(array_map(fn ($c) => $this->{$c}, array_keys(self::STAFF)), fn ($v) => $v !== null);

        return $values === [] ? null : array_sum($values);
    }
}
