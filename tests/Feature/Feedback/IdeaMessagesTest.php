<?php

use App\Livewire\Feedback\Message;
use App\Livewire\Feedback\Suggestion;
use App\Livewire\FeedbackResults\Messages;
use App\Models\FeedbackMessage;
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
 * «فكرة لتطوير الخدمات» — اختيارٌ داخل «تقديم اقتراح» **بلا مقر**: فكرة للجمهورية كلها.
 * الهوية إلزامية، والقفل فكرةٌ واحدة في الأسبوع، والنتائج للسوبر أدمن وحده.
 */
function ideaForm(string $device = 'cccccccccccccccccccccccccccccccc', array $overrides = [])
{
    $component = Livewire::withCookies([FeedbackDevice::COOKIE => $device])
        ->test(Message::class, ['messageType' => 'idea']);

    foreach ($overrides + [
        'name'        => 'مواطن صاحب فكرة',
        'national_id' => '29001010101234',
        'phone'       => '01012345678',
        'body'        => 'حجز موعد التوثيق إلكترونياً لكل المقرات.',
    ] as $key => $value) {
        $component->set($key, $value);
    }

    return $component;
}

function ideaAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

it('«تقديم اقتراح» خطوته الأولى نوع الاقتراح وحده — بلا اختيارٍ مسبق ولا بيانات', function () {
    $this->get(route('feedback.suggestion'))->assertOk()
        ->assertSee('اختر نوع الاقتراح')
        ->assertSee(route('feedback.message', 'idea'))
        ->assertDontSeeHtml('wire:model.live="governorate_id"')
        ->assertDontSee('تغيير نوع الاقتراح');

    // «اقتراح لمقر» يفتح البيانات والمقر في الصفحة نفسها، ومعها رابط تغيير النوع
    Livewire::test(Suggestion::class)
        ->call('chooseOffice')
        ->assertSet('kind', 'office')
        ->assertSeeHtml('wire:model.live="governorate_id"')
        ->assertSee('تغيير نوع الاقتراح');

    // والرابط يحمل الاختيار (زرّ «رجوع» في المتصفح) — وقيمةٌ غريبة فيه تعيد للخطوة الأولى
    $this->get(route('feedback.suggestion', ['kind' => 'office']))->assertSeeHtml('wire:model.live="governorate_id"');
    $this->get(route('feedback.suggestion', ['kind' => 'idea']))->assertSee('اختر نوع الاقتراح')
        ->assertDontSeeHtml('wire:model.live="governorate_id"');
});

it('الوصول بزرّ الانتقال بين الفورمات يتخطّى خطوة النوع (المقر معروف)', function () {
    $office = Office::factory()->public()->create();
    session()->put('feedback.carry', ['governorate_id' => $office->governorate_id, 'office_id' => $office->id]);

    $this->get(route('feedback.suggestion', ['resume' => 1]))
        ->assertDontSee('اختر نوع الاقتراح')
        ->assertSeeHtml('wire:model.live="governorate_id"');
});

it('صفحة الفكرة بلا محافظة ولا مقر، وفيها تغيير نوع الاقتراح', function () {
    $this->get(route('feedback.message', 'idea'))->assertOk()
        ->assertSee('فكرة لتطوير الخدمات')
        ->assertSee('تغيير نوع الاقتراح')
        ->assertSee(route('feedback.suggestion'))
        ->assertSee('اكتب فكرتك')                                   // النص ظاهر بلا اختيار مقر
        ->assertDontSeeHtml('wire:model.live="governorate_id"');

    // وكارت الاقتراح في الرئيسية يقول إن الفكرة العامة مكانها هنا
    $this->get(route('feedback'))->assertSee('أو فكرة عامة لتطوير الخدمات');
});

it('يحفظ الفكرة بلا مقر — ومقرٌّ مدسوس من المتصفح لا يُحفظ — والهوية إلزامية', function () {
    $office = Office::factory()->public()->create();

    ideaForm(overrides: ['national_id' => ''])->call('submit')->assertHasErrors('national_id');

    ideaForm()->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)
        ->call('submit')->assertHasNoErrors()->assertSet('submitted', true);

    $idea = FeedbackMessage::sole();
    expect($idea->type)->toBe('idea')
        ->and($idea->office_id)->toBeNull()
        ->and($idea->governorate_id)->toBeNull();
});

it('فكرة واحدة في الأسبوع: الحجب يظهر من فتح الصفحة، ولا تحجب أنواعاً أخرى ولا تُحجب بها', function () {
    $office = Office::factory()->public()->create();
    $device = 'dddddddddddddddddddddddddddddddd';

    // رسالة شكر بمقر من الجهاز نفسه لا تحجب الفكرة
    Livewire::withCookies([FeedbackDevice::COOKIE => $device])
        ->test(Message::class, ['messageType' => 'thanks'])
        ->set('name', 'مواطن')->set('national_id', '29001010101234')->set('phone', '01012345678')
        ->set('governorate_id', $office->governorate_id)->set('office_id', $office->id)
        ->set('employee_name', 'أحمد')->set('body', 'شكراً')
        ->call('submit')->assertSet('submitted', true);

    ideaForm($device)->assertSet('gateBlocked', false)->call('submit')->assertSet('submitted', true);

    // الجهاز نفسه: محجوب لحظة الفتح — قبل أن يكتب شيئاً
    Livewire::withCookies([FeedbackDevice::COOKIE => $device])
        ->test(Message::class, ['messageType' => 'idea'])
        ->assertSet('gateBlocked', true);

    // جهاز آخر بالرقم القومي نفسه محجوب أيضاً عند الإرسال
    ideaForm('eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee')->call('submit')->assertSet('submitted', false)->assertSet('gateBlocked', true);

    expect(FeedbackMessage::ofType('idea')->count())->toBe(1);
});

it('شاشة أفكار التطوير للسوبر أدمن وحده', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo([FeedbackAccess::VIEW, FeedbackAccess::EXPORT]);
    $viewer->governorates()->sync([Governorate::factory()->create()->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($viewer)->get(route('feedback-results.messages', 'idea'))->assertForbidden();
    $this->actingAs($viewer)->get(route('feedback-results.messages.pdf', 'idea'))->assertForbidden();

    $this->actingAs(ideaAdmin())->get(route('feedback-results.dashboard'))
        ->assertSee(route('feedback-results.messages', 'idea'));
});

it('الشاشة بلا فلتري المحافظة والمقر، و?gov= من الرابط لا يُفرغها', function () {
    $gov = Governorate::factory()->create();
    FeedbackMessage::factory()->create(['type' => 'idea', 'office_id' => null, 'governorate_id' => null, 'employee_name' => null, 'body' => 'فكرة الحجز الإلكتروني']);

    $this->actingAs(ideaAdmin())->get(route('feedback-results.messages', ['messageType' => 'idea', 'gov' => $gov->id]))
        ->assertOk()
        ->assertDontSee('فكرة الحجز الإلكتروني')   // النص في «آراء المواطنين» وحدها
        ->assertSee(__('home.fr_msg_idea_scope'))
        ->assertDontSee(__('home.fr_all_governorates'));
});

it('Excel والـPDF بلا عمودي المحافظة والمقر', function () {
    FeedbackMessage::factory()->create(['type' => 'idea', 'office_id' => null, 'governorate_id' => null, 'employee_name' => null, 'body' => 'فكرة الحجز الإلكتروني']);
    $admin = ideaAdmin();

    $export = Livewire::actingAs($admin)->test(Messages::class, ['messageType' => 'idea'])->instance()->excelExport();
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
    $rows = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($path)->getSheet(0)->toArray();
    unlink($path);

    // بلا عمودي المحافظة والمقر ولا نص الرسالة (يُقرأ من «آراء المواطنين» وحدها)
    expect($rows[0])->toBe([__('home.fr_date')])
        ->and(collect($rows)->flatten()->implode('|'))->not->toContain('فكرة الحجز الإلكتروني');

    $response = $this->actingAs($admin)->get(route('feedback-results.messages.pdf', 'idea'));
    $response->assertOk();
    expect($response->getContent())->toStartWith('%PDF');
});

it('نوع فكرة التطوير في فلتر المحاولات المرفوضة', function () {
    $this->actingAs(ideaAdmin())->get(route('feedback-results.rejected'))
        ->assertSee('<option value="idea">'.__('home.fr_type_idea').'</option>', false);
});
