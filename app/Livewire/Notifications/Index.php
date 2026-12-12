<?php

namespace App\Livewire\Notifications;

use App\Models\AppNotification;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\Notifications\NotificationPresenter;
use App\Support\Notifications\Notifier;
use App\Support\Notifications\OpinionNotifications;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * «كل التنبيهات» — قائمة المستخدم كاملةً بلا تجميع، بفلتري المقروء والنوع.
 *
 * الفلاتر في الرابط بقوائم بيضاء (القيمة التالفة تُهمَل فتسقط إلى «الكل»)، والقراءة لتنبيهات
 * المستخدم وحده.
 */
#[Layout('layouts.app')]
#[Title('التنبيهات')]
class Index extends Component
{
    use WithPagination;

    public const PER_PAGE = 20;

    public const TYPES = [OpinionNotifications::NEW, OpinionNotifications::REOPENED, OpinionNotifications::LATE];

    #[Url(as: 'read', except: 'all')]
    public string $read = 'all';

    #[Url(as: 'type', except: '')]
    public string $type = '';

    public function mount(): void
    {
        abort_unless(FeedbackAccess::canReceiveNotifications(Auth::user()), 403);
    }

    public function updatedRead(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function setRead(string $read): void
    {
        $this->read = $read === 'unread' ? 'unread' : 'all';
        $this->resetPage();
    }

    public function setType(string $type): void
    {
        $this->type = in_array($type, self::TYPES, true) ? $type : '';
        $this->resetPage();
    }

    public function open(int $id): void
    {
        $url = Notifier::open(Auth::user(), [$id]);

        if ($url) {
            $this->redirect($url, navigate: true);
        }
    }

    public function markAll(): void
    {
        Notifier::markAllRead(Auth::user());
    }

    public function render()
    {
        $user = Auth::user();

        $page = AppNotification::where('user_id', $user->id)
            ->when($this->read === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when(in_array($this->type, self::TYPES, true), fn ($q) => $q->where('type', $this->type))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return view('livewire.notifications.index', [
            'page'   => $page,
            'lines'  => $page->getCollection()->map(fn (AppNotification $n) => ['id' => $n->id] + NotificationPresenter::line($n)),
            'unread' => Notifier::unreadCount($user),
        ]);
    }
}
