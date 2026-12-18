<?php

namespace App\Livewire\Offices;

use App\Models\FieldVisit;
use App\Models\Office;
use App\Models\OfficeNeed;
use App\Support\OfficeScope;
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

        // المقر المحذوف: للسوبر أدمن وحده (404 لغيره — لا يُكشف وجوده)، قراءةً فقط وبلا تسجيل عرض
        abort_if($office->trashed() && ! $user?->hasRole('super-admin'), 404);

        // المقر في محافظات المستخدم — قبل تسجيل العرض، فلا يُسجَّل عرضٌ مرفوض
        abort_unless(OfficeScope::allows($user, $office), 403);

        $this->canEdit = ! $office->trashed() && ($user?->hasRole('super-admin') || $user?->can('offices.edit'));

        if (! $office->trashed()) {
            activity()
                ->performedOn($office)
                ->causedBy($user)
                ->event('viewed')
                ->log('عرض مقر');
        }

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

    /** التابات: مفتاحها => عنوانها. تقريرا الزيارة صفحتان مستقلتان بزرّين في الرأس، والزيارة الميدانية تابٌ رابع والاحتياجات خامس. */
    public function tabs(): array
    {
        return [
            'basic'    => __('home.step_1_label'),
            'services' => __('home.step_2_label'),
            'media'    => __('home.step_4_label'),
            'field-visit' => __('home.fv_tab'),
            'office-needs' => __('home.nd_tab'),
        ];
    }

    public bool $showDelete = false;
    public string $deletingLabel = '';

    /** ⚠️ الإجراءان للسوبر أدمن وللمحذوف وحده — الاستدعاء يصل من المتصفح بلا زرّ */
    protected function trashedOffice(): Office
    {
        abort_unless(auth()->user()?->hasRole('super-admin') && $this->office->trashed(), 403);

        return $this->office;
    }

    public function restoreOffice()
    {
        if ($conflict = $this->trashedOffice()->restoreUnlessConflict()) {
            \Flux\Flux::toast(variant: 'danger', text: __('home.office_trash_conflict', ['name' => $conflict->name]));
            return;
        }

        \Flux\Flux::toast(variant: 'success', text: __('home.office_trash_restored'));

        return $this->redirectRoute('offices.show', $this->office->id, navigate: true);
    }

    public function askForceDelete(): void
    {
        $this->deletingLabel = $this->trashedOffice()->name;
        $this->showDelete    = true;
    }

    /** اسمه `deleteRow` كمودال الحذف المشترك */
    public function deleteRow()
    {
        if (! $this->showDelete) {
            return;
        }
        $this->trashedOffice()->forceDelete();
        \Flux\Flux::toast(variant: 'success', text: __('home.office_trash_forced'));

        return $this->redirectRoute('offices.trash', navigate: true);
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
            // الزيارة الواحدة للمقر تُقرأ حين يُفتح تابها وحده
            'fieldVisit'   => $this->activeTab === 'field-visit'
                ? FieldVisit::where('office_id', $this->office->id)->with('updatedBy:id,name')->first()
                : null,
            'canEditVisit' => ! $this->office->trashed() && FieldVisit::canEditFor(auth()->user(), $this->office),
            // استبيان الاحتياجات الواحد للمقر — كالزيارة، يُقرأ حين يُفتح تابه وحده
            'officeNeed'   => $this->activeTab === 'office-needs'
                ? OfficeNeed::where('office_id', $this->office->id)->with('updatedBy:id,name')->first()
                : null,
            'canEditNeed'  => ! $this->office->trashed() && OfficeNeed::canEditFor(auth()->user(), $this->office),
            'isTrashed'    => $this->office->trashed(),
        ]);
    }
}
