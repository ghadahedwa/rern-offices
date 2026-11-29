<?php

use App\Livewire\FeedbackResults\Dashboard;
use App\Models\FeedbackMessage;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/**
 * قسم «رسائل المواطنين» في لوحة النتائج — عدد كل نوع يفتحه المستخدم، بفلاتر اللوحة كما
 * تطبّقها شاشة النوع، وفي الشاشة والـPDF والـExcel من DashboardReport::messagesSummary.
 */
function dmAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

function dmViewer(Governorate $governorate, array $abilities = [FeedbackAccess::VIEW]): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($abilities);
    $user->governorates()->sync([$governorate->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function dmMessage(string $type, ?Office $office, array $attributes = []): FeedbackMessage
{
    return FeedbackMessage::factory()->create($attributes + [
        'type'           => $type,
        'office_id'      => $office?->id,
        'governorate_id' => $office?->governorate_id,
        'employee_name'  => null,
    ]);
}

/** العدد لكل نوع كما يصل إلى القالب — [نوع => عدد] بترتيبه. */
function dmCounts($component): array
{
    return collect($component->viewData('messages'))->mapWithKeys(fn ($m) => [$m['type'] => $m['count']])->all();
}

it('السوبر أدمن يرى الأنواع الخمسة بأعدادها — البلاغات أولاً — والخانة تفتح شاشة النوع', function () {
    $office = Office::factory()->public()->create();
    dmMessage('behavior', $office);
    dmMessage('problem', $office);
    dmMessage('problem', $office);
    dmMessage('needs', $office);
    dmMessage('idea', null);
    dmMessage('thanks', $office);
    dmMessage('thanks', $office, ['deleted_at' => now()]);   // المحذوف خارج العدد

    $screen = Livewire::actingAs(dmAdmin())->test(Dashboard::class);

    expect(dmCounts($screen))->toBe(['behavior' => 1, 'problem' => 2, 'needs' => 1, 'idea' => 1, 'thanks' => 1]);
    $screen->assertSee(__('home.fr_messages_summary'))
        ->assertSee(route('feedback-results.messages', 'behavior'))
        ->assertSee(__('home.fr_messages_national'));
});

it('صاحب العرض يرى «شكر الموظفين» وحده وبأرقام محافظته — لا البلاغات', function () {
    [$mine, $other] = Governorate::factory()->count(2)->create();
    $myOffice = Office::factory()->public()->create(['governorate_id' => $mine->id]);
    $otherOffice = Office::factory()->public()->create(['governorate_id' => $other->id]);
    dmMessage('thanks', $myOffice);
    dmMessage('thanks', $otherOffice);
    dmMessage('behavior', $myOffice);

    $screen = Livewire::actingAs(dmViewer($mine))->test(Dashboard::class);

    expect(dmCounts($screen))->toBe(['thanks' => 1]);
    $screen->assertDontSee(__('home.fr_msg_behavior'));
});

it('فلتر المحافظة يُطبَّق على الأنواع ذات المقر — وأفكار التطوير للجمهورية كلها', function () {
    [$a, $b] = Office::factory()->public()->count(2)->create();
    dmMessage('thanks', $a);
    dmMessage('thanks', $b);
    dmMessage('idea', null);
    dmMessage('idea', null);

    $screen = Livewire::actingAs(dmAdmin())->test(Dashboard::class)
        ->set('governorate_id', (string) $a->governorate_id);

    expect(dmCounts($screen))->toMatchArray(['thanks' => 1, 'idea' => 2]);
});

it('الفترة تُطبَّق، وفلتر «مجهول» لا يُصفّر الأنواع ذات الهوية الإلزامية', function () {
    $office = Office::factory()->public()->create();
    dmMessage('thanks', $office);
    dmMessage('thanks', $office, ['created_at' => now()->subMonths(3)]);
    dmMessage('behavior', $office, ['name' => null, 'national_id' => null, 'phone' => null]);   // مجهول
    dmMessage('behavior', $office);                                                              // مُعرَّف

    $screen = Livewire::actingAs(dmAdmin())->test(Dashboard::class)
        ->set('from', now()->subWeek()->format('Y-m-d'));
    expect(dmCounts($screen)['thanks'])->toBe(1);

    $screen->set('from', '')->set('identity', 'anonymous');
    expect(dmCounts($screen))->toMatchArray(['thanks' => 2, 'behavior' => 1]);
});

it('القسم في Excel اللوحة وPDFها — بأنواع صاحب الملف وحدها', function () {
    $gov = Governorate::factory()->create();
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);
    dmMessage('thanks', $office);
    dmMessage('behavior', $office);

    // Excel — ورقة الملخص
    $export = Livewire::actingAs(dmAdmin())->test(Dashboard::class)->instance()->excelExport();
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
    $rows = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($path)->getSheet(0)->toArray();
    unlink($path);
    $flat = implode('|', array_map(fn ($r) => implode('|', $r), $rows));
    expect($flat)->toContain(__('home.fr_messages_summary').' — '.__('home.fr_msg_behavior'));

    // PDF — صاحب التصدير في محافظته لا يرى البلاغ في ملفه
    $captured = null;
    View::composer('print.feedback-dashboard-pdf', function ($view) use (&$captured) {
        $captured = $view->getData()['messages'];
    });
    $viewer = dmViewer($gov, [FeedbackAccess::VIEW, FeedbackAccess::EXPORT]);
    $response = $this->actingAs($viewer)->get(route('feedback-results.dashboard.pdf'));
    expect($response->getContent())->toStartWith('%PDF')
        ->and(collect($captured)->pluck('type')->all())->toBe(['thanks']);
});
