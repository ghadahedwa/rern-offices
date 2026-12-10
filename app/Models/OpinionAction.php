<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** إجراءٌ متخذ على رأي — سجلٌّ متتابع لا يُعدَّل ولا يُحذف (يُكتب عبر OpinionActions وحده). */
class OpinionAction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['kind', 'source_id', 'body', 'status_after', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
