<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** قيمة عنصر تجهيز على مقر: عدد أو حالة. NULL = لم يُسجَّل. */
class OfficeEquipmentValue extends Model
{
    protected $fillable = ['office_id', 'office_equipment_item_id', 'count', 'status'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(OfficeEquipmentItem::class, 'office_equipment_item_id');
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class)->withTrashed();
    }
}
