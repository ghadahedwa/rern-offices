<?php

use App\Livewire\FeedbackResults\Opinions;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OpinionAction;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\OpinionActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** «الإجراء المتخذ» — المرحلة ٢: الصفحة (الحالة · السجل · النموذج · فلتر الحالة). */
function pageUser(array $abilities, Governorate $gov): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($abilities);
    $user->governorates()->sync([$gov->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function pageRating(Governorate $gov, string $notes): FeedbackRating
{
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);

    return FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => $notes]);
}

it('كل رأي «جديد» حتى يُكتب عليه إجراء، وفلتر الحالة يفصل بينها', function () {
    $gov  = Governorate::factory()->create();
    $a    = pageRating($gov, 'رأي-أ');
    $b    = pageRating($gov, 'رأي-ب');
    $user = pageUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    OpinionActions::record($user, 'rating', $b->id, 'تم', 'done');

    $test = Livewire::actingAs($user)->test(Opinions::class);
    $test->assertSee('رأي-أ')->assertSee('رأي-ب');

    $test->set('status', 'new')->assertSee('رأي-أ')->assertDontSee('رأي-ب');
    $test->set('status', 'done')->assertSee('رأي-ب')->assertDontSee('رأي-أ');
    $test->set('status', 'in_progress')->assertDontSee('رأي-أ')->assertDontSee('رأي-ب');

    // قيمة مجهولة من الرابط تُهمَل فلا تُفرغ الشاشة
    $test->set('status', 'bogus')->assertSee('رأي-أ')->assertSee('رأي-ب')->assertSet('status', '');
});

it('يفتح الرأي ويكتب إجراءً فتتغيّر حالته ويظهر في السجل', function () {
    $gov    = Governorate::factory()->create();
    $rating = pageRating($gov, 'ملاحظة');
    $user   = pageUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);

    $test = Livewire::actingAs($user)->test(Opinions::class)
        ->call('toggleRow', 'rating', $rating->id)
        ->assertSee(__('home.fr_actions_save'))
        ->set('actionBody', 'تواصلنا مع المقر')
        ->set('actionStatus', 'in_progress')
        ->call('saveAction')
        ->assertHasNoErrors()
        ->assertSet('actionBody', '')
        ->assertSee('تواصلنا مع المقر');

    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('in_progress');

    $test->set('actionBody', 'تم الحل')->set('actionStatus', 'done')->call('saveAction');
    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('done')
        ->and(OpinionAction::count())->toBe(2);
});

it('الإجراء الفارغ يُرفض برسالة ولا تتغيّر الحالة', function () {
    $gov    = Governorate::factory()->create();
    $rating = pageRating($gov, 'ملاحظة');
    $user   = pageUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);

    Livewire::actingAs($user)->test(Opinions::class)
        ->call('toggleRow', 'rating', $rating->id)
        ->set('actionStatus', 'done')->set('actionBody', '   ')
        ->call('saveAction')
        ->assertHasErrors(['body']);

    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('new');
});

it('القارئ يرى السجل بلا نموذج ولا يكتب ولو أرسل الطلب بنفسه', function () {
    $gov    = Governorate::factory()->create();
    $rating = pageRating($gov, 'ملاحظة');
    $writer = pageUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    OpinionActions::record($writer, 'rating', $rating->id, 'إجراء-سابق', 'in_progress');

    $reader = pageUser([FeedbackAccess::OPINIONS], $gov);

    Livewire::actingAs($reader)->test(Opinions::class)
        ->call('toggleRow', 'rating', $rating->id)
        ->assertSee('إجراء-سابق')
        ->assertDontSee(__('home.fr_actions_save'))
        ->set('actionBody', 'تسلل')->call('saveAction')
        ->assertForbidden();

    expect(OpinionAction::count())->toBe(1);
});

it('مفتاح رأي مدسوس أو رأيٌ خارج محافظات المستخدم لا يُكتب عليه', function () {
    $gov    = Governorate::factory()->create();
    $other  = pageRating(Governorate::factory()->create(), 'غريب');
    $user   = pageUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);

    // كل محاولة بمكوّنٍ جديد: بعد الرفض يصير سجلّ الطلب غير صالح للاستكمال
    $try = fn (string $key) => Livewire::actingAs($user)->test(Opinions::class)
        ->set('openKey', $key)->set('actionBody', 'تسلل')->call('saveAction');

    $try('rating:'.$other->id)->assertForbidden();
    $try('nonsense:1')->assertNotFound();
    $try('rating:abc')->assertNotFound();

    expect(OpinionAction::count())->toBe(0);
});
