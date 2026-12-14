<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * استبيان احتياجات المقر (طلب م. محمد عبده 2026-12-02) — **صفٌّ واحد لكل مقر**: الإرسال لمقرٍّ له
 * استبيان يعدّله ولا يحتفظ بالنسخ القديمة («يحتفظ فقط بأحدث نسخة»).
 *
 * البنود ومسمّياتها هنا **مصدرٌ واحد** يقرأ منه الفورم العام والشاشة والـPDF والـExcel (بيانات لا واجهة،
 * كـFieldVisit::CHOICES). الخانات الخمس الأولى (الاسم · التاريخ · المحافظة · المقر · العنوان) إجبارية
 * والباقي كله اختياري.
 */
class OfficeNeed extends Model
{
    use HasFactory;

    /** الاحتياجات الإنشائية — اختيارٌ متعدد، عمودٌ منطقي لكلٍّ (يُعدّ بـSUM في الملخّص) */
    public const CONSTRUCTION = [
        'c_paint'          => 'دهانات',
        'c_carpentry'      => 'نجارة',
        'c_plumbing'       => 'أدوات صحية',
        'c_electricity'    => 'كهرباء',
        'c_internet'       => 'نقاط إنترنت',
        'c_lighting'       => 'إضاءة',
        'c_flooring'       => 'أرضيات',
        'c_security_fence' => 'سياج حديدي للتأمين',
    ];

    /** الأثاث — عددٌ لكل صنف، بترتيب رسالة العميل */
    public const FURNITURE = [
        'f_manager_desk'      => 'مكتب مدير',
        'f_small_desk'        => 'مكتب صغير',
        'f_swivel_chair'      => 'كرسي متحرك',
        'f_fixed_chair'       => 'كرسي ثابت',
        'f_waiting_chairs'    => 'كراسي استراحة',
        'f_stands'            => 'إستندات',
        'f_shanoh'            => 'شانوهات',
        'f_cabinets'          => 'دواليب',
        'f_drawer_units'      => 'وحدة أدراج',
        'f_wall_fans'         => 'مراوح حائط',
        'f_ceiling_fans'      => 'مراوح سقف',
        'f_large_carpets'     => 'سجاد كبير',
        'f_small_carpets'     => 'سجاد صغير',
        'f_fire_extinguishers'=> 'طفايات الحريق',
        'f_safes'             => 'خزينة',
        'f_ac_225'            => 'تكييف 2.25 حصان',
        'f_ac_3'              => 'تكييف 3 حصان',
        'f_curtains'          => 'ستائر',
        'f_bulbs'             => 'لمبات',
        'f_floodlights'       => 'كشافات إضاءة',
        'f_living_set'        => 'انتريه',
    ];

    /** الأجهزة — عددٌ لكل جهاز */
    public const DEVICES = [
        'd_computers'   => 'حاسب آلي',
        'd_printers'    => 'طابعات',
        'd_scanners'    => 'ماسح ضوئي',
        'd_fingerprint' => 'جهاز بصمة',
        'd_pos'         => 'ماكينة تحصيل',
    ];

    /** مستلزمات التشغيل — عددٌ لكل صنف (طلب م. محمد عبده 2026-12-10) */
    public const SUPPLIES = [
        's_copy_paper' => 'ورق تصوير',
        's_forms'      => 'نماذج',
        's_folders'    => 'حوافظ',
        's_inks'       => 'حبارات',
        's_drums'      => 'درامات',
        's_copier'     => 'ماكينة تصوير',
    ];

    /** أقصى عددٍ لصنفٍ واحد — رقمٌ أكبر خطأ كتابة */
    public const MAX_COUNT = 999;

    public const VIEW_PERMISSION   = 'offices.needs.view';
    public const DELETE_PERMISSION = 'offices.needs.delete';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reported_on' => 'date'] + array_fill_keys(array_keys(self::CONSTRUCTION), 'boolean');
    }

    /** العدّ (الأثاث ثم الأجهزة) — أعمدة الأعداد كلها */
    public static function countColumns(): array
    {
        return array_keys(self::FURNITURE + self::DEVICES + self::SUPPLIES);
    }

    /** العرض يشمل الطباعة والتصدير */
    public static function canView(?User $user): bool
    {
        return (bool) $user && ($user->hasRole('super-admin') || $user->can(self::VIEW_PERMISSION));
    }

    public static function canDelete(?User $user): bool
    {
        return (bool) $user && ($user->hasRole('super-admin') || $user->can(self::DELETE_PERMISSION));
    }

    /**
     * تعديل استبيان المقر من داخل النظام (خطوة في فورم المقر — Offices\Concerns\EditsOfficeNeed): لمن يعدّل
     * المقر وفي نطاقه، كالزيارة الميدانية (FieldVisit::canEditFor) — يُفحص لإظهار الخطوة **وعند الحفظ**.
     */
    public static function canEditFor(?User $user, Office $office): bool
    {
        return (bool) $user
            && ($user->hasRole('super-admin') || $user->can('offices.edit'))
            && \App\Support\OfficeScope::allows($user, $office);
    }

    /** إدارة الرابط (نسخ · QR · إيقاف · تغيير) للسوبر أدمن وحده */
    public static function canManageLink(?User $user): bool
    {
        return (bool) $user?->hasRole('super-admin');
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class)->withTrashed();
    }

    /** آخر مَن عدّل من داخل النظام — null لما جاء من الرابط */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** مسمّيات الاحتياجات الإنشائية المعلَّمة */
    public function constructionLabels(): array
    {
        return array_values(array_filter(self::CONSTRUCTION, fn ($label, $column) => (bool) $this->{$column}, ARRAY_FILTER_USE_BOTH));
    }
}
