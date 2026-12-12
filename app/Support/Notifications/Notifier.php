<?php

namespace App\Support\Notifications;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * مركز التنبيهات — المصدر الواحد (المرحلة ١). عامٌّ لا يعرف موديولاً بعينه:
 * كل موديول **يحدّد مستلميه** (صلاحية + نطاق) ثم يستدعي send، والباقي هنا.
 *
 *  - **المكتوم لا يُنشأ له تنبيه** (مفتاح الكتم الشخصي) ولا يرى ما فاته عند رجوعه.
 *  - **المقروء خاص بالمستخدم**: تعليمه عند صاحبه لا يمسّ زملاءه.
 *  - **`resolve($subjectKey)` يُغلق تنبيهات الموضوع عند الجميع** (يُعلّمها مقروءة) حين يُتصرَّف فيه.
 *  - **لا تكرار**: تنبيهٌ غير مقروء لنفس (المستخدم · الموضوع) لا يُنشأ ثانيةً.
 */
final class Notifier
{
    /**
     * ينشئ تنبيهاً لمستخدم. يُرجع null إن كان مكتوماً، ويُرجع القائم إن وُجد غير مقروء بالموضوع نفسه.
     *
     * @param  array<string, mixed>  $data  ما يلزم لعرضه (النص يُبنى من اللغة عند العرض لا يُخزَّن)
     */
    public static function send(User $to, string $type, array $data = [], ?string $url = null, ?string $subjectKey = null): ?AppNotification
    {
        if ($to->notifications_muted) {
            return null;
        }

        if ($subjectKey !== null) {
            $existing = AppNotification::where('user_id', $to->id)->where('subject_key', $subjectKey)
                ->whereNull('read_at')->first();

            if ($existing) {
                return $existing;
            }
        }

        return AppNotification::create([
            'user_id'     => $to->id,
            'type'        => $type,
            'subject_key' => $subjectKey,
            'data'        => $data,
            'url'         => $url,
        ]);
    }

    /** غير المقروء عند المستخدم. */
    public static function unreadCount(User $user): int
    {
        return AppNotification::where('user_id', $user->id)->whereNull('read_at')->count();
    }

    /** أحدث التنبيهات (الأحدث أولاً)، لغير المقروء وحده أو للكل. */
    public static function recent(User $user, bool $unreadOnly = false, int $limit = 10): Collection
    {
        return AppNotification::where('user_id', $user->id)
            ->when($unreadOnly, fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('id')->limit($limit)->get();
    }

    /** يعلّم تنبيهاً مقروءاً عند صاحبه وحده (المعرّف من المتصفح فيُقصر على مستخدمه). */
    public static function markRead(User $user, int $id): void
    {
        AppNotification::where('user_id', $user->id)->whereKey($id)->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    /**
     * يعلّم تنبيهات (سطرٍ مجمَّع أو مفرد) مقروءةً عند صاحبها ويُرجع رابط أولها لينتقل إليه.
     * المعرّفات من المتصفح: غير الرقمي يُهمَل، وغير الخاص بالمستخدم لا يُمسّ ولا يُعطي رابطاً.
     *
     * @param  array<int, mixed>  $ids
     */
    public static function open(User $user, array $ids): ?string
    {
        $ids = collect($ids)->filter(fn ($i) => is_int($i) || (is_string($i) && ctype_digit($i)))->map(fn ($i) => (int) $i)->values();

        if ($ids->isEmpty()) {
            return null;
        }

        $mine = AppNotification::where('user_id', $user->id)->whereIn('id', $ids)->get(['id', 'url']);

        AppNotification::whereIn('id', $mine->pluck('id'))->whereNull('read_at')->update(['read_at' => now()]);

        return $mine->first()?->url;
    }
    public static function markAllRead(User $user): void
    {
        AppNotification::where('user_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /**
     * يغلق تنبيهات موضوعٍ (أو عدة مواضيع) عند **كل** المستلمين — حين يُتصرَّف فيه فلا يبقى غير مقروء
     * عند من لم يفتحه.
     *
     * @param  string|array<int, string>  $subjectKeys
     */
    public static function resolve(string|array $subjectKeys): void
    {
        AppNotification::whereIn('subject_key', (array) $subjectKeys)->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public static function setMuted(User $user, bool $muted): void
    {
        $user->forceFill(['notifications_muted' => $muted])->save();
    }
}
