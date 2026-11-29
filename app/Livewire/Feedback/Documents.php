<?php

namespace App\Livewire\Feedback;

use App\Models\PortalTransaction;
use App\Support\ArabicText;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * «المستندات المطلوبة» — صفحة قراءة عامة: يختار المواطن المعاملة فتظهر مستنداتها
 * و«خلي بالك» والفروع. البيانات من شاشة «المستندات المطلوبة للمعاملات» في إدارة النظام.
 *
 * بلا هوية ولا حماية ولا حفظ — لا يُكتب شيء. المعاملة في الرابط (`?t=`) فتُشارَك.
 */
#[Layout('components.layouts.feedback')]
class Documents extends Component
{
    #[Url(as: 't', except: '')]
    public string $transactionId = '';

    public string $search = '';

    /** المختارة — ⚠️ من الظاهرة وحدها: المسودّة المخفية لا تُفتح برقمها من الرابط. */
    #[Computed]
    public function chosen(): ?PortalTransaction
    {
        return ctype_digit($this->transactionId)
            ? PortalTransaction::visible()->find((int) $this->transactionId)
            : null;
    }

    /** خيارات المنسدلة — البحث في السيرفر بـArabicText، والمختارة تبقى ولو لم تطابق. */
    #[Computed]
    public function transactions(): Collection
    {
        $term = ArabicText::normalize($this->search);

        return PortalTransaction::visible()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw(ArabicText::sqlNormalize('name').' LIKE ?', ['%'.$term.'%'])
                ->when($this->chosen, fn ($c) => $c->orWhere('id', $this->chosen->id))))
            ->ordered()
            ->get(['id', 'number', 'name']);
    }

    public function choose(int $id): void
    {
        $this->transactionId = (string) $id;
        $this->search = '';
        unset($this->chosen, $this->transactions);
    }

    public function render()
    {
        return view('livewire.feedback.documents', [
            'hasAny' => PortalTransaction::visible()->exists(),
        ])->title('المستندات المطلوبة');
    }
}
