<?php

namespace App\Livewire\Offices;

use App\Models\FieldVisit;
use App\Support\OfficesPortal;
use App\Support\OfficesPortalLink;
use Flux\Flux;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * كارت «رابط بوابة المقرات» — فوق شاشتي البحث الميداني واحتياجات المقرات (سوبر أدمن وحده).
 * البوابة: نسخ · QR · إيقاف/تشغيل · تغيير. وتحتها سطرٌ لكل استبيان بإيقاف/تشغيل **لينكه الأصلي** —
 * فإيقافه يقفل لينكه ويُخفي كارته من البوابة معاً. ويُبلّغ الشاشة بالتغيير (`survey-links-changed`)
 * فيتحدّث كارت لينكها، ويسمع منها الحدث نفسه.
 */
class OfficesPortalCard extends Component
{
    public bool $confirmRegenerate = false;

    private function guard(): void
    {
        abort_unless(FieldVisit::canManageLink(auth()->user()), 403);
    }

    public function mount(): void
    {
        $this->guard();
    }

    #[On('survey-links-changed')]
    public function refreshLinks(): void
    {
    }

    public function togglePortal(): void
    {
        $this->guard();
        OfficesPortalLink::setActive(! OfficesPortalLink::isActive(), auth()->user());
        Flux::toast(OfficesPortalLink::isActive() ? __('home.op_portal_opened') : __('home.op_portal_stopped'));
    }

    public function regeneratePortal(): void
    {
        $this->guard();
        if (! $this->confirmRegenerate) {
            return;
        }

        OfficesPortalLink::regenerate(auth()->user());
        $this->confirmRegenerate = false;
        Flux::toast(__('home.fv_link_regenerated'));
    }

    public function downloadQr()
    {
        $this->guard();
        $svg = OfficesPortalLink::qrSvg(OfficesPortalLink::url(auth()->user()), 600);

        return response()->streamDownload(fn () => print($svg), 'offices-portal-qr.svg', ['Content-Type' => 'image/svg+xml']);
    }

    /** إيقاف لينك استبيانٍ أو تشغيله — المفتاح بقائمةٍ بيضاء */
    public function toggleSurvey(string $key): void
    {
        $this->guard();
        $link = OfficesPortal::SURVEYS[$key] ?? null;
        abort_unless($link !== null, 404);

        $link::setActive(! $link::isActive(), auth()->user());
        Flux::toast($link::isActive() ? __('home.fv_link_opened') : __('home.fv_link_stopped'));
        $this->dispatch('survey-links-changed');
    }

    public function render()
    {
        return view('livewire.offices.portal-card', [
            'url'     => OfficesPortalLink::url(auth()->user()),
            'active'  => OfficesPortalLink::isActive(),
            'surveys' => collect(OfficesPortal::SURVEYS)->map(fn ($link) => $link::isActive()),
        ]);
    }
}
