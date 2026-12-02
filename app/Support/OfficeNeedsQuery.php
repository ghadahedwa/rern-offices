<?php

namespace App\Support;

use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeNeed;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * استعلام احتياجات المقرات — المصدر الواحد لما تعرضه الشاشة (ومعها ملخّص الإجماليات) ويطبعه الـPDF ويصدّره الـExcel.
 *
 * الفلاتر تصل من الرابط فتُفحص هنا (المعرّف رقمٌ خالص · التاريخ صيغته · التالف يُهمَل)، والنطاق نطاق المقرات
 * (OfficeScope) — والاستبيان الذي حُذف مقرّه يراه السوبر أدمن وحده.
 */
class OfficeNeedsQuery
{
    public function __construct(
        public readonly string $search = '',
        public readonly ?int $governorateId = null,
        public readonly ?int $officeId = null,
        public readonly ?string $from = null,
        public readonly ?string $to = null,
        public readonly string $sort = '',
        public readonly string $dir = 'asc',
    ) {}

    /** أعمدة الترتيب بالضغط (مفتاح الرابط ← العمود) — قائمةٌ بيضاء */
    public static function sortable(): array
    {
        return [
            'office'   => TableSort::related('offices', 'name', 'office_needs', 'office_id'),
            'reported' => 'office_needs.reported_on',
        ];
    }

    /** @param  array<string, mixed>  $input  q · gov · office · from · to · sort · dir */
    public static function fromInput(array $input): self
    {
        $id = fn ($v) => is_string($v) && ctype_digit($v) ? (int) $v : null;
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;

        [$from, $to] = [$date($input['from'] ?? null), $date($input['to'] ?? null)];
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return new self(
            search: is_string($input['q'] ?? null) ? trim($input['q']) : '',
            governorateId: $id($input['gov'] ?? null),
            officeId: $id($input['office'] ?? null),
            from: $from,
            to: $to,
            sort: is_string($input['sort'] ?? null) && array_key_exists($input['sort'], self::sortable()) ? $input['sort'] : '',
            dir: ($input['dir'] ?? null) === 'desc' ? 'desc' : 'asc',
        );
    }

    public function query(?User $user): Builder
    {
        return OfficeNeed::query()
            ->when(! $user?->hasRole('super-admin'), fn ($q) => $q->whereIn(
                'office_needs.office_id',
                OfficeScope::apply(Office::query(), $user)->select('offices.id'),
            ))
            ->when($this->governorateId, fn ($q, $id) => $q->where('office_needs.governorate_id', $id))
            ->when($this->officeId, fn ($q, $id) => $q->where('office_needs.office_id', $id))
            // يومٌ كتبه المستخدم بلا توقيت — ونطاقٌ مفتوح على الأعلى: sqlite يخزّنه 'Y-m-d 00:00:00'
            ->when($this->from, fn ($q, $d) => $q->where('office_needs.reported_on', '>=', $d.' 00:00:00'))
            ->when($this->to, fn ($q, $d) => $q->where('office_needs.reported_on', '<', date('Y-m-d', strtotime($d.' +1 day')).' 00:00:00'))
            ->when($this->search !== '', function ($q) {
                $term = '%'.ArabicText::normalize($this->search).'%';
                $q->where(fn ($w) => $w
                    ->whereRaw(ArabicText::sqlNormalize('office_needs.requester_name').' LIKE ?', [$term])
                    ->orWhereHas('office', fn ($o) => $o->whereRaw(ArabicText::sqlNormalize('offices.name').' LIKE ?', [$term])));
            });
    }

    /** ترتيب الرابط (المقر · التاريخ) أو الافتراضي: الأحدث أولاً — للشاشة والـPDF والـExcel معاً */
    public function ordered(?User $user): Builder
    {
        return TableSort::apply(
            $this->query($user)->with(['office:id,name,type_id', 'office.officeType:id,name', 'governorate:id,name']),
            $this->sort, $this->dir, self::sortable(),
            fn (Builder $q) => self::defaultOrder($q),
            'office_needs.id', 'desc',
        );
    }

    public static function defaultOrder(Builder $query): Builder
    {
        return $query->orderByDesc('office_needs.reported_on')->orderByDesc('office_needs.id');
    }

    public function isFiltered(): bool
    {
        return $this->search !== '' || $this->governorateId || $this->officeId || $this->from || $this->to;
    }

    /** معاملات الرابط كما تُكتب في رابط الـPDF */
    public function toQueryString(): array
    {
        return array_filter([
            'q'      => $this->search,
            'gov'    => $this->governorateId,
            'office' => $this->officeId,
            'from'   => $this->from,
            'to'     => $this->to,
            'sort'   => $this->sort,
            'dir'    => $this->sort !== '' && $this->dir === 'desc' ? 'desc' : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * ملخّص الإجماليات (طلب م. محمد عبده: «ملخص يبقى في الإجماليات للعناصر») — استعلامٌ مجمَّع واحد:
     * لكل احتياجٍ إنشائي عددُ المقرات التي طلبته، ولكل صنف أثاثٍ أو جهازٍ مجموعُ أعداده.
     *
     * @return array{offices: int, construction: array<string, int>, counts: array<string, int>}
     */
    public function summary(?User $user): array
    {
        $construction = array_keys(OfficeNeed::CONSTRUCTION);
        $counts = OfficeNeed::countColumns();

        $row = $this->query($user)->selectRaw(implode(', ', [
            'COUNT(*) as offices_total',
            ...array_map(fn ($c) => "COALESCE(SUM(CASE WHEN $c THEN 1 ELSE 0 END), 0) as $c", $construction),
            ...array_map(fn ($c) => "COALESCE(SUM($c), 0) as $c", $counts),
        ]))->toBase()->first();

        return [
            'offices'      => (int) $row->offices_total,
            'construction' => array_combine($construction, array_map(fn ($c) => (int) $row->{$c}, $construction)),
            'counts'       => array_combine($counts, array_map(fn ($c) => (int) $row->{$c}, $counts)),
        ];
    }

    /** وصف الفلاتر لرأس التقرير */
    public function describe(): array
    {
        return array_filter([
            'governorate' => $this->governorateId ? Governorate::whereKey($this->governorateId)->value('name') : null,
            'office'      => $this->officeId ? Office::whereKey($this->officeId)->value('name') : null,
            'from'        => $this->from,
            'to'          => $this->to,
            'search'      => $this->search ?: null,
        ]);
    }
}
