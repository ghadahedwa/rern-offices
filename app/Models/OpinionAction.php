<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * إجراءٌ متخذ على رأي — يُكتب عبر OpinionActions وحده. التعديل يحفظ الأصل، والحذف ناعم
 * (`deleted_at`) فيبقى الأثر ظاهراً مشطوباً.
 */
class OpinionAction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['kind', 'source_id', 'body', 'status_after', 'user_id'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'deleted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }
}
