<?php

use App\Exports\FeedbackOpinionsExport;
use App\Livewire\FeedbackResults\Opinions;
use App\Models\FeedbackMessage;
use App\Models\FeedbackRating;
use App\Models\FeedbackSuggestion;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\SuggestionTopic;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** «آراء المواطنين»: كل نصٍّ حر في تاب بمصدره، بالمواطن والمقر والرأي المكتوب. */
function opinionsUser(array $abilities, array $governorates): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($abilities);
    $user->governorates()->sync(collect($governorates)->pluck('id')->all());
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function opinionsAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

function opinionsOffice(?Governorate $gov = null): Office
{
    return Office::factory()->public()->create(['governorate_id' => ($gov ?? Governorate::factory()->create())->id]);
}

function opinionsSheet(object $export): array
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
    $rows = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($path)->getSheet(0)->toArray();
    unlink($path);

    return $rows;
}

it('كل تاب فيه نصوص مصدره وحده بالرأي المكتوب والمقر والمحافظة', function () {
    $gov    = Governorate::factory()->create(['name' => 'المنوفية']);
    $office = opinionsOffice($gov);
    FeedbackRating::factory()->create(['office_id' => $office->id, 'name' => 'منى سالم', 'notes' => 'الموظف متعاون جداً']);
    FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'name' => 'حسن علي', 'other_suggestion' => 'زيادة عدد الشبابيك']);

    $test = Livewire::actingAs(opinionsAdmin())->test(Opinions::class);

    // أول تاب «التقييمات» (لا «الكل»)
    $test->assertSet('type', '')->assertViewHas('active', 'rating')
        ->assertSee('الموظف متعاون جداً')->assertSee('منى سالم')->assertSee($office->name)->assertSee('المنوفية')
        ->assertDontSee('زيادة عدد الشبابيك')
        ->assertViewHas('rows', fn ($rows) => $rows->total() === 1);

    $test->set('type', 'suggestion')
        ->assertSee('زيادة عدد الشبابيك')->assertSee('حسن علي')->assertDontSee('الموظف متعاون جداً');
});

it('يعرض الصفوف بلا نص مكتوب أيضاً، والمقترح بعناوينه المختارة', function () {
    $office = opinionsOffice();
    FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => null]);
    $suggestion = FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => null]);
    $domain     = \App\Models\SuggestionDomain::create(['key' => 'd', 'name' => 'مجال', 'order' => 1]);
    $topic      = SuggestionTopic::create(['suggestion_domain_id' => $domain->id, 'key' => 't', 'name' => 'توفير أماكن انتظار', 'order' => 1]);
    $suggestion->topics()->attach($topic->id);

    $test = Livewire::actingAs(opinionsAdmin())->test(Opinions::class);

    $test->assertViewHas('rows', fn ($rows) => $rows->total() === 1)->assertSee(__('home.fr_no_text'));

    $test->set('type', 'suggestion')
        ->assertViewHas('rows', fn ($rows) => $rows->total() === 1)->assertSee($topic->name);
});

it('يفلتر بالتاب والفترة، والتاب المدسوس يسقط إلى أول تاب', function () {
    $office = opinionsOffice();
    $this->travelTo(CarbonImmutable::parse('2026-03-10 10:00'));
    FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'تقييم مارس']);
    $this->travelTo(CarbonImmutable::parse('2026-05-10 10:00'));
    FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'تقييم مايو']);
    FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => 'اقتراح مايو']);

    $test = Livewire::actingAs(opinionsAdmin())->test(Opinions::class);

    $test->set('type', 'rating')
        ->assertSee('تقييم مايو')->assertDontSee('اقتراح مايو');

    $test->set('type', 'suggestion')
        ->assertSee('اقتراح مايو')->assertDontSee('تقييم مايو');

    $test->set('type', 'rating')->set('from', '2026-05-01')->set('to', '2026-05-31')
        ->assertSee('تقييم مايو')->assertDontSee('تقييم مارس');

    // تابٌ مدسوس في الرابط = أول تاب لا جدولٌ فارغ
    $test->set('from', '')->set('to', '')->set('type', 'x')
        ->assertViewHas('active', 'rating')
        ->assertViewHas('rows', fn ($rows) => $rows->total() === 2);
});

it('يقصر الآراء على محافظات المستخدم', function () {
    $mine  = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    FeedbackRating::factory()->create(['office_id' => opinionsOffice($mine)->id, 'notes' => 'رأي محافظتي']);
    FeedbackSuggestion::factory()->create(['office_id' => opinionsOffice($other)->id, 'other_suggestion' => 'رأي محافظة أخرى']);

    Livewire::actingAs(opinionsUser([FeedbackAccess::VIEW], [$mine]))->test(Opinions::class)
        ->assertSee('رأي محافظتي')
        ->assertDontSee('رأي محافظة أخرى');
});

it('يستبعد المحذوف (السلة)', function () {
    $office = opinionsOffice();
    FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'رأي محذوف'])->delete();

    Livewire::actingAs(opinionsAdmin())->test(Opinions::class)->assertDontSee('رأي محذوف');
});

it('يحجب الشاشة عمّن لا feedback.view له، والـPDF عمّن لا feedback.export له', function () {
    $gov = Governorate::factory()->create();

    $this->actingAs(opinionsUser([FeedbackAccess::REJECTED], [$gov]))
        ->get(route('feedback-results.opinions'))->assertForbidden();

    $this->actingAs(opinionsUser([FeedbackAccess::VIEW], [$gov]))
        ->get(route('feedback-results.opinions.pdf'))->assertForbidden();
});

it('ملف Excel بالرأي المكتوب، وبيانات المواطن فيه بالخانة وحدها', function () {
    $office = opinionsOffice();
    FeedbackRating::factory()->create(['office_id' => $office->id, 'name' => 'منى سالم', 'notes' => 'رأي في الملف']);

    $component = Livewire::actingAs(opinionsAdmin())->test(Opinions::class);

    $closed = opinionsSheet($component->instance()->excelExport());
    expect(collect($closed)->flatten()->all())->toContain('رأي في الملف')->not->toContain('منى سالم');

    $component->set('exportPersonal', true);
    $open = opinionsSheet($component->instance()->excelExport());
    expect(collect($open)->flatten()->all())->toContain('منى سالم')->toContain($office->name);
});

it('يولّد الـPDF بفلاتر الشاشة', function () {
    $office = opinionsOffice();
    FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'رأي']);

    $response = $this->actingAs(opinionsAdmin())
        ->get(route('feedback-results.opinions.pdf', ['type' => 'rating', 'personal' => 1]));

    $response->assertOk();
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('تابٌ مدسوس في رابط الـPDF يسقط إلى أول تاب لا عنواناً بمفتاح لغة مفقود', function () {
    FeedbackRating::factory()->create(['office_id' => opinionsOffice()->id, 'notes' => 'رأي']);

    $captured = null;
    \Illuminate\Support\Facades\View::composer('print.feedback-opinions-pdf', function ($view) use (&$captured) {
        $captured = $view->getData()['type'];
    });

    $this->actingAs(opinionsAdmin())
        ->get(route('feedback-results.opinions.pdf', ['type' => 'xyz']))
        ->assertOk();

    expect($captured)->toBe('rating');
});

/* ===================== التابات الثمانية (2026-12-09) ===================== */

it('السوبر أدمن وصاحب feedback.opinions يريان التابات الثمانية، وصاحب «عرض النتائج» الأربعة العادية فقط', function () {
    $gov = Governorate::factory()->create();

    Livewire::actingAs(opinionsAdmin())->test(Opinions::class)
        ->assertViewHas('tabs', FeedbackAccess::OPINION_TABS);

    Livewire::actingAs(opinionsUser([FeedbackAccess::OPINIONS], [$gov]))->test(Opinions::class)
        ->assertViewHas('tabs', FeedbackAccess::OPINION_TABS);

    Livewire::actingAs(opinionsUser([FeedbackAccess::VIEW], [$gov]))->test(Opinions::class)
        ->assertViewHas('tabs', ['rating', 'suggestion', 'digital', 'thanks']);
});

it('البلاغ الحسّاس لا يُفتح برابط لمن لا يفتح تابه — يسقط إلى أول تاب', function () {
    $gov = Governorate::factory()->create();
    $office = opinionsOffice($gov);
    FeedbackMessage::factory()->create(['type' => 'behavior', 'office_id' => $office->id, 'body' => 'بلاغ سلوك سرّي']);

    Livewire::actingAs(opinionsUser([FeedbackAccess::VIEW], [$gov]))->test(Opinions::class)
        ->set('type', 'behavior')
        ->assertViewHas('active', 'rating')->assertDontSee('بلاغ سلوك سرّي');

    Livewire::actingAs(opinionsUser([FeedbackAccess::OPINIONS], [$gov]))->test(Opinions::class)
        ->set('type', 'behavior')
        ->assertViewHas('active', 'behavior')->assertSee('بلاغ سلوك سرّي');
});

it('تاب الرسائل يعرض نصّها واسم الموظف في الإشادة، ويقصرها على محافظات المستخدم', function () {
    $mine = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    FeedbackMessage::factory()->create(['type' => 'thanks', 'office_id' => opinionsOffice($mine)->id, 'body' => 'شكراً للموظفة سارة', 'employee_name' => 'سارة يوسف']);
    FeedbackMessage::factory()->create(['type' => 'thanks', 'office_id' => opinionsOffice($other)->id, 'body' => 'شكر محافظة أخرى']);
    // رسالة من نوعٍ آخر لا تظهر في تاب الإشادة
    FeedbackMessage::factory()->create(['type' => 'problem', 'office_id' => opinionsOffice($mine)->id, 'body' => 'مشكلة في الشباك']);

    Livewire::actingAs(opinionsUser([FeedbackAccess::OPINIONS], [$mine]))->test(Opinions::class)
        ->set('type', 'thanks')
        ->assertSee('شكراً للموظفة سارة')->assertSee('سارة يوسف')
        ->assertDontSee('شكر محافظة أخرى')->assertDontSee('مشكلة في الشباك');
});

it('أفكار التطوير بلا محافظة يراها صاحب الصلاحية كلها ولو كانت له محافظات', function () {
    FeedbackMessage::factory()->create(['type' => 'idea', 'office_id' => null, 'governorate_id' => null, 'employee_name' => null, 'body' => 'فكرة للجمهورية']);

    Livewire::actingAs(opinionsUser([FeedbackAccess::OPINIONS], [Governorate::factory()->create()]))->test(Opinions::class)
        ->set('type', 'idea')->assertSee('فكرة للجمهورية')
        ->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
});

it('تاب الخدمات الإلكترونية يعرض النصّين الحرّين لمن كتب نصاً وحده، كلٌّ بنوعه', function () {
    $office = opinionsOffice();
    \App\Models\FeedbackDigitalRating::factory()->create(['office_id' => $office->id, 'q204' => 'الموقع بطيء', 'q210' => 'لا أعرف المنصة']);
    \App\Models\FeedbackDigitalRating::factory()->create(['office_id' => $office->id, 'q204' => null, 'q210' => 'سبب فقط']);
    \App\Models\FeedbackDigitalRating::factory()->create(['office_id' => $office->id, 'q204' => '', 'q210' => null]);   // بلا نص: لا يظهر

    Livewire::actingAs(opinionsAdmin())->test(Opinions::class)
        ->set('type', 'digital')
        ->assertViewHas('rows', fn ($rows) => $rows->total() === 3)
        ->assertSee('الموقع بطيء')->assertSee('لا أعرف المنصة')->assertSee('سبب فقط')
        ->assertSee(__('home.fr_type_digital_problem'))->assertSee(__('home.fr_type_digital_reason'));
});

it('صاحب feedback.opinions وحده يفتح PDF الآراء بتابه، وبلا feedback.export لا', function () {
    $gov = Governorate::factory()->create();
    FeedbackMessage::factory()->create(['type' => 'needs', 'office_id' => opinionsOffice($gov)->id, 'body' => 'احتياج في الملف']);

    $this->actingAs(opinionsUser([FeedbackAccess::OPINIONS], [$gov]))
        ->get(route('feedback-results.opinions.pdf', ['type' => 'needs']))->assertForbidden();

    $response = $this->actingAs(opinionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::EXPORT], [$gov]))
        ->get(route('feedback-results.opinions.pdf', ['type' => 'needs']));
    $response->assertOk();
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('ملف Excel لتاب الإشادة فيه نص الشكر واسم الموظف', function () {
    FeedbackMessage::factory()->create(['type' => 'thanks', 'office_id' => opinionsOffice()->id, 'body' => 'شكر في الملف', 'employee_name' => 'منى فتحي']);

    $component = Livewire::actingAs(opinionsAdmin())->test(Opinions::class)->set('type', 'thanks');
    $cells = collect(opinionsSheet($component->instance()->excelExport()))->flatten()->implode('|');

    expect($cells)->toContain('شكر في الملف')->toContain('منى فتحي')->toContain(__('home.fr_type_thanks'));
});

it('فكرة التطوير بلا مقر أصلاً: لا تُوسم «مقر محذوف» في الشاشة ولا الملف', function () {
    FeedbackMessage::factory()->create(['type' => 'idea', 'office_id' => null, 'governorate_id' => null, 'employee_name' => null, 'body' => 'فكرة بلا مقر']);

    Livewire::actingAs(opinionsAdmin())->test(Opinions::class)
        ->set('type', 'idea')
        ->assertSee('فكرة بلا مقر')
        ->assertSee('لم يختر مقر')
        ->assertDontSee(__('home.fr_deleted_office'))
        ->assertDontSee(__('home.fr_deleted_office_archived'));

    $row = (object) ['kind' => 'idea', 'office_name' => null, 'office_deleted_at' => null];
    expect(\App\Support\FeedbackResults\OpinionsQuery::officeLabel($row))->toBe(__('home.fr_no_office_chosen'));
});

it('رأي على مقر حُذف قبل الأرشفة (بلا معرّف) يُوسم «قبل الأرشفة» لا «—»', function () {
    $row = (object) ['kind' => 'thanks', 'office_name' => null, 'office_deleted_at' => null];
    expect(\App\Support\FeedbackResults\OpinionsQuery::officeLabel($row))->toBe(__('home.fr_deleted_office_archived'));
});

it('رأي على مقر محذوف حذفاً ناعماً يُوسم باسمه وشارة المحذوف', function () {
    $office = opinionsOffice();
    FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'ملاحظة على مقر سيُحذف']);
    $office->delete();

    Livewire::actingAs(opinionsAdmin())->test(Opinions::class)
        ->assertSee('ملاحظة على مقر سيُحذف')
        ->assertSee($office->name)
        ->assertSee(__('home.fr_deleted_office'));
});
