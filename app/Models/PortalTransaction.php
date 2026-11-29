<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * معاملة في بوابة المواطن — اسمها ومستنداتها و«خلي بالك» والفروع التي تقدّمها.
 *
 * يديرها السوبر أدمن وحده من «إدارة النظام»: ما يُكتب هنا يقرؤه المواطنون في الجمهورية كلها.
 */
class PortalTransaction extends Model
{
    use HasFactory;

    protected $fillable = ['number', 'name', 'service', 'documents', 'notes', 'branches', 'is_visible'];

    protected $casts = [
        'number'     => 'integer',
        'is_visible' => 'boolean',
    ];

    /** ما يراه المواطن — المخفية مسودّات لم تُنشر بعد. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }

    /** بترتيب أرقام الملف، والمعاملة بلا رقم في الآخر ثم بالاسم. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByRaw('number IS NULL')->orderBy('number')->orderBy('name')->orderBy('id');
    }

    /** الرقم بخانتين كما في الملف (٠١ لا ١). */
    public function displayNumber(): string
    {
        return $this->number === null ? '' : str_pad((string) $this->number, 2, '0', STR_PAD_LEFT);
    }
}
