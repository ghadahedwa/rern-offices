<?php

use App\Livewire\Contractors\Roster;
use App\Models\AttendanceDay;
use App\Models\AttendanceStatus;
use App\Models\Contractor;
use App\Models\ContractorAssignment;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\Profession;
use App\Support\Contractors\RosterFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function rosterUser(array $abilities, array $governorates = []): App\Models\User
{
    foreach ($abilities as $ability) {
        Spatie\Permission\Models\Permission::findOrCreate($ability, 'web');
    }

    $role = Spatie\Permission\Models\Role::findOrCreate('roster-'.uniqid(), 'web');
    $role->givePermissionTo($abilities);

    $user = tap(App\Models\User::factory()->create())->assignRole($role);
    $user->governorates()->sync(collect($governorates)->pluck('id')->all());

    return $user->fresh();
}

function rosterPath(): string
{
    $path = tempnam(sys_get_temp_dir(), 'ct_roster_test_').'.xlsx';
    register_shutdown_function(fn () => @unlink($path));

    return $path;
}

function rosterFileFor(Governorate $gov): RosterFile
{
    return new RosterFile($gov, Office::where('governorate_id', $gov->id)->orderBy('name')->get());
}

function rosterWorker(string $name, Office $office, array $attrs = []): Contractor
{
    $c = Contractor::create(['name' => $name] + $attrs);
    $c->assignments()->create(['office_id' => $office->id, 'started_on' => '2026-10-01']);

    return $c;
}

/**
 * ينزّل ملف المحافظة ويستبدل صفوفه بالمعطاة: [اسم، رقم قومي، موبايل، مقر، صفة؟].
 * $keepExisting = true يترك صفوف العاملين الحاليين ويضيف بعدها.
 */
function rosterUpload(Governorate $gov, array $rows, ?callable $tamper = null): UploadedFile
{
    $spreadsheet = rosterFileFor($gov)->build();
    $sheet       = $spreadsheet->getSheet(0);

    // تفريغ صفوف البيانات (كما يحذفها المستخدم)
    for ($line = 2, $max = $sheet->getHighestDataRow(); $line <= $max; $line++) {
        foreach (['A', 'B', 'C', 'D'] as $col) {
            $sheet->setCellValue($col.$line, null);
        }
    }

    $line = 2;

    foreach ($rows as $row) {
        $sheet->setCellValue('A'.$line, $row[0]);
        $sheet->setCellValueExplicit('B'.$line, $row[1], DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C'.$line, $row[2], DataType::TYPE_STRING);
        $sheet->setCellValue('D'.$line, $row[3]);

        if (isset($row[4])) {
            $sheet->setCellValue('E'.$line, $row[4]);
        }

        $line++;
    }

    if ($tamper) {
        $tamper($spreadsheet);
    }

    $path = rosterPath();
    (new Xlsx($spreadsheet))->save($path);
    $spreadsheet->disconnectWorksheets();

    return UploadedFile::fake()->createWithContent('roster.xlsx', file_get_contents($path));
}

const NID_A = '29001011234567';
const NID_B = '29505051234568';

beforeEach(function () {
    $this->gov    = Governorate::factory()->create(['name' => 'الغربية']);
    $this->other  = Governorate::factory()->create(['name' => 'المنوفية']);
    $this->office = Office::factory()->create(['governorate_id' => $this->gov->id, 'name' => 'توثيق طنطا']);
    $this->office2 = Office::factory()->create(['governorate_id' => $this->gov->id, 'name' => 'توثيق المحلة']);
    $this->otherOffice = Office::factory()->create(['governorate_id' => $this->other->id, 'name' => 'توثيق شبين']);

    $this->user = rosterUser(['contractors.index', 'contractors.create', 'contractors.delete'], [$this->gov, $this->other]);
});

// ── الملف ───────────────────────────────────────────────

it('ينزل الملف معبّأً بعاملي المحافظة وحدهم ومعه صفوف فارغة', function () {
    rosterWorker('أحمد علي', $this->office, ['phone' => '01012345678']);
    rosterWorker('من المنوفية', $this->otherOffice);

    $path = rosterFileFor($this->gov)->saveTo(rosterPath());
    $book = IOFactory::load($path);
    $sheet = $book->getSheet(0);

    expect($sheet->getCell('A1')->getValue())->toBe('اسم العامل')
        ->and($sheet->getCell('B1')->getValue())->toBe('الرقم القومي')
        ->and($sheet->getCell('A2')->getValue())->toBe('أحمد علي')
        ->and($sheet->getCell('C2')->getValue())->toBe('01012345678')
        ->and($sheet->getCell('D2')->getValue())->toBe('توثيق طنطا')
        ->and($sheet->getCell('A3')->getValue())->toBeNull()
        ->and($sheet->getStyle('B5')->getNumberFormat()->getFormatCode())->toBe('@')
        ->and($sheet->getCell('E5')->getDataValidation()->getFormula1())->toBe('=RosterProfessions');
});

it('عاملٌ آخر تسكينٍ له في محافظة أخرى ليس من عاملي المحافظة', function () {
    $moved = rosterWorker('منقول', $this->office);
    $moved->assignments()->update(['ended_on' => '2026-10-31']);
    $moved->assignments()->create(['office_id' => $this->otherOffice->id, 'started_on' => '2026-11-01']);

    expect(rosterFileFor($this->gov)->currentContractors()->pluck('id')->all())->toBe([])
        ->and(rosterFileFor($this->other)->currentContractors()->pluck('id')->all())->toBe([$moved->id]);
});

// ── الاستبدال ───────────────────────────────────────────

it('الرفع يحذف عاملي المحافظة ويسجّل مَن في الملف بالرقم القومي والصفة', function () {
    rosterWorker('قديم', $this->office);
    $keep = rosterWorker('في محافظة أخرى', $this->otherOffice);
    $translator = Profession::firstOrCreate(['name' => 'مترجم'], ['order' => 9, 'is_active' => true]);

    $this->actingAs($this->user);

    Livewire::test(Roster::class)
        ->set('governorate', (string) $this->gov->id)
        ->set('file', rosterUpload($this->gov, [
            ['محمد حسن', '٢٩٠٠١٠١١٢٣٤٥٦٧', '01112345678', 'توثيق المحلة', 'مترجم'],
            ['سعيد', NID_B, '01212345678', 'توثيق طنطا'],
        ]))
        ->assertSet('fileError', null)
        ->call('confirmReplace')
        ->assertSet('showDelete', true)
        ->call('deleteRow');

    expect(Contractor::where('name', 'قديم')->exists())->toBeFalse()
        ->and($keep->fresh())->not->toBeNull();

    $new = Contractor::where('national_id', NID_A)->firstOrFail();

    expect($new->name)->toBe('محمد حسن')
        ->and($new->profession_id)->toBe($translator->id)
        ->and($new->currentAssignment->office_id)->toBe($this->office2->id)
        ->and(Contractor::where('national_id', NID_B)->first()->profession?->is_system)->toBeTrue();
});

it('يحذف حضور العاملين المحذوفين ولا يتركه يتيماً', function () {
    $old = rosterWorker('قديم', $this->office);
    $status = AttendanceStatus::where('is_default', false)->firstOrFail();
    AttendanceDay::create([
        'attendable_type' => Contractor::class, 'attendable_id' => $old->id,
        'date' => '2026-11-02', 'status_id' => $status->id,
    ]);

    $this->actingAs($this->user);

    Livewire::test(Roster::class)
        ->set('governorate', (string) $this->gov->id)
        ->set('file', rosterUpload($this->gov, [['جديد', NID_A, '01012345678', 'توثيق طنطا']]))
        ->tap(fn ($c) => expect($c->instance()->counts()['attendance'])->toBe(1))
        ->call('confirmReplace')
        ->call('deleteRow');

    expect(AttendanceDay::count())->toBe(0)
        ->and(ContractorAssignment::where('contractor_id', $old->id)->exists())->toBeFalse();
});

it('صفٌّ واحد خاطئ يمنع الاستبدال كله', function (array $row, string $key) {
    $old = rosterWorker('قديم', $this->office);
    $this->actingAs($this->user);

    $component = Livewire::test(Roster::class)
        ->set('governorate', (string) $this->gov->id)
        ->set('file', rosterUpload($this->gov, [['سليم', NID_B, '01012345678', 'توثيق طنطا'], $row]));

    expect(collect($component->get('rows'))->pluck('errors')->flatten()->implode(' '))->toContain($key);

    $component->call('confirmReplace')->assertSet('showDelete', false)->call('deleteRow');

    expect($old->fresh())->not->toBeNull()->and(Contractor::count())->toBe(1);
})->with([
    'رقم قومي خاطئ' => [['أ', '19001011234567', '01012345678', 'توثيق طنطا'], 'الرقم القومي'],
    'بلا موبايل'    => [['أ', NID_A, '', 'توثيق طنطا'], 'رقم الموبايل فارغ'],
    'موبايل خاطئ'   => [['أ', NID_A, '01312345678', 'توثيق طنطا'], 'رقم الموبايل غير صحيح'],
    'مقر محافظة أخرى' => [['أ', NID_A, '01012345678', 'توثيق شبين'], 'المقر غير موجود'],
    'صفة مجهولة'    => [['أ', NID_A, '01012345678', 'توثيق طنطا', 'طيار'], 'الصفة غير معروفة'],
    'رقم مكرّر'      => [['أ', NID_B, '01012345678', 'توثيق طنطا'], 'مكرَّر في السطر'],
]);

it('الرقم القومي اختياري — صفّان بلا رقم يُسجَّلان بـNULL', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(Roster::class)
        ->set('governorate', (string) $this->gov->id)
        ->set('file', rosterUpload($this->gov, [
            ['بلا رقم ١', '', '01012345678', 'توثيق طنطا'],
            ['بلا رقم ٢', '', '01112345678', 'توثيق المحلة'],
        ]));

    expect($component->instance()->counts()['errors'])->toBe(0);

    $component->call('confirmReplace')->call('deleteRow');

    expect(Contractor::whereNull('national_id')->count())->toBe(2);
});

it('رقمٌ قومي مسجَّل لعاملٍ في محافظة أخرى يُرفض', function () {
    rosterWorker('هناك', $this->otherOffice, ['national_id' => NID_A]);
    $this->actingAs($this->user);

    $rows = Livewire::test(Roster::class)
        ->set('governorate', (string) $this->gov->id)
        ->set('file', rosterUpload($this->gov, [['هنا', NID_A, '01012345678', 'توثيق طنطا']]))
        ->get('rows');

    expect($rows[0]['errors'][0])->toContain('هناك');
});

it('رقمٌ قومي لعاملٍ سيُحذف من المحافظة نفسها مقبول', function () {
    $old = rosterWorker('قديم', $this->office, ['national_id' => NID_A]);
    $this->actingAs($this->user);

    Livewire::test(Roster::class)
        ->set('governorate', (string) $this->gov->id)
        ->set('file', rosterUpload($this->gov, [['قديم بعد المراجعة', NID_A, '01012345678', 'توثيق طنطا']]))
        ->call('confirmReplace')
        ->call('deleteRow');

    // ⚠️ القديم حُذف والجديد سُجِّل بالرقم نفسه — لا «مسجَّل في محافظة أخرى»
    expect($old->fresh())->toBeNull()
        ->and(Contractor::where('national_id', NID_A)->value('name'))->toBe('قديم بعد المراجعة');
});

it('الملف الفارغ لا يمحو المحافظة', function () {
    $old = rosterWorker('قديم', $this->office);
    $this->actingAs($this->user);

    Livewire::test(Roster::class)
        ->set('governorate', (string) $this->gov->id)
        ->set('file', rosterUpload($this->gov, []))
        ->assertSet('fileError', __('home.ct_roster_err_empty'))
        ->call('confirmReplace')
        ->call('deleteRow');

    expect($old->fresh())->not->toBeNull();
});

it('ملف محافظة أخرى يُرفض', function () {
    $old = rosterWorker('قديم', $this->office);
    $this->actingAs($this->user);

    Livewire::test(Roster::class)
        ->set('governorate', (string) $this->gov->id)
        ->set('file', rosterUpload($this->other, [['أ', NID_A, '01012345678', 'توثيق شبين']]))
        ->assertSet('fileError', __('home.ct_roster_err_other_governorate', ['name' => 'المنوفية']))
        ->call('confirmReplace')
        ->call('deleteRow');

    expect($old->fresh())->not->toBeNull();
});

it('ملف ليس من النظام يُرفض', function () {
    $this->actingAs($this->user);

    Livewire::test(Roster::class)
        ->set('governorate', (string) $this->gov->id)
        ->set('file', rosterUpload($this->gov, [['أ', NID_A, '01012345678', 'توثيق طنطا']], function ($book) {
            $book->getSheetByName('القوائم')->setCellValue('D1', 'شيء آخر');
        }))
        ->assertSet('fileError', __('home.ct_roster_err_not_roster'));
});

it('deleteRow بلا نافذة تأكيد لا يفعل شيئاً', function () {
    $old = rosterWorker('قديم', $this->office);
    $this->actingAs($this->user);

    Livewire::test(Roster::class)
        ->set('governorate', (string) $this->gov->id)
        ->set('file', rosterUpload($this->gov, [['جديد', NID_A, '01012345678', 'توثيق طنطا']]))
        ->call('deleteRow');

    expect($old->fresh())->not->toBeNull();
});

// ── الحراسة ─────────────────────────────────────────────

it('الصفحة تحتاج الإنشاء والحذف معاً', function () {
    $this->actingAs(rosterUser(['contractors.index', 'contractors.create'], [$this->gov]));
    Livewire::test(Roster::class)->assertForbidden();

    $this->actingAs($this->user);
    $this->get(route('contractors.roster'))->assertOk()->assertSee(__('home.ct_roster_title'));
});

it('محافظة خارج النطاق لا تُنزَّل ولا تُستبدل', function () {
    $outside = Governorate::factory()->create();
    $office  = Office::factory()->create(['governorate_id' => $outside->id, 'name' => 'بعيد']);
    $old     = rosterWorker('بعيد', $office);

    $this->actingAs(rosterUser(['contractors.index', 'contractors.create', 'contractors.delete'], [$this->gov]));

    Livewire::test(Roster::class)
        ->set('governorate', (string) $outside->id)
        ->call('download')
        ->assertHasErrors('governorate')
        ->set('file', rosterUpload($outside, [['أ', NID_A, '01012345678', 'بعيد']]))
        ->assertSet('parsed', false)
        ->call('confirmReplace')
        ->call('deleteRow');

    expect($old->fresh())->not->toBeNull();
});
