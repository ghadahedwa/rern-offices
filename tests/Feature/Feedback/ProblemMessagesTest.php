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
 * «الإبلاغ عن مشكلة» — نوعٌ على جدول الرسائل: الهوية والمقر إلزاميان، بلا خانة موظف،
 * والنتائج **للسوبر أدمن وحده** (قرار العميل).
 */
function problemForm(Office $office, string $type = 'problem', array $overrides = [])
{
    $values = $overrides + [
        'name'        => 'مواطن مُبلِّغ',
        'national_id' => '29001010101234',
        'phone'       => '01012345678',
        'body'        => 'تعطّل جهاز الدور طوال اليوم.',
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

function problemAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

it('الصفحة الرئيسية فيها كارت الإبلاغ عن مشكلة وفورمه يفتح', function () {
    $this->get(route('feedback'))
        ->assertSee(route('feedback.message', 'problem'))
        ->assertSee('التأخير أو تعطّل الخدمة أو أي مشكلة واجهتك داخل أحد المقرات.');
    // خانة المشكلة تظهر بعد اختيار المقر — وقبلها سطر الإرشاد
    $this->get(route('feedback.message', 'problem'))->assertOk()
        ->assertSee('أدخل بياناتك واختر المحافظة والمقر لكتابة المشكلة.');
});

it('يحفظ البلاغ بنوعه ومقره بلا خانة موظف، والهوية إلزامية', function () {
    $office = Office::factory()->public()->create();

    problemForm($office, overrides: ['name' => ''])->call('submit')->assertHasErrors('name');
    problemForm($office)->assertDontSee('اسم الموظف')->call('submit')->assertHasNoErrors()->assertSet('submitted', true);

    $msg = FeedbackMessage::sole();
    expect($msg->type)->toBe('problem')
        ->and($msg->office_id)->toBe($office->id)
        ->and($msg->governorate_id)->toBe($office->governorate_id)
        ->and($msg->employee_name)->toBeNull();
});

it('قفل الأسبوع للبلاغ وحده: الشكر في المقر نفسه لا يحجبه — وبلاغٌ ثانٍ محجوب', function () {
    $office = Office::factory()->public()->create();

    problemForm($office, 'thanks')->call('submit')->assertSet('submitted', true);
    problemForm($office)->assertSet('gateBlocked', false)->call('submit')->assertSet('submitted', true);
    problemForm($office)->assertSet('gateBlocked', true);

    expect(FeedbackMessage::ofType('problem')->count())->toBe(1);
});

it('شاشة البلاغات للسوبر أدمن وحده — صاحب العرض والتصدير لا يراها', function () {
    $gov = Governorate::factory()->create();
    $viewer = User::factory()->create();
    $viewer->givePermissionTo([FeedbackAccess::VIEW, FeedbackAccess::EXPORT, FeedbackAccess::DELETE]);
    $viewer->governorates()->sync([$gov->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($viewer)->get(route('feedback-results.messages', 'problem'))->assertForbidden();
    $this->actingAs($viewer)->get(route('feedback-results.messages.pdf', 'problem'))->assertForbidden();
    $this->actingAs($viewer)->get(route('feedback-results.dashboard'))
        ->assertDontSee(route('feedback-results.messages', 'problem'));
});

it('السوبر أدمن يرى البلاغات بمقرها ويصدّرها، ولا تختلط بغيرها', function () {
    $office = Office::factory()->public()->create(['name' => 'مكتب توثيق الاختبار']);
    FeedbackMessage::factory()->create(['office_id' => $office->id, 'type' => 'problem', 'employee_name' => null, 'body' => 'تعطّل جهاز الدور']);
    FeedbackMessage::factory()->create(['office_id' => $office->id, 'type' => 'thanks', 'body' => 'شكراً للموظف']);
    $admin = problemAdmin();

    Livewire::actingAs($admin)->test(Messages::class, ['messageType' => 'problem'])
        ->assertDontSee('تعطّل جهاز الدور')->assertSee('مكتب توثيق الاختبار')   // النص في «آراء المواطنين» وحدها
        ->assertViewHas('messages', fn ($m) => $m->total() === 1);   // ولا تختلط بغيرها

    $response = $this->actingAs($admin)->get(route('feedback-results.messages.pdf', 'problem'));
    $response->assertOk();
    expect($response->getContent())->toStartWith('%PDF');

    $this->actingAs($admin)->get(route('feedback-results.dashboard'))
        ->assertSee(route('feedback-results.messages', 'problem'));
});

it('نوع البلاغ في فلتر المحاولات المرفوضة', function () {
    $this->actingAs(problemAdmin())->get(route('feedback-results.rejected'))
        ->assertSee('<option value="problem">'.__('home.fr_type_problem').'</option>', false);
});
