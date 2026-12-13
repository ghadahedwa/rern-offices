<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * الرأي الفارغ بلا نصّ صار «منتهياً» (OpinionsQuery::STATUS_SQL) — فتنبيهاته «جديد» و«متأخر» غير المقروءة
 * تُغلق (تُعلَّم مقروءة كـNotifier::resolve) فتخرج من الجرس. بيانات لا بنية، ولا رجوع.
 */
return new class extends Migration
{
    public function up(): void
    {
        $blank = fn (string $col) => "({$col} IS NULL OR TRIM({$col}) = '')";

        $sources = [
            'rating'     => DB::table('feedback_ratings')->whereRaw($blank('notes')),
            'suggestion' => DB::table('feedback_suggestions')->whereRaw($blank('other_suggestion'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('feedback_suggestion_topic')
                    ->whereColumn('feedback_suggestion_topic.feedback_suggestion_id', 'feedback_suggestions.id')),
        ];

        foreach ($sources as $kind => $query) {
            $query->orderBy('id')->select('id')->chunk(500, function ($rows) use ($kind) {
                $keys = $rows->flatMap(fn ($r) => ["new:{$kind}:{$r->id}", "late:{$kind}:{$r->id}"])->all();

                DB::table('app_notifications')->whereIn('subject_key', $keys)->whereNull('read_at')
                    ->update(['read_at' => now()]);
            });
        }
    }

    public function down(): void
    {
        // لا رجوع: لا يُعرف أيّ المقروء قُرئ بيد صاحبه
    }
};
