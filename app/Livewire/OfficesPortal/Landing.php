<?php

namespace App\Livewire\OfficesPortal;

use App\Support\OfficesPortal;
use App\Support\OfficesPortalLink;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * بوابة المقرات — صفحة كروتٍ عامة برابطٍ سرّي (OfficesPortalLink): كارتٌ لكل استبيانٍ مفتوح.
 * دخولها وهي مفتوحة يكتب رمزها في الـsession فيظهر في الاستبيانين زرّ الانتقال ورابط الرجوع.
 */
#[Layout('components.layouts.feedback')]
class Landing extends Component
{
    #[Locked]
    public string $token = '';

    public function mount(string $token): void
    {
        abort_unless(OfficesPortalLink::accepts($token), 404);

        $this->token = $token;

        if (OfficesPortalLink::isActive()) {
            OfficesPortal::enter($token);
        }
    }

    public function render()
    {
        $open = OfficesPortalLink::accepts($this->token) && OfficesPortalLink::isActive();

        return view('livewire.offices-portal.landing', [
            'open'    => $open,
            'surveys' => $open ? collect(OfficesPortal::openSurveys())->mapWithKeys(fn ($key) => [$key => OfficesPortal::surveyUrl($key)]) : collect(),
            // الاستبيانات المبنية المعلَّمة «يظهر في بوابة المقرات» — بعد الكارتين الثابتين
            'built'   => $open ? OfficesPortal::builtSurveys() : collect(),
        ])
            ->layoutData(['brandUrl' => route(OfficesPortalLink::ROUTE, $this->token)])
            ->title(__('home.op_title'));
    }
}
