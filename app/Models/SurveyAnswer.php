<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** إجابة سؤالٍ في رد — في العمود الذي يحدّده نوع السؤال (QuestionTypes::column) */
class SurveyAnswer extends Model
{
    protected $fillable = ['response_id', 'question_id', 'value_text', 'value_number', 'value_date'];

    protected function casts(): array
    {
        return [
            'value_date' => 'date',
        ];
    }

    public function response(): BelongsTo
    {
        return $this->belongsTo(SurveyResponse::class, 'response_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(SurveyQuestion::class, 'question_id');
    }
}
