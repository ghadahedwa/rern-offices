<?php

use App\Livewire\Offices\Index;
use App\Models\FieldVisit;
use App\Models\Office;
use App\Models\User;
use App\Reports\OfficeColumns;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/*
 * «تمت الزيارة» و«لم تُزر منذ ٦ شهور» من الزيارة الميدانية لا من تقرير المفتش (طلب المستخدمة 2026-12-14):
 * تنبيه الداشبورد · فلتر شاشة المقرات · فلترا التقرير المتعدد وعموده — كلها عبر Office::scopeNotFieldVisited.
 */

function fdvVisit(?Office $office, string $on): FieldVisit
{
    return FieldVisit::create([
        'governorate_id' => $office?->governorate_id,
        'office_id'      => $office?->id,
        'visited_on'     => $on,
        'visitor_name'   => 'زائر',
        'cleanliness'    => 'good',
        'service_level'  => 'good',
    ]);
}

beforeEach(function () {
    // ٢٢:٣٠ UTC = ١٢:٣٠ صباح ١٥ ديسمبر بالقاهرة — الحدّ يُحسب من يوم القاهرة
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 22:30:00', 'UTC'));

    $this->never     = Office::factory()->create(['name' => 'مقر لم يُزر', 'visited_at' => '2026-12-01']); // تقرير مفتش حديث لا يُحتسب
    $this->late      = Office::factory()->create(['name' => 'مقر متأخر']);
    $this->edge      = Office::factory()->create(['name' => 'مقر على الحد']);
    $this->recent    = Office::factory()->create(['name' => 'مقر حديث', 'visited_at' => '2025-01-01']); // تقرير مفتش قديم لا يُحتسب

    fdvVisit($this->late, '2026-06-14');   // قبل الحدّ (١٥ يونيو بيوم القاهرة)
    fdvVisit($this->edge, '2026-06-15');   // على الحدّ = تمت
    fdvVisit($this->recent, '2026-11-01');
    fdvVisit(null, '2026-12-01');          // زيارة بلا مقر — لا تُفرغ NOT IN
});

it('counts as not visited within 6 months only by the field visit date', function () {
    $names = Office::query()->notFieldVisited(6)->orderBy('name')->pluck('name')->all();

    expect($names)->toBe(['مقر لم يُزر', 'مقر متأخر']);
});

it('treats never-visited as having no field visit at all', function () {
    expect(Office::query()->notFieldVisited()->pluck('name')->all())->toBe(['مقر لم يُزر']);
});

it('filters the offices list with the needs-visit toggle by the field visit', function () {
    Role::findOrCreate('super-admin', 'web');
    $admin = tap(User::factory()->create())->assignRole('super-admin');

    Livewire::actingAs($admin)->withQueryParams(['needs_visit' => 1])->test(Index::class)
        ->assertSee('مقر لم يُزر')
        ->assertSee('مقر متأخر')
        ->assertDontSee('مقر على الحد')
        ->assertDontSee('مقر حديث');
});

it('shows the field visit date in the multi-office report column', function () {
    $value = OfficeColumns::all()['visited_at']['value'];

    expect($value($this->recent->load('fieldVisit')))->toBe('2026-11-01')
        ->and($value($this->never->load('fieldVisit')))->toBe('لم تُزر');
});
