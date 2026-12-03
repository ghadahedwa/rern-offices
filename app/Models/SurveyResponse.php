<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ردٌّ واحد (إرسالة) على استبيان — والإجابات صفوفٌ في survey_answers، سطرٌ لكل سؤال
 * (وسطرٌ لكل خيارٍ مختار في الاختيار المتعدد).
 */
class SurveyResponse extends Model
{
    protected $fillable = [
        'survey_id', 'governorate_id', 'office_id', 'office_key', 'user_id',
        'device_token', 'ip_address', 'user_agent',
    ];

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(SurveyAnswer::class, 'response_id');
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
