<?php

namespace App\Livewire\PortalTransactions;

use App\Models\PortalTransaction;
use App\Support\ArabicDigits;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * إضافة معاملة للبوابة أو تعديلها. الخانات نصٌّ حرّ يُلصق من ملف العميل كما هو،
 * وسطوره تظهر للمواطن بنفس الشكل.
 */
#[Layout('layouts.app')]
#[Title('معاملة')]
class Create extends Component
{
    public ?PortalTransaction $portalTransaction = null;

    public string $number = '';
    public string $name = '';
    public string $service = '';
    public string $documents = '';
    public string $notes = '';
    public string $branches = '';
    public bool $is_visible = true;

    public function mount(?PortalTransaction $portalTransaction = null): void
    {
        $this->guard();

        if ($portalTransaction?->exists) {
            $this->portalTransaction = $portalTransaction;
            $this->number     = $portalTransaction->displayNumber();
            $this->name       = $portalTransaction->name;
            $this->service    = (string) $portalTransaction->service;
            $this->documents  = $portalTransaction->documents;
            $this->notes      = (string) $portalTransaction->notes;
            $this->branches   = $portalTransaction->branches;
            $this->is_visible = $portalTransaction->is_visible ?? true;
        }
    }

    private function guard(): void
    {
        abort_unless(Auth::user()?->hasRole('super-admin'), 403);
    }

    public function save(): void
    {
        $this->guard();

        // الرقم يُكتب كما في الملف («٠٢» أو «02») — يُوحَّد قبل التحقق
        $this->number = trim(ArabicDigits::toLatin($this->number));

        $this->validate([
            'number'    => ['nullable', 'regex:/^\d{1,4}$/'],
            'name'      => ['required', 'string', 'max:255'],
            'service'   => ['nullable', 'string', 'max:2000'],
            'documents' => ['required', 'string', 'max:10000'],
            'notes'     => ['nullable', 'string', 'max:10000'],
            'branches'  => ['required', 'string', 'max:255'],
        ], [], [
            // ⚠️ أسماء الحقول هنا لا في validation.php: «name» و«notes» هناك عامّان لشاشاتٍ أخرى
            'number'    => __('home.pt_number'),
            'name'      => __('home.pt_name'),
            'service'   => __('home.pt_service'),
            'documents' => __('home.pt_documents'),
            'notes'     => __('home.pt_notes'),
            'branches'  => __('home.pt_branches_full'),
        ]);

        $data = [
            'number'     => $this->number === '' ? null : (int) $this->number,
            'name'       => trim($this->name),
            'service'    => trim($this->service) ?: null,
            'documents'  => trim($this->documents),
            'notes'      => trim($this->notes) ?: null,
            'branches'   => trim($this->branches),
            'is_visible' => $this->is_visible,
        ];

        if ($this->portalTransaction?->exists) {
            $this->portalTransaction->update($data);
        } else {
            PortalTransaction::create($data);
        }

        Flux::toast(
            variant: 'success',
            text: $this->portalTransaction?->exists ? __('home.pt_updated') : __('home.pt_created')
        );

        $this->redirect(route('portal-transactions.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.portal-transactions.create');
    }
}
