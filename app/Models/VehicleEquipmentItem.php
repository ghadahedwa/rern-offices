<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

/**
 * عنصر من تجهيزات السيارة المتنقلة (لابتوب · طابعات · المولد …) يُدار من «إدارة النظام».
 *
 * النوع `count` (عدد) أو `status` (توجد / معطلة / لا توجد). ⚠️ لا يتغيّر النوع بعد
 * أن يُسجَّل للعنصر قيمة — العدد المحفوظ لا يصير حالةً.
 */
class VehicleEquipmentItem extends Model
{
    public const KIND_COUNT  = 'count';
    public const KIND_STATUS = 'status';
    public const KINDS       = [self::KIND_COUNT, self::KIND_STATUS];

    protected $fillable = ['name', 'kind', 'legacy_column', 'order', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
        'order'     => 'integer',
    ];

    public function values(): HasMany
    {
        return $this->hasMany(VehicleEquipmentValue::class);
    }

    /** ترتيب العرض الواحد: الترتيب اليدوي ثم الاسم. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order')->orderBy('name');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** هل سُجِّلت له قيم على سيارات؟ — الحارس الفعلي للحذف وتغيير النوع (في الإجراء لا القالب). */
    public function isInUse(): bool
    {
        return Schema::hasTable('vehicle_equipment_values') && $this->values()->exists();
    }
}
