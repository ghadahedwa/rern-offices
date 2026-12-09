<?php

namespace App\Livewire\FeedbackResults;

use App\Livewire\FeedbackResults\Concerns\WithFeedbackFilters;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\FeedbackFilterSet;
use App\Support\FeedbackResults\SatisfactionReport;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * «مدى رضا المواطن» — تقرير كارت «مدى رضائك بشكل عام».
 * الأرقام كلها من SatisfactionReport. صاحب `feedback.view` بنطاق محافظاته (الكارت صار بمحافظة ومقر
 * فلا مبرّر لحصره بالسوبر أدمن)، وفلاتر المحافظة والمقر والفترة المشتركة، وتفصيل بالمحافظة والمقر.
 */
#[Layout('layouts.app')]
#[Title('مدى رضا المواطن')]
class SatisfactionSummary extends Component
{
    use WithFeedbackFilters;

    public function mount(): void
    {
        abort_unless(FeedbackAccess::canView(Auth::user()), 403);
    }

    /** لا هوية في هذا الكارت (لا اسم ولا رقم قومي) — فلتر الهوية لا معنى له. */
    public function showsIdentityFilter(): bool
    {
        return false;
    }

    /** التاريخ يصل من الرابط: التالف يُهمَل (وإلا ظنّ المدير أن الفلتر مطبَّق وهو لا يعمل)، والمقلوب يُعدَّل. */
    private function validDate(string $value): ?string
    {
        return FeedbackFilterSet::parse($value)?->toDateString();
    }

    public function render()
    {
        $from = $this->validDate($this->from);
        $to = $this->validDate($this->to);

        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $filters = $this->filterSet();

        return view('livewire.feedback-results.satisfaction-summary',
            (new SatisfactionReport($from, $to, $filters->governorateId, $filters->officeId, Auth::user()))->all() + [
                'from' => $from,
                'to'   => $to,
            ]);
    }
}
