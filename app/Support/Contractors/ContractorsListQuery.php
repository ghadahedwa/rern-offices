<?php

namespace App\Support\Contractors;

use App\Models\Contractor;
use App\Support\ArabicText;
use App\Support\ContractorScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * فلاتر شاشة العاملين بالتعاقد — المصدر الواحد للشاشة (`Contractors\Index`)
 * وبيانها المطبوع (`ContractorsListPdfController`).
 *
 * ⚠️ الملف يخرج من الاستعلام نفسه: بيانٌ بأرقامٍ تخالف الشاشة أسوأ من غيابه.
 *    والقيم تصل من الرابط فتُفحص هنا (`ctype_digit` · قائمة بيضاء للحالة).
 */
class ContractorsListQuery
{
    public const STATUSES = ['in_service', 'ended', 'all'];

    public function __construct(
        public string $search = '',
        public ?int $governorateId = null,
        public ?int $officeId = null,
        public ?int $typeId = null,
        /** @var int[] الفارغة = كل الصفات */
        public array $professionIds = [],
        public string $status = 'in_service',
    ) {
        if (! in_array($this->status, self::STATUSES, true)) {
            $this->status = 'in_service';
        }
    }

    /** من قيم الرابط/الخصائص كما هي (نصوص) — التالف يُهمَل. */
    public static function fromInput(array $input): self
    {
        $id = fn ($v) => is_string($v) && ctype_digit($v) ? (int) $v : null;
        $str = fn ($v) => is_string($v) ? trim($v) : '';

        return new self(
            search: $str($input['q'] ?? ''),
            governorateId: $id($input['gov'] ?? null),
            officeId: $id($input['office'] ?? null),
            typeId: $id($input['type'] ?? null),
            professionIds: self::ids($input['prof'] ?? []),
            status: $str($input['status'] ?? '') ?: 'in_service',
        );
    }

    /**
     * معرّفاتٌ من الرابط أو الخاصية: مصفوفة · «1,3» · «3» — والتالف يُهمَل (`ctype_digit`)
     * فلا يُقرأ «12x» صفةً حقيقية.
     *
     * @return int[]
     */
    public static function ids(mixed $value): array
    {
        $values = is_array($value) ? $value : (is_scalar($value) ? explode(',', (string) $value) : []);

        return array_values(array_unique(array_map('intval', array_filter(
            array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', $values),
            fn ($v) => $v !== '' && ctype_digit($v)
        ))));
    }

    /** معاملات الرابط (للزرّ) — الافتراضي يُحذف. */
    public function toQueryString(): array
    {
        return array_filter([
            'q'      => $this->search,
            'gov'    => $this->governorateId,
            'office' => $this->officeId,
            'type'   => $this->typeId,
            'prof'   => $this->professionIds ? implode(',', $this->professionIds) : null,
            'status' => $this->status === 'in_service' ? null : $this->status,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function query(): Builder
    {
        $officeId = $this->officeId;
        $governorateId = $this->governorateId;
        $typeId = $this->typeId;

        return ContractorScope::applyToContractors(Contractor::query())
            ->when($this->search !== '', fn ($q) => $q->where(function ($inner) {
                $inner->whereRaw(
                    ArabicText::sqlNormalize('name').' LIKE ?',
                    ['%'.ArabicText::normalize($this->search).'%']
                )->orWhere('phone', 'like', '%'.$this->search.'%')
                    // الرقم القومي بأرقامٍ لاتينية — المكتوب بالعربية يُوحَّد
                    ->orWhere('national_id', 'like', '%'.\App\Support\ArabicDigits::toLatin($this->search).'%');
            }))
            // الفلترة بالمقر/المحافظة على **التسكين الحالي** — سؤال المستخدم «مَن عندي الآن؟»
            ->when($officeId, fn ($q) => $q->whereHas('currentAssignment', fn ($a) => $a->where('office_id', $officeId)))
            ->when(
                $governorateId && ! $officeId,
                fn ($q) => $q->whereHas('currentAssignment.office', fn ($o) => $o->where('governorate_id', $governorateId))
            )
            // النوع كالمحافظة: المقر أخصّ منهما، فإن اختير أغنى عنهما
            ->when(
                $typeId && ! $officeId,
                fn ($q) => $q->whereHas('currentAssignment.office', fn ($o) => $o->where('type_id', $typeId))
            )
            ->when($this->professionIds !== [], fn ($q) => $q->whereIn('profession_id', $this->professionIds))
            ->when($this->status === 'in_service', fn ($q) => $q->inService())
            ->when($this->status === 'ended', fn ($q) => $q->whereDoesntHave('assignments', fn ($a) => $a->whereNull('ended_on')));
    }
}
