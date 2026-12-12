<?php

namespace App\Support\Notifications;

use App\Models\AppNotification;
use App\Support\FeedbackResults\OpinionsQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * تحويل صفوف `app_notifications` إلى سطور العرض (الجرس · الصفحة) — النص يُبنى من اللغة هنا لا يُخزَّن.
 *
 * التجميع **للجرس وحده**: «رأي جديد» غير المقروء (والمقروء) يُجمع بسطرٍ لكل تاب — عشرون رأياً في «المشكلات»
 * ليست عشرين سطراً — أما «أُعيد فتحه» و«متأخر» فكلٌّ بسطره (نادرٌ ومهم). صفحة «كل التنبيهات» بلا تجميع.
 *
 * السطر: `ids` (المعرّفات التي يُعلّمها الضغط مقروءة) · `type` · `dot` (لون النقطة) · `title` · `sub` ·
 * `at` (أحدث وقت) · `read` · `count`.
 */
final class NotificationPresenter
{
    /** لون نقطة كل نوع (فئات Tailwind حرفية — لا تُركَّب بالنص). */
    public const DOTS = [
        OpinionNotifications::NEW      => 'bg-amber-500',
        OpinionNotifications::REOPENED => 'bg-rose-500',
        OpinionNotifications::LATE     => 'bg-sky-500',
    ];

    /**
     * @param  Collection<int, AppNotification>  $rows  الأحدث أولاً
     * @return Collection<int, array<string, mixed>>
     */
    public static function grouped(Collection $rows): Collection
    {
        $out    = [];
        $groups = [];

        foreach ($rows as $n) {
            if ($n->type !== OpinionNotifications::NEW) {
                $out[] = self::line($n);

                continue;
            }

            $key = ($n->data['tab'] ?? '?').'|'.($n->isRead() ? 'r' : 'u');

            if (! isset($groups[$key])) {
                // أول عنصر في المجموعة هو الأحدث (الصفوف الأحدث أولاً) — فهو موضعها وبياناتها
                $groups[$key] = ['latest' => $n, 'ids' => []];
                $out[]        = ['group' => $key];
            }

            $groups[$key]['ids'][] = $n->id;
        }

        return collect($out)->map(fn ($l) => isset($l['group'])
            ? self::groupLine($groups[$l['group']]['latest'], $groups[$l['group']]['ids'], count($groups[$l['group']]['ids']))
            : $l)->values();
    }

    /** سطرٌ لتنبيهٍ واحد (صفحة «كل التنبيهات» وسطور الجرس غير المجمَّعة). */
    public static function line(AppNotification $n): array
    {
        $d   = $n->data ?? [];
        $tab = OpinionsQuery::tabLabel($d['tab'] ?? 'rating');
        $where = self::where($d);

        [$title, $sub] = match ($n->type) {
            OpinionNotifications::REOPENED => [
                __('home.nt_reopened', ['tab' => $tab]),
                isset($d['by']) ? __('home.nt_reopened_sub', ['by' => $d['by'], 'text' => $d['excerpt'] ?? '']) : $where,
            ],
            OpinionNotifications::LATE => [
                __('home.nt_late', ['days' => self::daysSince($d['opinion_at'] ?? null)]),
                collect([$tab, $where])->filter()->implode(' · '),
            ],
            default => [__('home.nt_new_one', ['tab' => $tab]), $where],
        };

        return self::make($n, [$n->id], 1, $title, $sub);
    }

    private static function groupLine(AppNotification $latest, array $ids, int $count): array
    {
        $tab = OpinionsQuery::tabLabel($latest->data['tab'] ?? 'rating');

        $title = trans_choice('home.nt_new_many', $count, ['count' => $count, 'tab' => $tab]);
        $sub   = self::where($latest->data ?? []);

        return self::make($latest, $ids, $count, $title, $count > 1 && $sub ? __('home.nt_latest', ['where' => $sub]) : $sub);
    }

    private static function make(AppNotification $n, array $ids, int $count, string $title, ?string $sub): array
    {
        return [
            'ids'   => $ids,
            'type'  => $n->type,
            'dot'   => self::DOTS[$n->type] ?? 'bg-zinc-400',
            'title' => $title,
            'sub'   => $sub ?: null,
            'at'    => $n->created_at,
            'read'  => $n->isRead(),
            'count' => $count,
        ];
    }

    private static function where(array $d): ?string
    {
        return collect([$d['office'] ?? null, $d['governorate'] ?? null])->filter()->implode(' · ') ?: null;
    }

    private static function daysSince(?string $at): int
    {
        return $at ? max(0, (int) CarbonImmutable::parse($at, config('app.timezone'))->diffInDays(now(), true)) : 0;
    }
}
