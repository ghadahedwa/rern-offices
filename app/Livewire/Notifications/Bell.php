<?php

namespace App\Livewire\Notifications;

use App\Http\Controllers\PushSubscriptionController;
use App\Support\Notifications\NotificationPresenter;
use App\Support\Notifications\PushSender;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * 🔔 جرس التنبيهات في الشريط الذهبي — قائمةٌ بآخر التنبيهات بتبويبين (غير المقروءة · الكل).
 *
 * ⚠️ `wire:poll.120s`: الرقم يتحدّث كل دقيقتين وعند فتح أي صفحة (الشريط ليس داخل @persist) — لا لحظياً.
 * التنبيهات تُجمَّع هنا (NotificationPresenter::grouped): سطرٌ لكل تاب لـ«رأي جديد».
 * الحارس عند الرسم في الـlayout (الصلاحية + Route::has + Schema::hasTable)، وكل إجراءٍ يعمل على
 * تنبيهات المستخدم وحده (Notifier).
 */
class Bell extends Component
{
    public const LIMIT = 10;

    public string $tab = 'unread';

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'all' ? 'all' : 'unread';
    }

    /** ضغطٌ على سطر: يعلّم ما فيه مقروءاً ويفتح رابطه. */
    public function open(string $ids): void
    {
        $url = Notifier::open(Auth::user(), explode(',', $ids));

        if ($url) {
            $this->redirect($url, navigate: true);
        }
    }

    public function markAll(): void
    {
        Notifier::markAllRead(Auth::user());
    }

    public function toggleMute(): void
    {
        $user = Auth::user();

        Notifier::setMuted($user, ! $user->notifications_muted);
    }

    public function render()
    {
        $user = Auth::user();

        // الأحدث ٦٠ تنبيهاً تكفي لعشرة سطور مجمَّعة، فلا تحميل لكل التاريخ
        $rows = Notifier::recent($user, $this->tab === 'unread', 60);

        return view('livewire.notifications.bell', [
            'unread' => Notifier::unreadCount($user),
            'lines'  => NotificationPresenter::grouped($rows)->take(self::LIMIT),
            'muted'  => (bool) $user->notifications_muted,
            // إشعارات الموبايل: المفتاح العام للمتصفح (null = الميزة مطفأة فلا يظهر الزرّ)، وهل تعرف الجلسة هذا الجهاز
            'pushKey'        => PushSender::enabled() ? (string) config('webpush.public_key') : null,
            'pushRegistered' => session()->has(PushSubscriptionController::SESSION_KEY),
        ]);
    }
}
