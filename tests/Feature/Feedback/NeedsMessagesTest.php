<?php

use App\Livewire\Feedback\Message;
use App\Livewire\FeedbackResults\Messages;
use App\Models\FeedbackMessage;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/**
 * «اقتراح من أصحاب الهمم» — النوع الثاني على جدول الرسائل. الهوية والمقر إلزاميان،
 * والنتائج **للسوبر أدمن وحده** (النص قد يكشف إعاقة صاحبه مع هويته).
 */
function needsForm(Office $office, string $type = 'needs', array $overrides = [])
{
    $values = $overrides + [
        'name'        => 'مواطن من أصحاب الهمم',
        'national_id' => '29001010101234',
        'phone'       => '01012345678',
        'body'        => 'أحتاج منحدراً عند مدخل المقر.',
    ];
    if ($type === 'thanks') {
        $values += ['employee_name' => 'أحمد محمود'];
    }

    $component = Livewire::test(Message::class, ['messageType' => $type])
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id);
    foreach ($values as $key => $value) {
        $component->set($key, $value);
    }

    return $component;
}

function needsUser(array $abilities, array $governorates = []): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($abilities);
    $user->governorates()->sync(collect($governorates)->pluck('id')->all());
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function needsAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

it('الصفحة الرئيسية فيها كارت أصحاب الهمم وفورمه يفتح', function () {
    $this->get(route('feedback'))->assertSee(route('feedback.message', 'needs'))->assertSee('اقتراح من أصحاب الهمم');
    $this->get(route('feedback.message', 'needs'))->assertOk()->assertSee('أصحاب الهمم');
});

it('يحفظ الاحتياجات بنوعها بلا خانة موظف، والهوية إلزامية', function () {
    $office = Office::factory()->public()->create();

    needsForm($office, overrides: ['phone' => ''])->call('submit')->assertHasErrors('phone');
    needsForm($office)->assertDontSee('اسم الموظف')->call('submit')->assertHasNoErrors()->assertSet('submitted', true);

    $msg = FeedbackMessage::sole();
    expect($msg->type)->toBe('needs')->and($msg->employee_name)->toBeNull()
        ->and($msg->governorate_id)->toBe($office->governorate_id);
});

it('قفل الأسبوع لكل نوع: الشكر لا يحجب الاحتياجات في المقر نفسه — والعكس', function () {
    $office = Office::factory()->public()->create();

    needsForm($office, 'thanks')->call('submit')->assertSet('submitted', true);
    needsForm($office)->assertSet('gateBlocked', false)->call('submit')->assertSet('submitted', true);

    // وكلٌّ منهما يحجب نوعه وحده
    needsForm($office)->assertSet('gateBlocked', true);
    needsForm($office, 'thanks')->assertSet('gateBlocked', true);
    expect(FeedbackMessage::count())->toBe(2);
});

it('شاشة الاحتياجات للسوبر أدمن وحده — صاحب العرض يرى الشكر ولا يراها', function () {
    $gov = Governorate::factory()->create();
    $viewer = needsUser([FeedbackAccess::VIEW, FeedbackAccess::EXPORT, FeedbackAccess::DELETE], [$gov]);

    $this->actingAs($viewer)->get(route('feedback-results.messages', 'needs'))->assertForbidden();
    $this->actingAs($viewer)->get(route('feedback-results.messages.pdf', 'needs'))->assertForbidden();
    $this->actingAs($viewer)->get(route('feedback-results.messages', 'thanks'))->assertOk();

    $this->actingAs($viewer)->get(route('feedback-results.dashboard'))
        ->assertSee(route('feedback-results.messages', 'thanks'))
        ->assertDontSee(route('feedback-results.messages', 'needs'));
});

it('السوبر أدمن يرى الاحتياجات ويصدّرها، ولا تختلط بالشكر', function () {
    $office = Office::factory()->public()->create();
    FeedbackMessage::factory()->create(['office_id' => $office->id, 'type' => 'needs', 'employee_name' => null, 'body' => 'أحتاج منحدراً']);
    FeedbackMessage::factory()->create(['office_id' => $office->id, 'type' => 'thanks', 'body' => 'شكراً للموظف']);

    $admin = needsAdmin();

    Livewire::actingAs($admin)->test(Messages::class, ['messageType' => 'needs'])
        ->assertDontSee('أحتاج منحدراً')   // النص في «آراء المواطنين» وحدها
        ->assertViewHas('messages', fn ($m) => $m->total() === 1)   // ولا تختلط بالشكر
        ->assertDontSee(__('home.fr_msg_employee'));

    $response = $this->actingAs($admin)->get(route('feedback-results.messages.pdf', 'needs'));
    $response->assertOk();
    expect($response->getContent())->toStartWith('%PDF');

    $this->actingAs($admin)->get(route('feedback-results.dashboard'))
        ->assertSee(route('feedback-results.messages', 'needs'));
});

it('نوع الاحتياجات في فلتر المحاولات المرفوضة', function () {
    // الخيار نفسه لا الاسم — «أصحاب الهمم» في القائمة الجانبية أيضاً
    $this->actingAs(needsAdmin())->get(route('feedback-results.rejected'))
        ->assertSee('<option value="needs">'.__('home.fr_type_needs').'</option>', false);
});
