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
        'survey_id', 'governorate_id', 'office_id', 'office_key', 'user_id', 'respondent_name', 'visited_on',
        'device_token', 'ip_address', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            // يومٌ كتبه المستخدم بلا دلالة توقيت — لا يُحوَّل (قاعدة التوقيت في CLAUDE.md)
            'visited_on' => 'date',
        ];
    }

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
        return $this->belongsTo(Office::class)->withTrashed();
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
