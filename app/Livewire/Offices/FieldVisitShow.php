<?php

namespace App\Livewire\Offices;

use App\Models\FieldVisit;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * عرض زيارة ميدانية واحدة — للقراءة وحدها، بترتيب كروت تقرير الزيارة
 * (الزيارة · حالة المقر · العمل والخدمة · قوة المكتب · الملاحظات).
 */
#[Layout('layouts.app')]
#[Title('زيارة ميدانية')]
class FieldVisitShow extends Component
{
    public FieldVisit $fieldVisit;

    public function mount(FieldVisit $fieldVisit): void
    {
        $user = auth()->user();
        abort_unless(FieldVisit::canView($user), 403);
        // الرقم في الرابط — زيارة مقرٍّ خارج النطاق لا تُفتح برقمها
        abort_unless($fieldVisit->inScopeOf($user), 403);

        $this->fieldVisit = $fieldVisit->load(['office.officeType', 'governorate']);
    }

    public function render()
    {
        return view('livewire.offices.field-visits.show', ['visit' => $this->fieldVisit]);
    }
}
