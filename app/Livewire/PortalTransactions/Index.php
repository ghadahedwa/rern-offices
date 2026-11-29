<?php

namespace App\Livewire\PortalTransactions;

use App\Models\PortalTransaction;
use App\Support\ArabicText;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * معاملات البوابة — ما يظهر للمواطن في «المستندات المطلوبة». **للسوبر أدمن وحده**
 * (نمط العطلات الرسمية): خطأٌ هنا يقرؤه المواطنون في الجمهورية كلها.
 */
#[Layout('layouts.app')]
#[Title('المستندات المطلوبة للمعاملات')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public bool $showDelete = false;
    public ?int $deletingId = null;
    public string $deletingLabel = '';
    public string $deletingWarning = '';

    public function mount(): void
    {
        $this->guard();
    }

    /** الحارس في كل إجراء لا في `mount` وحدها — النداء يصل في طلب مستقل. */
    private function guard(): void
    {
        abort_unless(Auth::user()?->hasRole('super-admin'), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function askDelete(int $id): void
    {
        $this->guard();

        $transaction = PortalTransaction::findOrFail($id);

        $this->deletingId      = $transaction->id;
        $this->deletingLabel   = $transaction->name;
        $this->deletingWarning = __('home.pt_delete_warning');
        $this->showDelete      = true;
    }

    public function deleteRow(): void
    {
        $this->guard();

        // ⚠️ لا يُنفَّذ إجراءٌ لم يُطلب تأكيده — النداء يصل بلا مودال
        if (! $this->showDelete || ! $this->deletingId) {
            return;
        }

        PortalTransaction::findOrFail($this->deletingId)->delete();

        $this->reset('deletingId', 'deletingLabel', 'deletingWarning', 'showDelete');
        Flux::toast(variant: 'success', text: __('home.pt_deleted'));
    }

    public function render()
    {
        $transactions = PortalTransaction::query()
            ->when($this->search, fn ($q) => $q->whereRaw(
                ArabicText::sqlNormalize('name').' LIKE ?',
                ['%'.ArabicText::normalize($this->search).'%']
            ))
            ->ordered()
            ->paginate(25);

        return view('livewire.portal-transactions.index', [
            'transactions' => $transactions,
            'total'        => PortalTransaction::count(),
            'visible'      => PortalTransaction::visible()->count(),
        ]);
    }
}
