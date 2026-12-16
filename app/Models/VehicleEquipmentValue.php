<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** قيمة عنصر تجهيز على سيارة: عدد أو حالة. NULL = لم يُسجَّل. */
class VehicleEquipmentValue extends Model
{
    protected $fillable = ['vehicle_id', 'vehicle_equipment_item_id', 'count', 'status'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(VehicleEquipmentItem::class, 'vehicle_equipment_item_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
