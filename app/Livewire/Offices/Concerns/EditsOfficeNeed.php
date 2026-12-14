<?php

namespace App\Livewire\Offices\Concerns;

use App\Models\Office;
use App\Models\OfficeNeed;
use App\Support\LocalTime;
use App\Support\OfficeNeedFields;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

/**
 * خطوة «احتياجات المقر» في فورم المقر (طلب المستخدمة 2026-12-14، «زي الزيارة الميدانية بالظبط» —
 * نمط Concerns\EditsFieldVisit): خانات الاستبيان نفسها كفورم الرابط (OfficeNeedFields)، وتُحفظ كباقي
 * الخطوات عند مغادرتها. الاستبيان واحدٌ للمقر: الحفظ يعدّله.
 *
 * ⚠️ **الخطوة التي لم يُغيَّر فيها شيء لا تُحفظ ولا تُظهر خطأ** — فلا يعلق فيها مَن فتحها وخرج، ولا يكتب
 *    «آخر تعديل» باسمه على استبيانٍ لم يلمسه. وما بدأ تعبئته يُكمَل (الاسم والتاريخ والعنوان إجبارية).
 * ⚠️ لمن يعدّل المقر في نطاقه (OfficeNeed::canEditFor) — يُفحص لإظهار الخطوة **وعند الحفظ**.
 */
trait EditsOfficeNeed
{
    /** @var array{name: string, reported_on: string, address: string, construction: array, counts: array, notes: string} */
    public array $need = [];

    /** بصمة الحالة كما حُمِّلت — مغادرةٌ بلا تغيير لا تحفظ */
    #[Locked]
    public string $needLoaded = '';

    /** الاستبيان المحفوظ كما يُعرض فوق الخطوة (تاريخه · كاتبه · آخر تعديل) — null بلا استبيان */
    #[Locked]
    public ?array $needSaved = null;

    protected function canEditOfficeNeed(): bool
    {
        $office = $this->office_id ? Office::find($this->office_id) : null;

        return $office && OfficeNeed::canEditFor(auth()->user(), $office);
    }

    /** «اليوم» بتوقيت القاهرة */
    private function needToday(): string
    {
        return LocalTime::at(now())->format('Y-m-d');
    }

    /**
     * يُعبّئ الخطوة باستبيان المقر — الاسم والتاريخ والعنوان **كما حُفظت**، وبلا استبيان: اسم المستخدم
     * واليوم وعنوان المقر (كفورم الرابط).
     */
    protected function loadNeed(): void
    {
        $saved  = OfficeNeed::where('office_id', $this->office_id)->with('updatedBy:id,name')->first();
        $office = Office::find($this->office_id, ['id', 'address']);

        $this->need = [
            'name'        => $saved?->requester_name ?? auth()->user()->name,
            'reported_on' => $saved?->reported_on->format('Y-m-d') ?? $this->needToday(),
            'address'     => $saved?->address ?? trim((string) $office?->address),
        ] + OfficeNeedFields::stateOf($saved);

        $this->needSaved = $saved ? [
            'date'    => $saved->reported_on->format('Y-m-d'),
            'name'    => $saved->requester_name,
            'via'     => $saved->updated_via === 'app'
                ? __('home.fv_via_app', ['name' => $saved->updatedBy?->name ?? '—'])
                : __('home.fv_via_link'),
            'at_date' => LocalTime::date($saved->updated_at),
            'at_time' => LocalTime::time($saved->updated_at),
        ] : null;

        $this->needLoaded = $this->needFingerprint();
        $this->resetValidation();
    }

    /** الخانات الفارغة (والاحتياج غير المعلَّم) لا تدخل البصمة — ما كُتب ثم مُسح ليس تغييراً */
    private function needFingerprint(): string
    {
        $clean = function (array $values) use (&$clean) {
            $out = [];
            foreach ($values as $key => $value) {
                $value = is_array($value) ? $clean($value) : trim((string) $value);
                // false ← '' (غير معلَّم) و true ← '1'، والعدد «0» مكتوبٌ فيبقى
                if ($value !== '' && $value !== []) {
                    $out[$key] = $value;
                }
            }
            ksort($out);

            return $out;
        };

        return md5(json_encode($clean($this->need)));
    }

    protected function persistNeed(): void
    {
        if ($this->need === [] || $this->needFingerprint() === $this->needLoaded) {
            return;
        }

        $office = Office::findOrFail($this->office_id);
        // قد تُسحب الصلاحية أو تُرفع المحافظة والفورم مفتوح
        abort_unless(OfficeNeed::canEditFor(auth()->user(), $office), 403);

        $this->need['counts'] = OfficeNeedFields::normalizeCounts($this->need['counts'] ?? []);

        $this->validate([
            'need.name'        => ['required', 'string', 'max:100'],
            'need.reported_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->needToday(), 'after_or_equal:2026-01-01'],
            'need.address'     => ['required', 'string', 'max:500'],
        ] + OfficeNeedFields::rules('need.'), attributes: [
            'need.name'        => __('home.nd_name'),
            'need.reported_on' => __('home.nd_reported_on'),
            'need.address'     => __('home.nd_address'),
        ] + OfficeNeedFields::attributes('need.'));

        DB::transaction(function () use ($office) {
            $need = OfficeNeed::where('office_id', $office->id)->lockForUpdate()->first() ?? new OfficeNeed;
            $need->fill([
                'governorate_id' => $office->governorate_id,
                'office_id'      => $office->id,
                'requester_name' => trim($this->need['name']),
                'reported_on'    => $this->need['reported_on'],
                'address'        => trim($this->need['address']),
                ...OfficeNeedFields::values($this->need['construction'] ?? [], $this->need['counts'], (string) ($this->need['notes'] ?? '')),
                'updated_via'    => 'app',
                'updated_by'     => auth()->id(),
            ])->save();
        });

        $this->needLoaded = $this->needFingerprint();
    }
}
