<?php

namespace App\Livewire\Surveys;

use App\Models\Survey;
use App\Models\SurveyResponse;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * «استبيانات مطلوبة منك» — الاستبيانات الداخلية المنشورة الموجَّهة لأدوار المستخدم (أو للكل)، بحالة كلٍّ منها:
 * لم تُملأ · ملأته (والمرة لكل جهاز تُقفل بعده) · وعدد المقرات لـ«مرة لكل مقر».
 *
 * بابها أيقونة الشريط العلوي (كل الفروع). الراوت خارج أنماط الفروع (`my-surveys`) فيبقى المستخدم في فرعه.
 * القاعدة من `Survey::scopeFillableBy` — نفسها في صفحة التعبئة وعدّاد الأيقونة.
 */
#[Layout('layouts.app')]
#[Title('استبيانات مطلوبة منك')]
class Mine extends Component
{
    public function render()
    {
        $user = Auth::user();

        $surveys = Survey::fillableBy($user)->latest('published_at')->latest('id')->get();

        // ردود المستخدم على هذه الاستبيانات — عددها وآخرها، باستعلامٍ واحد
        $mine = SurveyResponse::query()
            ->whereIn('survey_id', $surveys->pluck('id'))
            ->where('user_id', $user->id)
            ->selectRaw('survey_id, COUNT(*) as total, MAX(updated_at) as last_at')
            ->groupBy('survey_id')
            ->get()->keyBy('survey_id');

        // ما لم يُملأ أولاً — هو المطلوب منه — ثم المُرسَل، والترتيب داخل كلٍّ كما هو (الأحدث نشراً)
        $surveys = $surveys->sortBy(fn (Survey $s) => $mine->has($s->id) ? 1 : 0)->values();

        return view('livewire.surveys.mine', ['surveys' => $surveys, 'mine' => $mine]);
    }
}
