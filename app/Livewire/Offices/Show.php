<?php

namespace App\Livewire\Offices;

use App\Models\FieldVisit;
use App\Models\Office;
use App\Support\OfficeScope;
use App\Support\OfficeVisitReports;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('تفاصيل المقر')]
class Show extends Component
{
    public Office $office;
    // في الرابط: صفحة تعديل الزيارة الميدانية ترجع إلى تابها
    #[Url(as: 'tab', except: 'basic')]
    public string $activeTab = 'basic';
    public bool $canEdit = false;

    public function mount(Office $office): void
    {
        $user = auth()->user();
        abort_unless(
            $user?->hasRole('super-admin') || $user?->can('offices.view') || $user?->can('offices.edit'),
            403
        );

        // المقر في محافظات المستخدم — قبل تسجيل العرض، فلا يُسجَّل عرضٌ مرفوض
        abort_unless(OfficeScope::allows($user, $office), 403);

        $this->canEdit = $user?->hasRole('super-admin') || $user?->can('offices.edit');

        activity()
            ->performedOn($office)
            ->causedBy($user)
            ->event('viewed')
            ->log('عرض مقر');

        $this->office = $office->load([
            'governorate',
            'officeType',
            'locationDescription',
            'workSystem',
            'workingHour',
            'connectionType',
            'contractualStatus',
            'MicrofilmOption',
            'DisabilitieAccess',
            'FireSafety',
            'DocumentPhotocopyingService',
            'BuffetService',
            'CleanlinessContract',
            'brokenDevices.deviceType',
            'media',
        ]);
    }

    /** التابات: مفتاحها => عنوانها. تقريرا الزيارة صفحتان مستقلتان بزرّين في الرأس، والزيارة الميدانية تابٌ رابع. */
    public function tabs(): array
    {
        return [
            'basic'    => __('home.step_1_label'),
            'services' => __('home.step_2_label'),
            'media'    => __('home.step_4_label'),
            'field-visit' => __('home.fv_tab'),
        ];
    }

    public function render()
    {
        // التاب يُضبط من المتصفح (`$set`) — قيمة مجهولة تُردّ للأولى
        $tabs = $this->tabs();
        if (! array_key_exists($this->activeTab, $tabs)) {
            $this->activeTab = 'basic';
        }

        return view('livewire.offices.show', [
            'tabs'    => $tabs,
            // زرّ لكل تقريرٍ يملك المستخدم عرضه — الصفحة نفسها تحرس نفسها
            'reports' => OfficeVisitReports::viewable(auth()->user()),
            // الزيارة الواحدة للمقر تُقرأ حين يُفتح تابها وحده
            'fieldVisit'   => $this->activeTab === 'field-visit'
                ? FieldVisit::where('office_id', $this->office->id)->with('updatedBy:id,name')->first()
                : null,
            'canEditVisit' => FieldVisit::canEditFor(auth()->user(), $this->office),
        ]);
    }
}
