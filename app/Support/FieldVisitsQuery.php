<?php

namespace App\Support;

use App\Models\FieldVisit;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * استعلام الزيارات الميدانية — المصدر الواحد لما تعرضه الشاشة ويطبعه الـPDF ويصدّره الـExcel.
 *
 * الفلاتر تصل من الرابط (الشاشة والـPDF) فتُفحص هنا: المعرّف رقمٌ خالص · التاريخ صيغته · والتالف يُهمَل.
 * النطاق نطاق المقرات (OfficeScope): المحافظات وقيد النوع/الوصف — والزيارة التي حُذف مقرها
 * لا تنتمي لنطاقٍ فيراها السوبر أدمن وحده.
 */
class FieldVisitsQuery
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

    /** أعمدة الترتيب بالضغط (مفتاح الرابط ← العمود) — قائمةٌ بيضاء: المفتاح يصل من الرابط */
    public static function sortable(): array
    {
        return [
            'office'  => TableSort::related('offices', 'name', 'field_visits', 'office_id'),
            'visited' => 'field_visits.visited_on',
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
        return FieldVisit::query()
            ->when(! $user?->hasRole('super-admin'), fn ($q) => $q->whereIn(
                'field_visits.office_id',
                OfficeScope::apply(Office::query(), $user)->select('offices.id'),
            ))
            ->when($this->governorateId, fn ($q, $id) => $q->where('field_visits.governorate_id', $id))
            ->when($this->officeId, fn ($q, $id) => $q->where('field_visits.office_id', $id))
            // يومٌ كتبه المستخدم بلا توقيت — ونطاقٌ مفتوح على الأعلى: sqlite يخزّنه 'Y-m-d 00:00:00'
            ->when($this->from, fn ($q, $d) => $q->where('field_visits.visited_on', '>=', $d.' 00:00:00'))
            ->when($this->to, fn ($q, $d) => $q->where('field_visits.visited_on', '<', date('Y-m-d', strtotime($d.' +1 day')).' 00:00:00'))
            ->when($this->search !== '', function ($q) {
                $term = '%'.ArabicText::normalize($this->search).'%';
                $q->where(fn ($w) => $w
                    ->whereRaw(ArabicText::sqlNormalize('field_visits.visitor_name').' LIKE ?', [$term])
                    ->orWhereHas('office', fn ($o) => $o->whereRaw(ArabicText::sqlNormalize('offices.name').' LIKE ?', [$term])));
            });
    }

    /** ترتيب الرابط (المقر · تاريخ الزيارة) أو الافتراضي: الأحدث أولاً — للشاشة والـPDF والـExcel معاً */
    public function ordered(?User $user): Builder
    {
        return TableSort::apply(
            $this->query($user)->with(['office:id,name,type_id', 'office.officeType:id,name', 'governorate:id,name']),
            $this->sort, $this->dir, self::sortable(),
            fn (Builder $q) => self::defaultOrder($q),
            'field_visits.id', 'desc',
        );
    }

    /** الأحدث أولاً — ثم وقت الوصول */
    public static function defaultOrder(Builder $query): Builder
    {
        return $query->orderByDesc('field_visits.visited_on')->orderByDesc('field_visits.id');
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
     * ملخّص البنود لصفحة الـPDF الأولى: لكل بندٍ عددُ كل إجابة — ومجموع المعاملات اليومية ومتوسطها.
     * استعلامٌ مجمَّع لكل بند لا تحميل الصفوف.
     *
     * @return array{choices: array<string, array<string, int>>, transactions: array{sum: int, avg: ?float, count: int}, staff: array<string, int>}
     */
    public function summary(?User $user): array
    {
        $choices = [];
        foreach (array_keys(FieldVisit::CHOICES) as $column) {
            $choices[$column] = $this->query($user)
                ->whereNotNull($column)
                ->selectRaw("$column as answer, COUNT(*) as total")
                ->groupBy($column)
                ->pluck('total', 'answer')
                ->map(fn ($n) => (int) $n)
                ->all();
        }

        $tx = $this->query($user)->whereNotNull('daily_transactions')
            ->selectRaw('SUM(daily_transactions) as s, AVG(daily_transactions) as a, COUNT(*) as c')
            ->first();

        // قوة المكتب: مجموع كل مسمّى على الزيارات — استعلامٌ واحد
        $staffColumns = array_keys(FieldVisit::STAFF);
        $staffRow = $this->query($user)
            ->selectRaw(implode(', ', array_map(fn ($c) => "COALESCE(SUM($c), 0) as $c", $staffColumns)))
            ->first();

        return [
            'choices'      => $choices,
            'transactions' => ['sum' => (int) $tx->s, 'avg' => $tx->c ? round((float) $tx->a) : null, 'count' => (int) $tx->c],
            'staff'        => array_combine($staffColumns, array_map(fn ($c) => (int) $staffRow->{$c}, $staffColumns)),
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
