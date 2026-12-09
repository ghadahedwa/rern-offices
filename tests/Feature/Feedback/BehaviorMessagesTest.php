<?php

use App\Livewire\Feedback\Message;
use App\Livewire\FeedbackResults\Messages;
use App\Models\FeedbackMessage;
use App\Models\FeedbackRejectedAttempt;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use App\Support\FeedbackDevice;
use App\Support\FeedbackResults\FeedbackAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/**
 * «الإبلاغ عن سلوك غير لائق» — بلاغٌ بسرية: الهوية واسم الموظف اختياريان، والمقر إلزامي،
 * و**لا IP ولا متصفح ولا بصمة جهاز** مع البلاغ ولا مع رفضه. للسوبر أدمن وحده.
 */
function behaviorForm(Office $office, array $values = [])
{
    $component = Livewire::withCookies([FeedbackDevice::COOKIE => 'ffffffffffffffffffffffffffffffff'])
        ->test(Message::class, ['messageType' => 'behavior'])
        ->set('governorate_id', $office->governorate_id)
        ->set('office_id', $office->id);

    // الهاتف والرقم القومي إلزاميان (2026-12-06) — والاسم اختياري
    foreach ($values + ['phone' => '01011111111', 'national_id' => '29001010101234', 'body' => 'طُلب مني مبلغ غير مستحق لإنهاء المعاملة.'] as $key => $value) {
        $component->set($key, $value);
    }

    return $component;
}

function behaviorAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

it('الصفحة الرئيسية فيها الكارت، والفورم يطلب الهاتف ويقول إنه سرّي', function () {
    $this->get(route('feedback'))
        ->assertSee(route('feedback.message', 'behavior'))
        ->assertSee('مع إمكانية الإبلاغ بسرية');

    $this->get(route('feedback.message', 'behavior'))->assertOk()
        ->assertSee('لا يطّلع عليها إلا مدير النظام')
        ->assertDontSee('<strong>مطلوب</strong>', false);   // لا تنويه إلزام (قرار العميل)
});

it('البلاغ بالهاتف وحده يُحفظ بلا IP ولا متصفح ولا بصمة جهاز — والمقر والهاتف إلزاميان', function () {
    $office = Office::factory()->public()->create();

    Livewire::test(Message::class, ['messageType' => 'behavior'])
        ->set('body', 'نص')->call('submit')->assertHasErrors(['office_id', 'phone']);

    behaviorForm($office)->call('submit')->assertHasNoErrors()->assertSet('submitted', true);

    $msg = FeedbackMessage::sole();
    expect($msg->type)->toBe('behavior')
        ->and($msg->phone)->toBe('01011111111')
        ->and($msg->name)->toBeNull()
        ->and($msg->employee_name)->toBeNull()
        ->and($msg->ip_address)->toBeNull()
        ->and($msg->user_agent)->toBeNull()
        ->and($msg->device_token)->toBeNull();
});

it('بالهوية واسم الموظف يُحفظان — وما زال بلا IP ولا بصمة', function () {
    $office = Office::factory()->public()->create();

    behaviorForm($office, [
        'name' => 'مواطن', 'national_id' => '29001010101234', 'phone' => '01012345678', 'employee_name' => 'موظف الشباك ٣',
    ])->call('submit')->assertSet('submitted', true);

    $msg = FeedbackMessage::sole();
    expect($msg->national_id)->toBe('29001010101234')
        ->and($msg->employee_name)->toBe('موظف الشباك ٣')
        ->and($msg->ip_address)->toBeNull()
        ->and($msg->device_token)->toBeNull();
});

it('القفل برقم الهاتف لا ببصمة الجهاز — الهاتف نفسه يُقفل أسبوعاً وغيره لا', function () {
    $office = Office::factory()->public()->create();

    behaviorForm($office)->call('submit')->assertSet('submitted', true);
    behaviorForm($office)->assertSet('gateBlocked', true);
    // الرقم القومي نفسه يُقفل أيضاً ولو تغيّر الهاتف — والهاتف نفسه ولو تغيّر الرقم القومي
    behaviorForm($office, ['phone' => '01022222222'])->assertSet('gateBlocked', true);
    behaviorForm($office, ['national_id' => '29505050201234'])->assertSet('gateBlocked', true);
    behaviorForm($office, ['phone' => '01022222222', 'national_id' => '29505050201234'])->assertSet('gateBlocked', false)
        ->call('submit')->assertSet('submitted', true);

    expect(FeedbackMessage::ofType('behavior')->count())->toBe(2);
});

it('رفض البلاغ يُسجَّل بلا IP ولا متصفح ولا بصمة جهاز', function () {
    $office = Office::factory()->public()->create();
    $identified = ['national_id' => '29001010101234'];

    behaviorForm($office, $identified)->call('submit');
    behaviorForm($office, $identified)->call('submit');            // تكرار
    behaviorForm($office, ['website' => 'bot'])->call('submit');   // honeypot

    $rejections = FeedbackRejectedAttempt::where('type', 'behavior')->get();
    expect($rejections->pluck('reason')->unique()->sort()->values()->all())->toBe(['duplicate_window', 'honeypot'])
        ->and($rejections->pluck('ip_address')->filter()->all())->toBe([])
        ->and($rejections->pluck('user_agent')->filter()->all())->toBe([])
        ->and($rejections->pluck('device_token')->filter()->all())->toBe([]);
});

it('شاشة البلاغات عن السلوك للسوبر أدمن وحده، وتفاصيلها بلا سطر IP', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo([FeedbackAccess::VIEW, FeedbackAccess::EXPORT]);
    $viewer->governorates()->sync([Governorate::factory()->create()->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($viewer)->get(route('feedback-results.messages', 'behavior'))->assertForbidden();
    $this->actingAs($viewer)->get(route('feedback-results.messages.pdf', 'behavior'))->assertForbidden();

    $msg = FeedbackMessage::factory()->create(['type' => 'behavior', 'body' => 'طلب مبلغ', 'ip_address' => null, 'device_token' => null]);
    $admin = behaviorAdmin();

    Livewire::actingAs($admin)->test(Messages::class, ['messageType' => 'behavior'])
        ->assertDontSee('طلب مبلغ')   // نص الرسالة يُقرأ من «آراء المواطنين» وحدها (2026-12-09)
        ->call('toggle', $msg->id)
        ->assertSee(__('home.fr_msg_text_moved'))
        ->assertSee(__('home.fr_msg_confidential_note'))
        ->assertDontSee(__('home.fr_ip').':');

    expect($this->actingAs($admin)->get(route('feedback-results.messages.pdf', 'behavior'))->getContent())->toStartWith('%PDF');
});

it('نوع البلاغ عن سلوك في فلتر المحاولات المرفوضة', function () {
    $this->actingAs(behaviorAdmin())->get(route('feedback-results.rejected'))
        ->assertSee('<option value="behavior">'.__('home.fr_type_behavior').'</option>', false);
});
