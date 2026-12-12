<?php

use App\Livewire\FeedbackResults\Ratings;
use App\Livewire\Offices\Index;
use App\Livewire\Offices\Trash;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeMedia;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * حذف المقر ناعم: يبقى الصف بتقييماته، والقرار النهائي (استرجاع/حذف نهائي) للسوبر أدمن.
 */
beforeEach(function () {
    Role::findOrCreate('super-admin', 'web');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
    $this->gov    = Governorate::factory()->create(['name' => 'الشرقية']);
    $this->office = Office::factory()->public()->create(['governorate_id' => $this->gov->id, 'name' => 'مكتب الزقازيق']);
});

it('الحذف من القائمة ناعم بسبب إجباري ويحفظ من حذف', function () {
    $rating = FeedbackRating::factory()->create(['office_id' => $this->office->id]);

    Livewire::actingAs($this->admin)->test(Index::class)
        ->call('askDelete', $this->office->id)
        ->call('deleteRow')
        ->assertHasErrors('deleteReason');
    expect(Office::find($this->office->id))->not->toBeNull();

    Livewire::actingAs($this->admin)->test(Index::class)
        ->call('askDelete', $this->office->id)
        ->set('deleteReason', 'أُغلق المقر')
        ->call('deleteRow')
        ->assertHasNoErrors();

    $trashed = Office::onlyTrashed()->find($this->office->id);
    expect($trashed)->not->toBeNull()
        ->and($trashed->deleted_by)->toBe($this->admin->id)
        ->and($trashed->delete_reason)->toBe('أُغلق المقر')
        // التقييم يحتفظ بمقره
        ->and($rating->fresh()->office_id)->toBe($this->office->id);
});

it('مقر له فروع نشطة لا يُحذف', function () {
    Office::factory()->create(['governorate_id' => $this->gov->id, 'parent_office_id' => $this->office->id]);

    Livewire::actingAs($this->admin)->test(Index::class)
        ->call('askDelete', $this->office->id)
        ->set('deleteReason', 'سبب كافٍ')
        ->call('deleteRow')
        ->assertHasErrors('deleteReason');

    expect(Office::find($this->office->id))->not->toBeNull();
});

it('الحذف الناعم يُبقي الوسائط والنهائي يمحوها', function () {
    Storage::fake('public');
    Storage::disk('public')->put('offices/a.jpg', 'x');
    OfficeMedia::create(['office_id' => $this->office->id, 'type' => 'photo', 'path' => 'offices/a.jpg', 'original_name' => 'a.jpg']);

    $this->office->delete();
    Storage::disk('public')->assertExists('offices/a.jpg');

    Office::onlyTrashed()->find($this->office->id)->forceDelete();
    Storage::disk('public')->assertMissing('offices/a.jpg');
});

it('شاشة المقرات المحذوفة للسوبر أدمن وحده', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('offices.trash'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('offices.trash'))->assertOk();
});

it('الاسترجاع يرفض عند تطابق الاسم والمحافظة معاً', function () {
    $this->office->delete();
    Office::factory()->create(['governorate_id' => $this->gov->id, 'name' => 'مكتب الزقازيق']);

    Livewire::actingAs($this->admin)->test(Trash::class)->call('restore', $this->office->id);

    expect(Office::onlyTrashed()->find($this->office->id))->not->toBeNull();
});

it('الاسترجاع يمرّ إن كان الاسم نفسه في محافظة أخرى', function () {
    $this->office->delete();
    $other = Governorate::factory()->create();
    Office::factory()->create(['governorate_id' => $other->id, 'name' => 'مكتب الزقازيق']);

    Livewire::actingAs($this->admin)->test(Trash::class)->call('restore', $this->office->id);

    expect(Office::find($this->office->id))->not->toBeNull();
});

it('الاسترجاع يطبّع الهمزة والتاء المربوطة', function () {
    $this->office->update(['name' => 'مكتب أسيوط']);
    $this->office->delete();
    Office::factory()->create(['governorate_id' => $this->gov->id, 'name' => 'مكتب اسيوط']);

    Livewire::actingAs($this->admin)->test(Trash::class)->call('restore', $this->office->id);

    expect(Office::onlyTrashed()->find($this->office->id))->not->toBeNull();
});

it('تقييم مقر محذوف يظهر باسمه وشارة محذوف', function () {
    FeedbackRating::factory()->create(['office_id' => $this->office->id]);
    $this->office->delete();

    Livewire::actingAs($this->admin)->test(Ratings::class)
        ->assertSee('مكتب الزقازيق')
        ->assertSee(__('home.fr_deleted_office'));
});

it('المقر المحذوف خارج ترتيب المقرات وتقييماته داخل المتوسط العام', function () {
    $live = Office::factory()->public()->create(['governorate_id' => $this->gov->id, 'name' => 'مكتب حي']);
    FeedbackRating::factory()->count(6)->create(['office_id' => $live->id, 'overall_rating' => 2]);
    FeedbackRating::factory()->count(6)->create(['office_id' => $this->office->id, 'overall_rating' => 5]);
    $this->office->delete();

    $report = new \App\Support\FeedbackResults\DashboardReport(
        new \App\Support\FeedbackResults\FeedbackFilterSet, $this->admin);
    $ranking = $report->officesRanking();

    expect($ranking['top']->pluck('office')->all())->toBe(['مكتب حي'])
        ->and($ranking['bottom']->pluck('office')->all())->toBe(['مكتب حي'])
        ->and($ranking['deleted']->pluck('office')->all())->toBe(['مكتب الزقازيق'])
        // 6×2 + 6×5 = 42 ÷ 12 — المحذوف باقٍ في المتوسط العام
        ->and(round($report->kpis()['avg_overall'] ?? 0, 1))->toBe(3.5);
});

it('منسدلة المقر في الفلاتر تضم المحذوف في آخرها بوسمه', function () {
    $live = Office::factory()->public()->create(['governorate_id' => $this->gov->id, 'name' => 'ألف مكتب']);
    $this->office->delete();

    $options = Livewire::actingAs($this->admin)->test(Ratings::class)
        ->set('governorate_id', (string) $this->gov->id)
        ->instance()->officeOptions();

    expect($options->pluck('name')->all())->toBe(['ألف مكتب', 'مكتب الزقازيق ('.__('home.fr_deleted_office').')']);
});

it('صفحة المقر المحذوف تُفتح للسوبر أدمن قراءةً فقط وبلا تسجيل عرض', function () {
    $this->office->delete();
    $before = \Spatie\Activitylog\Models\Activity::where('event', 'viewed')->count();

    $this->actingAs($this->admin)->get(route('offices.show', $this->office->id))
        ->assertOk()
        ->assertSee(__('home.office_trashed_banner'))
        ->assertDontSee(route('offices.edit', $this->office->id));

    expect(\Spatie\Activitylog\Models\Activity::where('event', 'viewed')->count())->toBe($before);
});

it('صفحة المقر المحذوف ٤٠٤ لغير السوبر أدمن', function () {
    $user = User::factory()->create();
    \Spatie\Permission\Models\Permission::findOrCreate('offices.view', 'web');
    $user->givePermissionTo('offices.view');
    $user->governorates()->attach($this->gov->id);
    $this->office->delete();

    $this->actingAs($user)->get(route('offices.show', $this->office->id))->assertNotFound();
});

it('الاسترجاع والحذف النهائي من صفحة المقر للسوبر أدمن والمحذوف وحده', function () {
    $user = User::factory()->create();
    \Spatie\Permission\Models\Permission::findOrCreate('offices.view', 'web');
    $user->givePermissionTo('offices.view');
    $user->governorates()->attach($this->gov->id);

    // مقر نشط: لا استرجاع ولا حذف نهائي حتى للسوبر أدمن
    Livewire::actingAs($this->admin)->test(\App\Livewire\Offices\Show::class, ['office' => $this->office])
        ->call('restoreOffice')->assertForbidden();

    $this->office->delete();
    $trashed = Office::onlyTrashed()->find($this->office->id);

    Livewire::actingAs($user)->test(\App\Livewire\Offices\Show::class, ['office' => $trashed])->assertNotFound();

    Livewire::actingAs($this->admin)->test(\App\Livewire\Offices\Show::class, ['office' => $trashed])
        ->call('restoreOffice');
    expect(Office::find($this->office->id))->not->toBeNull();
});
