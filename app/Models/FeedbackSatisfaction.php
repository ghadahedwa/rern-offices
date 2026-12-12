<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * «رضاك عن الخدمة» — درجة من ١ إلى ١٠ بلا أي بيانات شخصية.
 *
 * ⚠️ السلّم مُثبَّت: أي تغيير في الأسماء أو حدود الفئات يقطع المقارنة بين الشهور،
 * فلا يُعدَّل بعد النشر. (النصوص العربية هنا مشمولة باستثناء قاعدة اللغة الخاص بالبوابة.)
 *
 * التعريف الذي يُكتب في التقرير: ١–٤ سلبي · ٥ محايد · ٦–١٠ إيجابي.
 * (٥ ليست منتصف السلّم رياضياً — المنتصف ٥٫٥ — وهذا متعارف عليه.)
 */
class FeedbackSatisfaction extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['score', 'governorate_id', 'office_id', 'phone', 'device_token', 'ip_address', 'user_agent'];

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class)->withTrashed();
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    protected $casts = ['score' => 'integer'];

    /** الدرجة الأولى والأخيرة. */
    public const MIN = 1;

    public const MAX = 10;

    /** أول درجة تُحسب «راضياً». */
    public const SATISFIED_FROM = 6;

    /** الدرجة ← اسمها الذي يراه المواطن. */
    public const LABELS = [
        1  => 'غير راضٍ تماماً',
        2  => 'غير راضٍ جداً',
        3  => 'غير راضٍ',
        4  => 'غير راضٍ إلى حد ما',
        5  => 'متوسط (لا راضٍ ولا غير راضٍ)',
        6  => 'مقبول',
        7  => 'راضٍ إلى حد ما',
        8  => 'راضٍ',
        9  => 'راضٍ جداً',
        10 => 'راضٍ تماماً',
    ];

    /** فئات التقرير الأربع ← [من، إلى، الاسم]. */
    public const CATEGORIES = [
        'dissatisfied'   => [1, 4, 'غير راضٍ'],
        'neutral'        => [5, 5, 'محايد'],
        'satisfied'      => [6, 8, 'راضٍ'],
        'very_satisfied' => [9, 10, 'راضٍ جداً'],
    ];

    /** فئة درجة. */
    public static function categoryOf(int $score): string
    {
        foreach (self::CATEGORIES as $key => [$from, $to]) {
            if ($score >= $from && $score <= $to) {
                return $key;
            }
        }

        throw new \InvalidArgumentException("درجة خارج السلّم: {$score}");
    }
}
