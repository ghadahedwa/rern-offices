<?php

namespace App\Livewire\Offices;

use App\Models\Office;
use App\Support\ArabicText;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * المقرات المحذوفة — **للسوبر أدمن وحده** (الراوت و`guard()` في كل إجراء).
 * الحذف ناعم: المقر يحمل تقييماته وزياراته، والقرار النهائي هنا (استرجاع أو حذف نهائي).
 */
#[Layout('layouts.app')]
class Trash extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public bool $showDelete = false;
    public ?int $deletingId = null;
    public string $deletingLabel = '';

    public function mount(): void
    {
        $this->guard();
    }

    protected function guard(): void
    {
        abort_unless(auth()->user()?->hasRole('super-admin'), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    /** المعرّف يصل من المتصفح فيُقرأ من المحذوفين وحدهم */
    protected function trashed(int $id): Office
    {
        return Office::onlyTrashed()->findOrFail($id);
    }

    public function restore(int $id): void
    {
        $this->guard();
        $office = $this->trashed($id);

        // ⚠️ الاسم والمحافظة معاً — اسمٌ مكرَّر في محافظة أخرى لا يمنع
        if ($conflict = $office->restoreUnlessConflict()) {
            Flux::toast(variant: 'danger', text: __('home.office_trash_conflict', ['name' => $conflict->name]));
            return;
        }

        Flux::toast(variant: 'success', text: __('home.office_trash_restored'));
    }

    public function askForceDelete(int $id): void
    {
        $this->guard();
        $office = $this->trashed($id);
        $this->deletingId    = $office->id;
        $this->deletingLabel = $office->name;
        $this->showDelete    = true;
    }

    /** الحذف النهائي (يمحو الوسائط) — اسم `deleteRow` كمودال الحذف المشترك */
    public function deleteRow(): void
    {
        $this->guard();
        if (! $this->deletingId || ! $this->showDelete) {
            return;
        }
        $this->trashed($this->deletingId)->forceDelete();
        $this->reset('deletingId', 'deletingLabel', 'showDelete');
        Flux::toast(variant: 'success', text: __('home.office_trash_forced'));
    }

    /** حجم وسائط المقر بالميجابايت — ليُبنى قرار الحذف النهائي على رقم */
    protected function mediaMegabytes(Office $office): float
    {
        $bytes = 0;
        foreach ($office->media as $m) {
            try {
                $bytes += Storage::disk('public')->size($m->path);
            } catch (\Throwable) {
            }
        }
        return round($bytes / 1048576, 1);
    }

    public function render()
    {
        $this->guard();

        $offices = Office::onlyTrashed()
            ->with(['governorate:id,name', 'deletedBy:id,name', 'media:id,office_id,path'])
            ->when($this->search !== '', fn ($q) => $q->whereRaw(
                ArabicText::sqlNormalize('name').' LIKE ?',
                ['%'.ArabicText::normalize($this->search).'%']
            ))
            ->orderByDesc('deleted_at')
            ->paginate(15);

        $sizes = $offices->getCollection()->mapWithKeys(fn (Office $o) => [$o->id => $this->mediaMegabytes($o)]);

        return view('livewire.offices.trash', ['offices' => $offices, 'sizes' => $sizes]);
    }
}
