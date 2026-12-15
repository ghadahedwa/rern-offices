<?php

namespace App\Livewire\Contractors;

use App\Models\Governorate;
use App\Support\ContractorScope;
use App\Support\Contractors\RosterFile;
use App\Support\WorkingDays;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * «تحديث بيانات العاملين» — ملف المحافظة يُنزَّل معبّأً ويُرفع فيحلّ محلّ عامليها.
 *
 * ⚠️ **صلاحيتا الإنشاء والحذف معاً**: الرفع يحذف عاملي المحافظة كلهم ويسجّل غيرهم.
 * ⚠️ **المحافظة تُفحص على النطاق** في التنزيل والرفع والحفظ (القيمة تصل من العميل).
 * ⚠️ **الحفظ يُعيد قراءة الملف** ولا يعتمد على المعاينة المخزَّنة، ويرفض أي صفٍّ خاطئ.
 */
#[Layout('layouts.app')]
#[Title('تحديث بيانات العاملين')]
class Roster extends Component
{
    use WithFileUploads;

    public string $governorate = '';

    public $file = null;

    public string $startedOn = '';

    /** نتيجة القراءة للعرض. */
    public array $rows = [];

    public ?string $fileError = null;

    public bool $parsed = false;

    #[Locked]
    public array $currentIds = [];

    public bool $showDelete = false;

    public string $deletingLabel = '';

    public string $deletingWarning = '';

    public string $deletingPrompt = '';

    public function mount(): void
    {
        $this->guard();

        $this->startedOn = WorkingDays::today()->toDateString();
    }

    private function guard(): void
    {
        $user = Auth::user();

        abort_unless($user?->can('contractors.create') && $user->can('contractors.delete'), 403);
    }

    private function scopedGovernorate(): ?Governorate
    {
        if (! ctype_digit($this->governorate)) {
            return null;
        }

        $ids = ContractorScope::governorateIds();
        $id  = (int) $this->governorate;

        if ($ids !== null && ! in_array($id, $ids, true)) {
            return null;
        }

        return Governorate::find($id);
    }

    private function rosterFile(Governorate $governorate): RosterFile
    {
        return new RosterFile($governorate, ContractorScope::officeOptions($governorate->id));
    }

    public function updatedGovernorate(): void
    {
        $this->resetPreview();
        $this->reset('file');
        $this->resetValidation();
    }

    private function resetPreview(): void
    {
        $this->reset('rows', 'fileError', 'parsed', 'currentIds', 'showDelete', 'deletingLabel', 'deletingWarning');
    }

    public function download()
    {
        $this->guard();

        $governorate = $this->scopedGovernorate();

        if (! $governorate) {
            $this->addError('governorate', __('home.ct_import_pick_governorate'));

            return null;
        }

        $file = $this->rosterFile($governorate);
        $path = tempnam(sys_get_temp_dir(), 'ct_roster_').'.xlsx';

        $file->saveTo($path);

        return response()->download($path, $file->filename())->deleteFileAfterSend();
    }

    public function updatedFile(): void
    {
        $this->guard();
        $this->resetPreview();

        $this->validate(['file' => ['required', 'file', 'mimes:xlsx', 'max:10240']]);

        $governorate = $this->scopedGovernorate();

        if (! $governorate) {
            $this->addError('governorate', __('home.ct_import_pick_governorate'));

            return;
        }

        $result = $this->rosterFile($governorate)->parse($this->file->getRealPath());

        $this->fileError  = $result['error'];
        $this->rows       = $result['rows'];
        $this->currentIds = $result['current'];
        $this->parsed     = true;
    }

    /** @return array{current:int, file:int, errors:int, attendance:int} */
    public function counts(): array
    {
        return [
            'current'    => count($this->currentIds),
            'file'       => count($this->rows),
            'errors'     => collect($this->rows)->filter(fn ($r) => $r['errors'] !== [])->count(),
            'attendance' => RosterFile::attendanceCount($this->currentIds),
        ];
    }

    /** المقرات: الحاليون · في الملف — مرتَّبةً بالأكبر فرقاً. */
    public function officeSummary(): array
    {
        if (! $this->parsed || $this->fileError) {
            return [];
        }

        $governorate = $this->scopedGovernorate();

        if (! $governorate) {
            return [];
        }

        $summary = [];

        foreach ($this->rosterFile($governorate)->currentContractors() as $c) {
            $summary[$c->roster_office] ??= ['office' => $c->roster_office, 'current' => 0, 'file' => 0];
            $summary[$c->roster_office]['current']++;
        }

        foreach ($this->rows as $row) {
            $key = $row['office'] !== '' ? $row['office'] : '—';
            $summary[$key] ??= ['office' => $key, 'current' => 0, 'file' => 0];
            $summary[$key]['file']++;
        }

        return collect($summary)
            ->sortBy([fn ($a, $b) => abs($b['file'] - $b['current']) <=> abs($a['file'] - $a['current']), ['office', 'asc']])
            ->values()
            ->all();
    }

    public function canReplace(): bool
    {
        $counts = $this->counts();

        return $this->parsed && ! $this->fileError && $counts['file'] > 0 && $counts['errors'] === 0;
    }

    public function confirmReplace(): void
    {
        $this->guard();

        $governorate = $this->scopedGovernorate();

        if (! $governorate || ! $this->canReplace()) {
            return;
        }

        $this->validate(['startedOn' => ['required', 'date']]);

        $counts = $this->counts();

        $this->deletingPrompt  = __('home.ct_roster_confirm_prompt');
        $this->deletingLabel   = $governorate->name;
        $this->deletingWarning = __('home.ct_roster_confirm_warning', ['deleted' => $counts['current'], 'created' => $counts['file']])
            .($counts['attendance'] > 0 ? ' '.__('home.ct_roster_attendance_warning', ['count' => $counts['attendance']]) : '');
        $this->showDelete = true;
    }

    /** يُنادى من نافذة التأكيد المشتركة. */
    public function deleteRow(): void
    {
        $this->guard();

        if (! $this->showDelete) {
            return;
        }

        $this->showDelete = false;

        $governorate = $this->scopedGovernorate();

        if (! $governorate || ! $this->file) {
            return;
        }

        $this->validate(['startedOn' => ['required', 'date']]);

        // ⚠️ القراءة من جديد — المعاينة في حالة المكوّن ليست مرجعاً للحفظ
        $file   = $this->rosterFile($governorate);
        $result = $file->parse($this->file->getRealPath());

        $bad = $result['error'] !== null
            || $result['rows'] === []
            || collect($result['rows'])->contains(fn ($r) => $r['errors'] !== []);

        if ($bad) {
            $this->fileError  = $result['error'];
            $this->rows       = $result['rows'];
            $this->currentIds = $result['current'];
            Flux::toast(variant: 'danger', text: __('home.ct_roster_changed'));

            return;
        }

        $done = $file->replace($result['rows'], $this->startedOn);

        activity('contractors')
            ->causedBy(Auth::user())
            ->event('roster_replace')
            ->withProperties(['governorate' => $governorate->name] + $done)
            ->log('roster_replace');

        Flux::toast(variant: 'success', text: __('home.ct_roster_done', ['name' => $governorate->name, 'created' => $done['created'], 'deleted' => $done['deleted']]));

        $this->resetPreview();
        $this->reset('file');
    }

    public function render()
    {
        return view('livewire.contractors.roster', [
            'governorates' => ContractorScope::governorateOptions(),
            'counts'       => $this->counts(),
            'offices'      => $this->officeSummary(),
            'errorRows'    => collect($this->rows)->filter(fn ($r) => $r['errors'] !== [])->values(),
        ]);
    }
}
