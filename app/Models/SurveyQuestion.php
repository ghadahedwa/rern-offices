<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * سؤالٌ في استبيان — نوعه من `App\Support\Surveys\QuestionTypes`، وخياراته `[{key, label}]`:
 * الإجابة تحفظ المفتاح لا النص، فتعديل صياغة خيارٍ في المسودّة لا يمسّ المعنى.
 */
class SurveyQuestion extends Model
{
    protected $fillable = [
        'survey_id', 'position', 'type', 'label', 'help', 'required',
        'options', 'settings', 'show_if_question_id', 'show_if_value',
    ];

    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'options'  => 'array',
            'settings' => 'array',
        ];
    }

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    /** اسم الخيار بمفتاحه — مفتاحٌ لم يعد في الخيارات يُعرض كما هو */
    public function optionLabel(?string $key): string
    {
        foreach ($this->options ?? [] as $option) {
            if ($option['key'] === $key) {
                return $option['label'];
            }
        }

        return (string) $key;
    }
}
