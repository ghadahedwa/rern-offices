<?php

use App\Models\FeedbackRating;
use App\Models\Office;
use App\Models\User;
use App\Support\FeedbackResults\DashboardReport;
use App\Support\FeedbackResults\FeedbackFilterSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function dashAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

/**
 * «التقييم العام» خرج من فورم تقييم الخدمة (2026-12-09) فالتقييمات الجديدة بلا `overall_rating`.
 * اللوحة كانت تحسب متوسطاتها وترتيبها منه وحده فتُظهر كل مقرٍّ جديد بصفر.
 */
it('اللوحة تحسب المتوسط والترتيب والاتجاه من المحاور حين لا تقييم عام', function () {
    $good = Office::factory()->public()->create();
    $weak = Office::factory()->public()->create();
    foreach (range(1, 5) as $i) {
        FeedbackRating::factory()->create(['office_id' => $good->id, 'overall_rating' => null, 'rating_speed' => 5, 'rating_staff' => 5, 'rating_queue' => 5, 'rating_cleanliness' => 5, 'rating_clarity' => 5]);
        FeedbackRating::factory()->create(['office_id' => $weak->id, 'overall_rating' => null, 'rating_speed' => 2, 'rating_staff' => 2, 'rating_queue' => 2, 'rating_cleanliness' => 2, 'rating_clarity' => 2]);
    }

    $report = new DashboardReport(new FeedbackFilterSet, dashAdmin());

    expect($report->kpis()['avg_overall'])->toBe(3.5)
        ->and($report->officesRanking()['top']->first()['avg'])->toBe(5.0)
        ->and($report->officesRanking()['bottom']->first()['avg'])->toBe(2.0)
        ->and($report->governoratesRanking()->pluck('avg')->max())->toBe(5.0)
        ->and(collect($report->monthlyTrend())->first()['avg'])->toBe(3.5);
});

it('التقييم العام القديم يبقى كما هو حيث وُجد (لا يتغيّر رقم قديم)', function () {
    FeedbackRating::factory()->create(['overall_rating' => 5, 'rating_speed' => 1, 'rating_staff' => 1, 'rating_queue' => 1, 'rating_cleanliness' => 1, 'rating_clarity' => 1]);

    expect((new DashboardReport(new FeedbackFilterSet, dashAdmin()))->kpis()['avg_overall'])->toBe(5.0);
});
