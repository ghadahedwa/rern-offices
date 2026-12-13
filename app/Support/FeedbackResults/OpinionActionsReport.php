<?php

namespace App\Support\FeedbackResults;

use App\Models\OpinionAction;
use App\Models\User;
use Carbon\CarbonImmutable;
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
                ->select(DB::raw(OpinionsQuery::STATUS_SQL." as st"), DB::raw('count(*) as c'))
                ->groupBy(DB::raw(OpinionsQuery::STATUS_SQL))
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

    /**
     * التفصيل بالمحافظة ثم المقر: آراء كل مكانٍ بحالتها ونسبة المنتهي — يكشف أين تتأخر المعالجة.
     * الأكثر «جديداً» أولاً. الآراء بلا محافظة/مقر (أفكار التطوير) تُجمع تحت «بلا محافظة» لا تُسقط.
     * ⚠️ فلتر الحالة لا يدخل هنا (الأعمدة الثلاثة هي المقياس)، والنطاق والفلاتر من OpinionsQuery نفسه.
     *
     * @param  array<int, string>  $tabs  فارغة = كل ما يفتحه المستخدم
     * @return array<int, array{id:int, name:string, new:int, in_progress:int, done:int, total:int, rate:?float, offices:array}>
     */
    public static function breakdown(FeedbackFilterSet $filters, ?User $user, array $tabs = []): array
    {
        $tabs  = $tabs !== [] ? $tabs : FeedbackAccess::viewableOpinionTabs($user);
        $cells = [];   // [gov][office] => counts

        foreach ($tabs as $tab) {
            if (! in_array($tab, FeedbackAccess::viewableOpinionTabs($user), true)) {
                continue;
            }

            $rows = OpinionsQuery::build($filters, $user, '', $tab)->reorder()
                ->select('o.governorate_id', 'o.office_id', DB::raw(OpinionsQuery::STATUS_SQL." as st"), DB::raw('count(*) as c'))
                ->groupBy('o.governorate_id', 'o.office_id', DB::raw(OpinionsQuery::STATUS_SQL))
                ->get();

            foreach ($rows as $r) {
                if (! in_array($r->st, OpinionActions::STATUSES, true)) {
                    continue;
                }

                $cells[(int) $r->governorate_id][(int) $r->office_id][$r->st] = ($cells[(int) $r->governorate_id][(int) $r->office_id][$r->st] ?? 0) + (int) $r->c;
            }
        }

        $govNames    = \App\Models\Governorate::whereIn('id', array_keys($cells))->pluck('name', 'id');
        $officeIds   = collect($cells)->flatMap(fn ($o) => array_keys($o))->unique()->all();
        $officeNames = \App\Models\Office::withTrashed()->whereIn('id', $officeIds)->get(['id', 'name', 'deleted_at'])
            ->mapWithKeys(fn ($o) => [$o->id => $o->name.($o->trashed() ? ' ('.__('home.fr_deleted_office').')' : '')]);

        $line = function (array $counts): array {
            $c = array_merge(array_fill_keys(OpinionActions::STATUSES, 0), $counts);

            return $c + ['total' => array_sum($c), 'rate' => self::rate($c[OpinionActions::DONE], array_sum($c))];
        };
        $sum = fn (array $parts) => array_map(fn ($k) => array_sum(array_column($parts, $k)), array_combine(OpinionActions::STATUSES, OpinionActions::STATUSES));

        $out = [];

        foreach ($cells as $govId => $offices) {
            $officeLines = [];

            foreach ($offices as $officeId => $counts) {
                $officeLines[] = ['id' => $officeId, 'name' => $officeId ? ($officeNames[$officeId] ?? '—') : __('home.fr_ar_no_office')] + $line($counts);
            }

            usort($officeLines, fn ($a, $b) => [$b['new'], $a['name']] <=> [$a['new'], $b['name']]);

            $out[] = ['id' => $govId, 'name' => $govId ? ($govNames[$govId] ?? '—') : __('home.fr_ar_no_governorate')]
                + $line($sum($officeLines)) + ['offices' => $officeLines];
        }

        usort($out, fn ($a, $b) => [$b['new'], $a['name']] <=> [$a['new'], $b['name']]);

        return $out;
    }

    /** حدّا «الجديد المتأخر» بالأيام. */
    public const LATE_DAYS = [7, 30];

    /**
     * سرعة الإنجاز على الأنواع المعروضة: متوسط الأيام من تاريخ الرأي حتى صار «منتهياً» (وقت آخر تغيير للحالة)،
     * وعدد الآراء «الجديدة» التي مرّ عليها أكثر من ٧ أيام وأكثر من ٣٠ يوماً بلا أي إجراء.
     * ⚠️ فلتر الحالة لا يدخل هنا (الجديد والمنتهي معاً هما المقياس)، والنطاق والفلاتر من OpinionsQuery نفسه.
     * ⚠️ المتوسط يُجمَّع من مجموع الثواني والعدد لا متوسط المتوسطات فيحسب كل رأيٍ بوزنه.
     *
     * @param  array<int, string>  $tabs  فارغة = كل ما يفتحه المستخدم
     * @return array{avg_days:?float, done_count:int, late_7:int, late_30:int}
     */
    public static function speed(FeedbackFilterSet $filters, ?User $user, array $tabs = []): array
    {
        $tabs   = $tabs !== [] ? $tabs : FeedbackAccess::viewableOpinionTabs($user);
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $secs   = $sqlite
            ? "CAST(strftime('%s', os.updated_at) AS INTEGER) - CAST(strftime('%s', o.created_at) AS INTEGER)"
            : 'TIMESTAMPDIFF(SECOND, o.created_at, os.updated_at)';
        $now     = CarbonImmutable::now();
        $limit7  = $now->subDays(self::LATE_DAYS[0])->format('Y-m-d H:i:s');
        $limit30 = $now->subDays(self::LATE_DAYS[1])->format('Y-m-d H:i:s');

        $sum = $done = $late7 = $late30 = 0;

        foreach ($tabs as $tab) {
            if (! in_array($tab, FeedbackAccess::viewableOpinionTabs($user), true)) {
                continue;
            }

            $row = OpinionsQuery::build($filters, $user, '', $tab)->reorder()->select([])->selectRaw(
                "COALESCE(SUM(CASE WHEN os.status = 'done' THEN {$secs} END), 0) as secs, "
                ."COALESCE(SUM(CASE WHEN os.status = 'done' THEN 1 ELSE 0 END), 0) as done_n, "
                ."COALESCE(SUM(CASE WHEN os.status IS NULL AND o.is_blank = 0 AND o.created_at < ? THEN 1 ELSE 0 END), 0) as l7, "
                ."COALESCE(SUM(CASE WHEN os.status IS NULL AND o.is_blank = 0 AND o.created_at < ? THEN 1 ELSE 0 END), 0) as l30",
                [$limit7, $limit30],
            )->first();

            $sum    += (int) $row->secs;
            $done   += (int) $row->done_n;
            $late7  += (int) $row->l7;
            $late30 += (int) $row->l30;
        }

        return [
            'avg_days'   => $done > 0 ? round(max($sum, 0) / $done / 86400, 1) : null,
            'done_count' => $done,
            'late_7'     => $late7,
            'late_30'    => $late30,
        ];
    }

    /**
     * الملخص تحت فلتر الحالة: عمود الحالة المختارة وحده يحمل رقماً (والباقي null يُعرض «—»)، والإجمالي = عددها،
     * ونسبة المنتهي null — لا معنى لها وقد حُجبت بقية الحالات. بلا فلتر: كما هو.
     */
    public static function forStatus(array $summary, string $status): array
    {
        if (! in_array($status, OpinionActions::STATUSES, true)) {
            return $summary;
        }

        return array_map(function (array $row) use ($status) {
            $kept = [];
            foreach (OpinionActions::STATUSES as $key) {
                $kept[$key] = $key === $status ? $row[$key] : null;
            }

            return $kept + ['total' => $row[$status], 'rate' => null];
        }, $summary);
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
                $total[$key] += $row[$key] ?? 0;
            }
        }

        // تحت فلتر الحالة (أعمدةٌ محجوبة null) لا معنى لنسبة المنتهي
        $masked = collect($summary)->contains(fn ($row) => in_array(null, [$row['new'], $row['in_progress'], $row['done']], true));

        return $total + ['rate' => $masked ? null : self::rate($total[OpinionActions::DONE], $total['total'])];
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
    public static function actedQuery(FeedbackFilterSet $filters, ?User $user, string $tab, string $status = '', ?OpinionActionFilter $actions = null): Builder
    {
        $status = in_array($status, OpinionActions::SETTABLE, true) ? $status : '';

        $query = OpinionsQuery::build($filters, $user, '', $tab, 'desc', $status)->whereNotNull('os.status');

        // فلتر الإجراء: يبقى رأيٌ له إجراءٌ باقٍ (غير محذوف) مطابق لكاتبه وتاريخه
        if ($actions?->isActive()) {
            $query->whereExists(function ($sub) use ($actions) {
                $sub->selectRaw('1')->from('opinion_actions as oa')
                    ->whereColumn('oa.kind', 'o.kind')->whereColumn('oa.source_id', 'o.id')
                    ->whereNull('oa.deleted_at');
                $actions->apply($sub);
            });
        }

        return $query;
    }

    /**
     * الآراء المُجرى عليها من تابٍ بعينه أو من كل التابات (للملفّين) مع إجراءات كلٍّ منها في `actions`.
     * سقفٌ اختياري لأن mpdf يبني الشجرة كلها في الذاكرة.
     *
     * @return array{rows: Collection, total: int}
     */
    public static function acted(FeedbackFilterSet $filters, ?User $user, ?int $limit = null, array $onlyTabs = [], string $status = '', ?OpinionActionFilter $actions = null): array
    {
        $rows  = collect();
        $total = 0;

        foreach (FeedbackAccess::viewableOpinionTabs($user) as $tab) {
            // تابٌ بعينه (ما تفتحه الشاشة) أو كل التابات
            if ($onlyTabs !== [] && ! in_array($tab, $onlyTabs, true)) {
                continue;
            }

            $query  = self::actedQuery($filters, $user, $tab, $status, $actions);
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

        return ['rows' => self::withActions($rows, $actions), 'total' => $total];
    }

    /** يُلحق بكل صفٍّ إجراءاته الباقية (غير المحذوفة) الأقدم أولاً — استعلامٌ لكل نوع لا لكل صف. */
    public static function withActions(Collection $rows, ?OpinionActionFilter $actions = null): Collection
    {
        $byKey = [];

        foreach ($rows->groupBy('kind') as $kind => $group) {
            OpinionAction::with('user:id,name')
                ->where('kind', $kind)->whereIn('source_id', $group->pluck('id')->all())
                ->whereNull('deleted_at')
                ->when($actions?->isActive(), fn ($q) => $actions->apply($q, 'opinion_actions'))
                ->orderBy('id')->get()
                ->each(function (OpinionAction $action) use (&$byKey) {
                    $byKey[$action->kind.':'.$action->source_id][] = $action;
                });
        }

        return $rows->each(fn ($row) => $row->actions = collect($byKey[$row->kind.':'.$row->id] ?? []));
    }
}
