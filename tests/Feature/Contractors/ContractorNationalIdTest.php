<?php

use App\Livewire\Contractors\Create;
use App\Livewire\Contractors\Index;
use App\Models\Contractor;
use App\Models\ContractorAssignment;
use App\Models\Governorate;
use App\Models\Office;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function nidUser(array $abilities, Governorate $gov): App\Models\User
{
    foreach ($abilities as $ability) {
        Spatie\Permission\Models\Permission::findOrCreate($ability, 'web');
    }

    $role = Spatie\Permission\Models\Role::findOrCreate('ct-nid-'.uniqid(), 'web');
    $role->givePermissionTo($abilities);

    $user = tap(App\Models\User::factory()->create())->assignRole($role);
    $user->governorates()->sync([$gov->id]);

    return $user->fresh();
}

function nidWorker(Office $office, string $name, ?string $nid = null): Contractor
{
    $c = Contractor::create(['name' => $name, 'national_id' => $nid, 'phone' => '01012345678', 'profession_id' => App\Models\Profession::value('id')]);
    ContractorAssignment::create(['contractor_id' => $c->id, 'office_id' => $office->id, 'started_on' => '2026-10-01']);

    return $c;
}

beforeEach(function () {
    $this->gov    = Governorate::factory()->create();
    $this->office = Office::factory()->create(['governorate_id' => $this->gov->id]);
    $this->actingAs(nidUser(['contractors.index', 'contractors.create', 'contractors.edit'], $this->gov));
});

it('الإضافة تحفظ الرقم القومي بأرقامٍ لاتينية ولو كُتب بالعربية', function () {
    Livewire::test(Create::class)
        ->set('name', 'محمود')
        ->set('national_id', '٢٩٠٠١٠١١٢٣٤٥٦٧')
        ->set('governorate', (string) $this->gov->id)
        ->set('office', (string) $this->office->id)
        ->set('started_on', '2026-10-01')
        ->call('save')
        ->assertHasNoErrors();

    expect(Contractor::firstWhere('name', 'محمود')->national_id)->toBe('29001011234567');
});

it('الرقم القومي اختياري — والفارغ NULL فيُضاف عاملان بلا رقم', function () {
    foreach (['أول', 'ثانٍ'] as $name) {
        Livewire::test(Create::class)
            ->set('name', $name)
            ->set('governorate', (string) $this->gov->id)
            ->set('office', (string) $this->office->id)
            ->set('started_on', '2026-10-01')
            ->call('save')
            ->assertHasNoErrors();
    }

    expect(Contractor::whereNull('national_id')->count())->toBe(2);
});

it('الرقم القومي الخاطئ مرفوض', function () {
    Livewire::test(Create::class)
        ->set('name', 'خطأ')
        ->set('national_id', '19001011234567')
        ->set('governorate', (string) $this->gov->id)
        ->set('office', (string) $this->office->id)
        ->set('started_on', '2026-10-01')
        ->call('save')
        ->assertHasErrors('national_id');
});

it('الرقم القومي المسجَّل لعاملٍ آخر مرفوض، ورقم العامل نفسه مقبول في تعديله', function () {
    $owner = nidWorker($this->office, 'صاحبه', '29001011234567');
    $other = nidWorker($this->office, 'آخر');

    Livewire::test(Create::class, ['contractor' => $other])
        ->set('national_id', '29001011234567')
        ->call('save')
        ->assertHasErrors('national_id');

    Livewire::test(Create::class, ['contractor' => $owner])
        ->assertSet('national_id', '29001011234567')
        ->set('name', 'صاحبه بعد التعديل')
        ->call('save')
        ->assertHasNoErrors();

    expect($owner->fresh()->name)->toBe('صاحبه بعد التعديل');
});

it('شاشة العاملين تعرض الرقم القومي ويُبحث به', function () {
    nidWorker($this->office, 'برقمٍ قومي', '29001011234567');
    nidWorker($this->office, 'بلا رقم');

    Livewire::test(Index::class)
        ->assertSee('29001011234567')
        ->set('search', '٢٩٠٠١٠١١')
        ->assertSee('برقمٍ قومي')
        ->assertDontSee('بلا رقم');
});
