<?php

use App\Livewire\Dashboard;
use App\Models\Office;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/** كارت «مقرات افتُتحت هذا الشهر»: بتاريخ الافتتاح (`opened_at`) لا بتاريخ الإدخال، وبتوقيت القاهرة. */
beforeEach(function () {
    Role::findOrCreate('super-admin', 'web');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

it('يعدّ المقرات المفتتحة هذا الشهر لا المُدخَلة فيه', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-15 10:00', 'Africa/Cairo'));

    Office::factory()->create(['opened_at' => '2026-12-01', 'created_at' => '2026-01-05']);   // افتُتح هذا الشهر (أُدخل قديماً) ← يُعدّ
    Office::factory()->create(['opened_at' => '2026-12-31', 'created_at' => '2026-01-05']);   // آخر يوم ← يُعدّ
    Office::factory()->create(['opened_at' => '2026-11-30', 'created_at' => now()]);          // أُدخل الآن وافتُتح الشهر الماضي ← لا
    Office::factory()->create(['opened_at' => '2027-01-01', 'created_at' => now()]);          // الشهر القادم ← لا
    Office::factory()->create(['opened_at' => null,         'created_at' => now()]);          // بلا تاريخ افتتاح ← لا

    Livewire::actingAs($this->admin)->test(Dashboard::class)->assertViewHas('addedThisMonth', 2);
});

it('الشهر بتوقيت القاهرة لا UTC', function () {
    // ٣١ ديسمبر ٢٢:٣٠ UTC = ١ يناير ٠٠:٣٠ بالقاهرة ← الشهر يناير
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-31 22:30', 'UTC'));

    // يناير اثنان وديسمبر واحد — فالعدّ بـUTC (ديسمبر) يعطي ١ والصحيح ٢
    Office::factory()->count(2)->create(['opened_at' => '2027-01-10']);
    Office::factory()->create(['opened_at' => '2026-12-10']);

    Livewire::actingAs($this->admin)->test(Dashboard::class)->assertViewHas('addedThisMonth', 2);
});
