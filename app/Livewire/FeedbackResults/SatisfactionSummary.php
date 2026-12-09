<?php

namespace App\Livewire\FeedbackResults;

use App\Support\FeedbackResults\SatisfactionReport;
use App\Support\LocalTime;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * «مدى رضا المواطن» — تقرير كارت «رضاك عن الخدمة» (نجوم بلا هوية).
 * الأرقام كلها من SatisfactionReport. بلا نطاق محافظات (الكارت بلا مقر)، فهو للسوبر أدمن وحده.
 */
#[Layout('layouts.app')]
#[Title('مدى رضا المواطن')]
class SatisfactionSummary extends Component
{
    /** حدّا الفترة (تاريخ بتوقيت القاهرة) — يصلان من الرابط فتُفحصان قبل الاستعمال. */
    #[Url(as: 'from', except: '')]
    public string $dateFrom = '';

    #[Url(as: 'to', except: '')]
    public string $dateTo = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasRole('super-admin'), 403);
    }

    /** اختصار فترة: month · quarter · year · all */
    public function period(string $key): void
    {
        $today = LocalTime::at(now());

        [$from, $to] = match ($key) {
            'month'   => [$today->copy()->startOfMonth(), $today],
            'quarter' => [$today->copy()->subMonths(2)->startOfMonth(), $today],
            'year'    => [$today->copy()->startOfYear(), $today],
            default   => [null, null],
        };

        $this->dateFrom = $from?->format('Y-m-d') ?? '';
        $this->dateTo = $to?->format('Y-m-d') ?? '';
    }

    /** تاريخ تالف من الرابط يُهمَل — وإلا ظنّ المدير أن الفلتر مطبَّق وهو لا يعمل. */
    private function validDate(string $value): ?string
    {
        return LocalTime::dayStart($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) ? trim($value) : null;
    }

    public function render()
    {
        $from = $this->validDate($this->dateFrom);
        $to = $this->validDate($this->dateTo);

        // المقلوب يُعدَّل لا يُخرج شاشة فارغة بلا سبب
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return view('livewire.feedback-results.satisfaction-summary', (new SatisfactionReport($from, $to))->all() + [
            'from' => $from,
            'to'   => $to,
        ]);
    }
}
