<?php

namespace App\Support\Surveys;

use App\Models\Governorate;
use App\Models\Office;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Support\ArabicText;
use App\Support\LocalTime;
use App\Support\OfficeScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * ردود استبيان — **المصدر الواحد** لما تعرضه شاشة الردود ويصدّره الـExcel ويطبعه الـPDF.
 *
 * الفلاتر تصل من الرابط فتُفحص هنا (المعرّف رقمٌ خالص · التاريخ صيغته · التالف يُهمَل · المقلوب يُعدَل).
 * والنطاق فوق صلاحية الاستبيان (`Survey::canViewResponses`):
 *   - الاستبيان الذي يسأل عن المقر: **مقرات المستخدم** (OfficeScope — محافظاته وقيد دوره)، والرد الذي حُذف
 *     مقرّه للسوبر أدمن وحده.
 *   - الاستبيان بلا مقر: لا جغرافيا للرد، فصاحب الصلاحية على الاستبيان يرى ردوده كلها.
 */
class SurveyResponsesQuery
{
    public function __construct(
        public readonly Survey $survey,
        public readonly string $search = '',
        public readonly ?int $governorateId = null,
        public readonly ?int $officeId = null,
        public readonly ?string $from = null,
        public readonly ?string $to = null,
    ) {}

    /** @param  array<string, mixed>  $input  q · gov · office · from · to */
    public static function fromInput(Survey $survey, array $input): self
    {
        $id = fn ($v) => (is_string($v) && ctype_digit($v)) || is_int($v) ? (int) $v : null;
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;

        [$from, $to] = [$date($input['from'] ?? null), $date($input['to'] ?? null)];
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $asksOffice = $survey->asksOffice();

        return new self(
            survey: $survey,
            search: is_string($input['q'] ?? null) ? trim($input['q']) : '',
            // فلترا المحافظة والمقر لا معنى لهما في استبيانٍ بلا مقر — رابطٌ منسوخ لا يُفرغ الشاشة
            governorateId: $asksOffice ? $id($input['gov'] ?? null) : null,
            officeId: $asksOffice ? $id($input['office'] ?? null) : null,
            from: $from,
            to: $to,
        );
    }

    public function query(?User $user): Builder
    {
        return SurveyResponse::query()
            ->where('survey_responses.survey_id', $this->survey->id)
            ->when($this->survey->asksOffice() && ! $user?->hasRole('super-admin'), fn ($q) => $q->whereIn(
                'survey_responses.office_id',
                OfficeScope::apply(Office::query(), $user)->select('offices.id'),
            ))
            ->when($this->governorateId, fn ($q, $id) => $q->where('survey_responses.governorate_id', $id))
            ->when($this->officeId, fn ($q, $id) => $q->where('survey_responses.office_id', $id))
            // الفترة: **تاريخ الزيارة** إن سأل الاستبيان عنه (يومٌ كتبه المستخدم بلا توقيت — بلا تحويل، ونطاقٌ مفتوح على الأعلى
            // لأن sqlite يخزّن 'Y-m-d 00:00:00')، وإلا لحظة الإرسال (UTC) بحدود يوم القاهرة
            ->when($this->from && $this->survey->asks_visit_date, fn ($q) => $q->where('survey_responses.visited_on', '>=', $this->from.' 00:00:00'))
            ->when($this->to && $this->survey->asks_visit_date, fn ($q) => $q->where('survey_responses.visited_on', '<', date('Y-m-d', strtotime($this->to.' +1 day')).' 00:00:00'))
            ->when($this->from && ! $this->survey->asks_visit_date, fn ($q, $d) => $q->where('survey_responses.created_at', '>=', LocalTime::dayStart($this->from)))
            ->when($this->to && ! $this->survey->asks_visit_date, fn ($q, $d) => $q->where('survey_responses.created_at', '<', LocalTime::dayAfter($this->to)))
            ->when($this->search !== '', function ($q) {
                $term = '%'.ArabicText::normalize($this->search).'%';
                $q->where(fn ($w) => $w
                    ->whereRaw(ArabicText::sqlNormalize('survey_responses.respondent_name').' LIKE ?', [$term])
                    ->orWhereHas('answers', fn ($a) => $a->whereRaw(ArabicText::sqlNormalize('survey_answers.value_text').' LIKE ?', [$term]))
                    ->orWhereHas('office', fn ($o) => $o->whereRaw(ArabicText::sqlNormalize('offices.name').' LIKE ?', [$term]))
                    ->orWhereHas('user', fn ($u) => $u->whereRaw(ArabicText::sqlNormalize('users.name').' LIKE ?', [$term])));
            });
    }

    /** الأحدث أولاً (بتاريخ الزيارة إن سُئل عنه، وإلا بلحظة الإرسال) — للشاشة والـPDF والـExcel معاً */
    public function ordered(?User $user): Builder
    {
        return $this->query($user)
            ->with(['answers', 'office:id,name,deleted_at', 'governorate:id,name', 'user:id,name'])
            ->when($this->survey->asks_visit_date, fn ($q) => $q->orderByDesc('survey_responses.visited_on'))
            ->orderByDesc('survey_responses.created_at')->orderByDesc('survey_responses.id');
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
        ], fn ($v) => $v !== null && $v !== '');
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
