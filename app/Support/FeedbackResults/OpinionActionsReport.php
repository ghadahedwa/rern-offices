<?php

namespace App\Support\FeedbackResults;

use App\Models\OpinionAction;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * تقرير «الإجراء المتخذ» (المرحلة ٤) — المصدر الواحد لأرقامه ونصوصه: الشاشة والـPDF والـExcel
 * تقرأ منه، فلا يخرج ملفٌّ بأرقامٍ تخالف الشاشة.
 *
 * ⚠️ كل رأيٍ يُقرأ من OpinionsQuery نفسه (تاب بتاب): النطاق وفلاتر الفترة والمحافظة والمقر
 *    والتابات المسموحة كلها هناك، فالتقرير لا يعرض ما لا تراه شاشة «آراء المواطنين».
 */
final class OpinionActionsReport
{
    /**
     * أرقام كل تابٍ يفتحه المستخدم: عدد الآراء بكل حالة والإجمالي ونسبة المنتهي.
     *
     * @return array<string, array{new:int, in_progress:int, done:int, total:int, rate:?float}>
     */
    public static function summary(FeedbackFilterSet $filters, ?User $user): array
    {
        $out = [];

        foreach (FeedbackAccess::viewableOpinionTabs($user) as $tab) {
            $counts = array_fill_keys(OpinionActions::STATUSES, 0);

            $grouped = OpinionsQuery::build($filters, $user, '', $tab)
                ->reorder()
                ->select(DB::raw("COALESCE(os.status, 'new') as st"), DB::raw('count(*) as c'))
                ->groupBy(DB::raw("COALESCE(os.status, 'new')"))
                ->get();

            foreach ($grouped as $row) {
                if (array_key_exists($row->st, $counts)) {
                    $counts[$row->st] = (int) $row->c;
                }
            }

            $out[$tab] = $counts + ['total' => array_sum($counts), 'rate' => self::rate($counts[OpinionActions::DONE], array_sum($counts))];
        }

        return $out;
    }

    /** الملخص مقصوراً على الأنواع المختارة (فارغة = كلها) — فالجدول والإجمالي يتبعان فلتر النوع. */
    public static function only(array $summary, array $tabs): array
    {
        return $tabs === [] ? $summary : array_intersect_key($summary, array_flip($tabs));
    }

    /** مجموع التابات كلها بالأعمدة نفسها. */
    public static function totals(array $summary): array
    {
        $total = array_fill_keys([...OpinionActions::STATUSES, 'total'], 0);

        foreach ($summary as $row) {
            foreach (array_keys($total) as $key) {
                $total[$key] += $row[$key];
            }
        }

        return $total + ['rate' => self::rate($total[OpinionActions::DONE], $total['total'])];
    }

    /** نسبة المنتهي من الإجمالي — null حين لا آراء (لا «٠٪» تُوهم). */
    public static function rate(int $done, int $total): ?float
    {
        return $total > 0 ? round($done / $total * 100, 1) : null;
    }

    /**
     * الأنواع المختارة من مصفوفةٍ أو نصٍّ مفصولٍ بفواصل (رابط الـPDF) — ما يفتحه المستخدم وحده، بلا تكرار،
     * وبترتيب التابات المعتمد. فارغة = كل الأنواع.
     *
     * @return array<int, string>
     */
    public static function tabsFrom(mixed $input, ?User $user): array
    {
        $wanted = is_array($input) ? $input : explode(',', is_scalar($input) ? (string) $input : '');

        return array_values(array_filter(
            FeedbackAccess::viewableOpinionTabs($user),
            fn ($tab) => in_array($tab, array_map('strval', $wanted), true),
        ));
    }

    /** الآراء التي اتُّخذ عليها إجراء في تاب (قيد الإجراء أو منتهٍ) — الأحدث أولاً. */
    public static function actedQuery(FeedbackFilterSet $filters, ?User $user, string $tab, string $status = ''): Builder
    {
        $status = in_array($status, OpinionActions::SETTABLE, true) ? $status : '';

        return OpinionsQuery::build($filters, $user, '', $tab, 'desc', $status)->whereNotNull('os.status');
    }

    /**
     * الآراء المُجرى عليها من تابٍ بعينه أو من كل التابات (للملفّين) مع إجراءات كلٍّ منها في `actions`.
     * سقفٌ اختياري لأن mpdf يبني الشجرة كلها في الذاكرة.
     *
     * @return array{rows: Collection, total: int}
     */
    public static function acted(FeedbackFilterSet $filters, ?User $user, ?int $limit = null, array $onlyTabs = [], string $status = ''): array
    {
        $rows  = collect();
        $total = 0;

        foreach (FeedbackAccess::viewableOpinionTabs($user) as $tab) {
            // تابٌ بعينه (ما تفتحه الشاشة) أو كل التابات
            if ($onlyTabs !== [] && ! in_array($tab, $onlyTabs, true)) {
                continue;
            }

            $query  = self::actedQuery($filters, $user, $tab, $status);
            $total += (clone $query)->count();

            // المنتهي أولاً ثم قيد الإجراء، والأحدث أولاً داخل كلٍّ
            $query->reorder()->orderByRaw("CASE os.status WHEN 'done' THEN 0 ELSE 1 END")->orderByDesc('o.created_at')->orderBy('o.kind')->orderBy('o.id');

            $remaining = $limit === null ? null : $limit - $rows->count();

            if ($remaining !== null && $remaining <= 0) {
                continue;
            }

            $part = ($remaining === null ? $query : $query->limit($remaining))->get()
                ->map(fn ($row) => OpinionsQuery::hydrate($row))
                ->each(fn ($row) => $row->tab = $tab);

            $rows = $rows->concat($part);
        }

        return ['rows' => self::withActions($rows), 'total' => $total];
    }

    /** يُلحق بكل صفٍّ إجراءاته الباقية (غير المحذوفة) الأقدم أولاً — استعلامٌ لكل نوع لا لكل صف. */
    public static function withActions(Collection $rows): Collection
    {
        $byKey = [];

        foreach ($rows->groupBy('kind') as $kind => $group) {
            OpinionAction::with('user:id,name')
                ->where('kind', $kind)->whereIn('source_id', $group->pluck('id')->all())
                ->whereNull('deleted_at')->orderBy('id')->get()
                ->each(function (OpinionAction $action) use (&$byKey) {
                    $byKey[$action->kind.':'.$action->source_id][] = $action;
                });
        }

        return $rows->each(fn ($row) => $row->actions = collect($byKey[$row->kind.':'.$row->id] ?? []));
    }
}
