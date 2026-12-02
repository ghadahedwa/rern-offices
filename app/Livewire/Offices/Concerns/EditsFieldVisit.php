<?php

namespace App\Livewire\Offices\Concerns;

use App\Models\FieldVisit;
use App\Models\Office;
use App\Support\FieldVisitFields;
use App\Support\LocalTime;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

/**
 * خطوة «الزيارة الميدانية» في فورم المقر (طلب م. محمد عبده 2026-12-02) — خانات الزيارة نفسها كفورم الرابط
 * (FieldVisitFields)، وتُحفظ كباقي الخطوات عند مغادرتها. الزيارة واحدةٌ للمقر: الحفظ يعدّلها.
 *
 * ⚠️ **الخطوة التي لم يُغيَّر فيها شيء لا تُحفظ ولا تُظهر خطأ** (قرار المستخدمة): البنود إلزامية، فلولا
 *    ذلك لعلق في الخطوة مَن فتحها وخرج، ولكتب «آخر تعديل» باسمه على زيارةٍ لم يلمسها. وما بدأ تعبئته يُكمَل.
 * ⚠️ لمن يعدّل المقر في نطاقه (FieldVisit::canEditFor) — يُفحص لإظهار الخطوة **وعند الحفظ**.
 */
trait EditsFieldVisit
{
    /** @var array{name: string, visited_on: string, choices: array, daily_transactions: string, staff: array, texts: array} */
    public array $visit = [];

    /** بصمة الحالة كما حُمِّلت — مغادرةٌ بلا تغيير لا تحفظ */
    #[Locked]
    public string $visitLoaded = '';

    protected function canEditFieldVisit(): bool
    {
        $office = $this->office_id ? Office::find($this->office_id) : null;

        return $office && FieldVisit::canEditFor(auth()->user(), $office);
    }

    /** «اليوم» بتوقيت القاهرة */
    private function visitToday(): string
    {
        return LocalTime::at(now())->format('Y-m-d');
    }

    /** يُعبّئ الخطوة بزيارة المقر (أو فارغة) — القائم بالزيارة يبدأ باسم المستخدم، والتاريخ تاريخ الزيارة أو اليوم */
    protected function loadVisit(): void
    {
        $saved = FieldVisit::where('office_id', $this->office_id)->first();

        $this->visit = [
            'name'       => auth()->user()->name,
            'visited_on' => $saved?->visited_on->format('Y-m-d') ?? $this->visitToday(),
        ] + FieldVisitFields::stateOf($saved);

        $this->visitLoaded = $this->visitFingerprint();
        $this->resetValidation();
    }

    /** الخانات الفارغة لا تدخل البصمة — نصٌّ كُتب ثم مُسح ليس تغييراً */
    private function visitFingerprint(): string
    {
        $clean = function (array $values) use (&$clean) {
            $out = [];
            foreach ($values as $key => $value) {
                $value = is_array($value) ? $clean($value) : trim((string) $value);
                if ($value !== '' && $value !== []) {
                    $out[$key] = $value;
                }
            }
            ksort($out);

            return $out;
        };

        return md5(json_encode($clean($this->visit)));
    }

    protected function persistVisit(): void
    {
        if ($this->visit === [] || $this->visitFingerprint() === $this->visitLoaded) {
            return;
        }

        $office = Office::findOrFail($this->office_id);
        // قد تُسحب الصلاحية أو تُرفع المحافظة والفورم مفتوح
        abort_unless(FieldVisit::canEditFor(auth()->user(), $office), 403);

        $this->validate([
            'visit.name'       => ['required', 'string', 'max:100'],
            'visit.visited_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->visitToday(), 'after_or_equal:2026-01-01'],
        ] + FieldVisitFields::rules('visit.'), attributes: [
            'visit.name'       => __('home.fv_visitor'),
            'visit.visited_on' => __('home.fv_visited_on'),
        ] + FieldVisitFields::attributes('visit.'));

        DB::transaction(function () use ($office) {
            $visit = FieldVisit::where('office_id', $office->id)->lockForUpdate()->first() ?? new FieldVisit;
            $visit->fill([
                'governorate_id' => $office->governorate_id,
                'office_id'      => $office->id,
                'visited_on'     => $this->visit['visited_on'],
                'visitor_name'   => trim($this->visit['name']),
                ...FieldVisitFields::values($this->visit['choices'], $this->visit['daily_transactions'], $this->visit['staff'], $this->visit['texts']),
                'updated_via'    => 'app',
                'updated_by'     => auth()->id(),
            ])->save();
        });

        $this->visitLoaded = $this->visitFingerprint();
    }
}
