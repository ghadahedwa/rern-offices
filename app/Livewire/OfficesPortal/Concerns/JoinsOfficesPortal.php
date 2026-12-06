<?php

namespace App\Livewire\OfficesPortal\Concerns;

use App\Support\OfficesPortal;

/**
 * الاستبيان داخل بوابة المقرات (FieldVisit\Form · OfficeNeeds\Form): يبدأ بالاسم والمقر المنقولين من
 * الاستبيان الآخر، وبعد الإرسال زرٌّ إليه ورابط رجوعٍ للبوابة — لمن دخل منها وحده.
 * المكوّن يوفّر `portalSurvey()` و`portalOther()` (مفتاحاه في OfficesPortal::SURVEYS)،
 * وخصائص `name` و`governorate_id` و`office_id` و`updatedOfficeId()` الذي يحمّل بيانات المقر.
 */
trait JoinsOfficesPortal
{
    abstract protected function portalSurvey(): string;

    abstract protected function portalOther(): string;

    /** يُستدعى في mount — لا يعمل إلا مع `?resume=1` ونقلٍ لهذا الاستبيان بعينه */
    protected function resumeFromPortal(): void
    {
        if (! request()->boolean('resume')) {
            return;
        }

        $carry = OfficesPortal::pullCarry($this->portalSurvey());
        if (! $carry) {
            return;
        }

        $this->name = $carry['name'];
        $this->governorate_id = $carry['office']->governorate_id;
        $this->office_id = $carry['office']->id;
        $this->updatedOfficeId();
    }

    public function canContinueToOther(): bool
    {
        return $this->office_id && OfficesPortal::canCarryTo($this->portalOther());
    }

    public function continueToOther(): void
    {
        $url = $this->office_id ? OfficesPortal::carry($this->portalOther(), trim($this->name), (int) $this->office_id) : null;

        if ($url) {
            $this->redirect($url);
        }
    }

    public function portalUrl(): ?string
    {
        return OfficesPortal::url();
    }
}
