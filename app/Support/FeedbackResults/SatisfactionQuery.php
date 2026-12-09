<?php

namespace App\Support\FeedbackResults;

use App\Models\FeedbackSatisfaction;
use App\Models\User;
use App\Support\ArabicText;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;

/**
 * استعلام تقييمات «مدى رضائك بشكل عام» — المصدر الواحد لما يعرضه التقرير (SatisfactionReport) وقائمة
 * التقييمات والحذف الجماعي والتصدير، فلا يخرج ملفٌّ بأرقام تخالف الشاشة.
 *
 * ⚠️ التواريخ بحدود يوم القاهرة (`LocalTime`) لا بـ`FeedbackFilterSet::applyDateRange` (UTC) — وإلا اختلف
 *    عدد القائمة عن عدد الملخص لتقييمٍ بعد منتصف الليل بالقاهرة. والمعرّفان من الرابط يُفحصان بـ`ctype_digit`.
 */
final class SatisfactionQuery
{
    /** القائمة البيضاء للترتيب. */
    public const SORTABLE = ['created_at', 'score'];

    public static function build(
        ?string $from = null,
        ?string $to = null,
        string $governorateId = '',
        string $officeId = '',
        ?User $user = null,
        string $search = '',
        bool $trashed = false,
    ): Builder {
        $query = FeedbackSatisfaction::query();

        if ($trashed) {
            $query->onlyTrashed();
        }

        // $user = null بلا نطاق (الاختبارات والاستعمال الداخلي)
        if ($user !== null) {
            $query = FeedbackScope::apply($query, $user);
        }

        $term = trim($search);

        return $query
            ->when(ctype_digit($governorateId), fn ($q) => $q->where('governorate_id', $governorateId))
            ->when(ctype_digit($officeId), fn ($q) => $q->where('office_id', $officeId))
            ->when(LocalTime::dayStart($from), fn ($q, $d) => $q->where('created_at', '>=', $d->utc()))
            ->when(LocalTime::dayAfter($to), fn ($q, $d) => $q->where('created_at', '<', $d->utc()))
            // البحث بالهاتف أو باسم المقر (ArabicText لا like مباشراً)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('phone', 'like', "%{$term}%")
                ->orWhereHas('office', fn ($o) => $o->whereRaw(
                    ArabicText::sqlNormalize('name').' LIKE ?', ['%'.ArabicText::normalize($term).'%'],
                ))));
    }
}
