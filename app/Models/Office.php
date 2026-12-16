<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Office extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => match($eventName) {
                'created' => 'إضافة مقر',
                'updated' => 'تعديل مقر',
                'deleted' => 'حذف مقر',
                default    => $eventName,
            });
    }

    protected $fillable = [
        'governorate_id', 'parent_office_id',
        'name', 'is_vip', 'head_name', 'head_mobile', 'established_at', 'opened_at', 'visited_at',
        'type_id', 'location_description_id', 'work_system_id',
        'address', 'google_maps_link', 'floors_description',
        'connection_type_id', 'working_hours_id', 'avg_daily_transactions',
        'contractual_status_id', 'structural_condition_id',
        'cleanliness_rating', 'archive_rating',
        'work_schedule_commitment', 'citizen_treatment_commitment',
        'microfilm_option_id', 'disabilities_access_id', 'fire_safety_id',
        'document_photocopying_service_id', 'buffet_service_id', 'cleanliness_contract_id',
        'office_area', 'district_court', 'Braille_sign_device', 'queue_management_system', 'surveillance_cameras',
        'payment_machine_count', 'computers_count', 'monitors_count', 'scanners_count', 'printers_count', 'fingerprints_count',
        'negatives_and_solutions', 'development_proposals',
        'windows_count', 'office_needs', 'air_conditioners_count', 'ups_count', 'fire_extinguishers_count',
        'debt_amount',
        'working_days', 'mechanization_at',
        'electricity_meter_type', 'electricity_meter_debt',
        'water_meter_type', 'water_meter_debt',
        // تقرير زيارة المستشار — نفس بنود المفتش ببادئة (App\Support\OfficeVisitReports)
        'counselor_visited_at', 'counselor_structural_condition_id',
        'counselor_cleanliness_rating', 'counselor_archive_rating',
        'counselor_work_schedule_commitment', 'counselor_citizen_treatment_commitment',
        'counselor_office_needs', 'counselor_negatives_and_solutions', 'counselor_development_proposals',
    ];

    protected $casts = [
        'is_vip'          => 'boolean',
        'established_at'  => 'date',
        'opened_at'       => 'date',
        'visited_at'      => 'date',
        'counselor_visited_at' => 'date',
        'mechanization_at' => 'date',
    ];

    public const CLEANLINESS_RATINGS = [
        'good'    => 'جيدة',
        'average' => 'متوسطة',
        'bad'     => 'سيئة',
    ];

    public const ARCHIVE_RATINGS = [
        'excellent' => 'ممتازة',
        'good'      => 'جيدة',
        'average'   => 'متوسطة',
        'bad'       => 'سيئة',
        'none'      => 'لا يوجد غرفة حفظ',
    ];

    public const COMMITMENT_RATINGS = [
        'excellent' => 'ممتازة',
        'good'      => 'جيدة',
        'average'   => 'متوسطة',
        'bad'       => 'سيئة',
    ];

    /** الزيارة الميدانية الواحدة للمقر (فهرسٌ فريد على office_id) */
    public function fieldVisit(): HasOne
    {
        return $this->hasOne(FieldVisit::class);
    }

    /** استبيان احتياجات المقر الواحد (فهرسٌ فريد على office_id) */
    public function officeNeed(): HasOne
    {
        return $this->hasOne(OfficeNeed::class);
    }

    /**
     * المقرات التي لم تُزر ميدانياً — «تمت الزيارة» تُحسب من الزيارة الميدانية وحدها
     * (الرابط أو خطوة المقر — صفٌّ واحد للمقر)، لا من تقرير المفتش (طلب المستخدمة 2026-12-14).
     * بلا شهور = لم يُزر أبداً · بشهور = لا زيارة منذ ذلك الحدّ (ومعها ما لم يُزر أبداً).
     * ⚠️ الحدّ يومٌ بتوقيت القاهرة و`'Y-m-d 00:00:00'` (العمود `date` يُخزَّن بالساعة على sqlite).
     * ⚠️ `whereNotNull` إلزامي: `NOT IN` على قائمةٍ فيها NULL لا يُرجع شيئاً.
     */
    public function scopeNotFieldVisited($query, ?int $months = null)
    {
        $visited = FieldVisit::query()->select('office_id')->whereNotNull('office_id')
            ->when($months, fn ($q) => $q->where('visited_on', '>=',
                \Carbon\CarbonImmutable::now(config('app.display_timezone', 'Africa/Cairo'))
                    ->subMonths($months)->format('Y-m-d 00:00:00')));

        return $query->whereNotIn('offices.id', $visited);
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    public function structuralCondition(): BelongsTo
    {
        return $this->belongsTo(StructuralCondition::class, 'structural_condition_id');
    }

    public function counselorStructuralCondition(): BelongsTo
    {
        return $this->belongsTo(StructuralCondition::class, 'counselor_structural_condition_id');
    }

    public function officeType(): BelongsTo
    {
        return $this->belongsTo(OfficeType::class, 'type_id');
    }

    /** المقرات التي يظهر نوعها للمواطن في بوابة رأي المواطن. */
    public function scopePublicFeedback($query)
    {
        return $query->whereHas('officeType', fn ($q) => $q->where('is_public', true));
    }

    /**
     * المقارّ التي بها عمالة متعاقدة — نوعها يقبل تسكين العاملين.
     *
     * تُستبعد بها أنواعٌ ليست مقارَّ عمل (استراحة · تحت الإنشاء · معلَّق بقرار ·
     * منتهي العمل به · غير مستغل · أراضٍ) حين يُسأل المستخدم «أين يعمل هذا الشخص؟».
     *
     * ⚠️ **للاختيار لا للعرض**: المقر الذي لا عمالة متعاقدة به يبقى في شاشة المقرات وتقاريره
     *    وإحصائياته كما هو، ويبقى ظاهراً على مَن سبق تسكينه فيه — إخفاؤه من
     *    السجلّ يُخفي تاريخاً صحيحاً.
     * ⚠️ ونوعٌ بلا صفٍّ في `office_types` (`type_id` فارغ) لا يمرّ — النوع
     *    مجهول، والمجهول لا تُفترض فيه عمالة.
     */
    public function scopeWithContractWorkers($query)
    {
        return $query->whereHas('officeType', fn ($q) => $q->where('has_contract_workers', true));
    }

    public function locationDescription(): BelongsTo
    {
        return $this->belongsTo(LocationDescription::class, 'location_description_id');
    }

    public function workSystem(): BelongsTo
    {
        return $this->belongsTo(WorkSystem::class, 'work_system_id');
    }

    public function connectionType(): BelongsTo
    {
        return $this->belongsTo(ConnectionType::class, 'connection_type_id');
    }

    public function workingHour(): BelongsTo
    {
        return $this->belongsTo(WorkingHour::class, 'working_hours_id');
    }

    public function contractualStatus(): BelongsTo
    {
        return $this->belongsTo(ContractualStatus::class, 'contractual_status_id');
    }

    public function MicrofilmOption(): BelongsTo
    {
        return $this->belongsTo(MicrofilmOption::class, 'microfilm_option_id');
    }

    public function DisabilitieAccess(): BelongsTo
    {
        return $this->belongsTo(DisabilitieAccess::class, 'disabilitie_access_id');
    }

    public function FireSafety(): BelongsTo
    {
        return $this->belongsTo(FireSafety::class, 'fire_safety_id');
    }

    public function DocumentPhotocopyingService(): BelongsTo
    {
        return $this->belongsTo(DocumentPhotocopyingService::class, 'document_photocopying_service_id');
    }

    public function BuffetService(): BelongsTo
    {
        return $this->belongsTo(BuffetService::class, 'buffet_service_id');
    }

    public function CleanlinessContract(): BelongsTo
    {
        return $this->belongsTo(CleanlinessContract::class, 'cleanliness_contract_id');
    }

    public function parentOffice(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'parent_office_id');
    }

    /**
     * مقرٌّ نشط بالاسم نفسه **والمحافظة نفسها** يمنع استرجاع هذا المحذوف.
     * ⚠️ الاثنان معاً: أسماء المقرات تتكرر بين المحافظات. الاسم بتطبيع ArabicText.
     */
    public function restoreConflict(): ?self
    {
        return static::query()
            ->where("governorate_id", $this->governorate_id)
            ->whereKeyNot($this->id)
            ->whereRaw(\App\Support\ArabicText::sqlNormalize("name").' = ?', [\App\Support\ArabicText::normalize($this->name)])
            ->first();
    }

    /** استرجاع المقر المحذوف: يرجع المقر المتعارض إن وُجد (ولا يسترجع)، وإلا يسترجع ويرجع null — مصدر واحد للشاشتين */
    public function restoreUnlessConflict(): ?self
    {
        if ($conflict = $this->restoreConflict()) {
            return $conflict;
        }

        $this->forceFill(['deleted_by' => null, 'delete_reason' => null])->save();
        $this->restore();

        return null;
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, "deleted_by");
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Office::class, 'parent_office_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(OfficeMedia::class);
    }

    /** قيم «عناصر تجهيزات المقرات» — تُقرأ بـ`OfficeEquipment::sections` */
    public function equipmentValues(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OfficeEquipmentValue::class);
    }

    public function brokenDevices(): HasMany
    {
        return $this->hasMany(OfficeBrokenDevice::class);
    }

    public function statistics(): HasMany
    {
        return $this->hasMany(OfficeStat::class);
    }

    protected static function booted(): void
    {
        // الحذف ناعم: الملفات تبقى للاسترجاع وتُمحى مع الحذف النهائي وحده
        static::forceDeleting(function (Office $office) {
            $office->media->each(function ($media) {
                Storage::disk('public')->delete($media->path);
            });
            $office->media()->delete();
        });
    }
}
