<?php

use App\Livewire\PortalTransactions\Create;
use App\Livewire\PortalTransactions\Index;
use App\Models\PortalTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * معاملات البوابة («المستندات المطلوبة») — شاشة إدارة النظام للسوبر أدمن وحده.
 */
uses(RefreshDatabase::class);

function ptAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

function ptRow(array $attrs = []): PortalTransaction
{
    return PortalTransaction::create($attrs + [
        'name'      => 'توكيل رسمي عام',
        'documents' => "1. أصل بطاقة الرقم القومي\n2. اسم الوكيل",
        'branches'  => 'كافة فروع التوثيق',
    ]);
}

it('opens for super-admin only — the admin role and settings permissions get 403', function () {
    $this->actingAs(ptAdmin())->get(route('portal-transactions.index'))->assertOk();
    $this->get(route('portal-transactions.create'))->assertOk();
    $this->get(route('portal-transactions.edit', ptRow()))->assertOk();

    Permission::findOrCreate('offices.settings', 'web');
    $admin = tap(User::factory()->create())->assignRole(Role::findOrCreate('admin', 'web')->givePermissionTo('offices.settings'));

    $this->actingAs($admin)->get(route('portal-transactions.index'))->assertForbidden();
    $this->get(route('portal-transactions.create'))->assertForbidden();
});

it('guards every action, not just mount — a delete call without the role is refused', function () {
    $row = ptRow();
    $component = Livewire::actingAs(ptAdmin())->test(Index::class);

    // الدور يُسحب والشاشة مفتوحة
    auth()->user()->removeRole('super-admin');

    $component->call('askDelete', $row->id)->assertForbidden();
    expect(PortalTransaction::count())->toBe(1);
});

it('saves the four fields with their line breaks, plus service, number and visibility', function () {
    $documents = "1. أصل بطاقة الرقم القومي السارية للموكل.\n2. اسم الوكيل وبياناته.";

    Livewire::actingAs(ptAdmin())->test(Create::class)
        ->set('number', '٠٢')
        ->set('name', 'توكيل رسمي عام')
        ->set('service', 'تحرير توكيل رسمي عام.')
        ->set('documents', $documents)
        ->set('notes', '- راجع الصلاحيات.')
        ->set('branches', 'كافة فروع التوثيق')
        ->set('is_visible', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('portal-transactions.index'));

    $row = PortalTransaction::sole();
    expect($row->number)->toBe(2)
        ->and($row->displayNumber())->toBe('02')
        ->and($row->documents)->toBe($documents)
        ->and($row->notes)->toBe('- راجع الصلاحيات.')
        ->and($row->service)->toBe('تحرير توكيل رسمي عام.')
        ->and($row->is_visible)->toBeFalse();
});

it('requires name, documents and branches — service, notes and number are optional', function () {
    Livewire::actingAs(ptAdmin())->test(Create::class)
        ->call('save')
        ->assertHasErrors(['name' => 'required', 'documents' => 'required', 'branches' => 'required'])
        ->assertHasNoErrors(['service', 'notes', 'number']);

    Livewire::test(Create::class)
        ->set('name', 'توكيل')->set('documents', 'بطاقة')->set('branches', 'التوثيق')
        ->call('save')->assertHasNoErrors();

    $row = PortalTransaction::sole();
    expect($row->number)->toBeNull()->and($row->notes)->toBeNull()->and($row->service)->toBeNull()
        ->and($row->is_visible)->toBeTrue();
});

it('rejects a number that is not digits', function () {
    Livewire::actingAs(ptAdmin())->test(Create::class)
        ->set('number', '2a')->set('name', 'توكيل')->set('documents', 'بطاقة')->set('branches', 'التوثيق')
        ->call('save')->assertHasErrors(['number']);

    expect(PortalTransaction::count())->toBe(0);
});

it('edits in place without creating a second row', function () {
    $row = ptRow(['number' => 1]);

    Livewire::actingAs(ptAdmin())->test(Create::class, ['portalTransaction' => $row])
        ->assertSet('number', '01')
        ->set('branches', 'التوثيق والسجل')
        ->call('save')->assertHasNoErrors();

    expect(PortalTransaction::count())->toBe(1)->and($row->fresh()->branches)->toBe('التوثيق والسجل');
});

it('orders by file number with unnumbered rows last, and searches with Arabic normalization', function () {
    ptRow(['name' => 'بلا رقم']);
    ptRow(['name' => 'الثالثة', 'number' => 3]);
    ptRow(['name' => 'اقرار', 'number' => 1]);

    expect(PortalTransaction::ordered()->pluck('name')->all())->toBe(['اقرار', 'الثالثة', 'بلا رقم']);

    Livewire::actingAs(ptAdmin())->test(Index::class)
        // الكلمة بهمزةٍ والاسم المخزَّن بلا همزة — التطبيع على الطرفين لا العمود وحده
        ->set('search', 'أقرار')
        ->assertSee('اقرار')
        ->assertDontSee('الثالثة');
});

it('deletes only after the modal was opened', function () {
    $row = ptRow();

    $component = Livewire::actingAs(ptAdmin())->test(Index::class);

    // نداءٌ مباشر بلا تأكيد لا يحذف
    $component->set('deletingId', $row->id)->call('deleteRow');
    expect(PortalTransaction::count())->toBe(1);

    $component->call('askDelete', $row->id)->call('deleteRow');
    expect(PortalTransaction::count())->toBe(0);
});

it('scopes visible rows for the citizen page', function () {
    ptRow(['name' => 'ظاهرة']);
    ptRow(['name' => 'مسودة', 'is_visible' => false]);

    expect(PortalTransaction::visible()->pluck('name')->all())->toBe(['ظاهرة']);
});

it('seeds the client\'s seven transactions once, and never over rows already in the table', function () {
    $this->seed(\Database\Seeders\PortalTransactionsSeeder::class);

    expect(PortalTransaction::count())->toBe(7)
        ->and(PortalTransaction::visible()->count())->toBe(7)
        ->and(PortalTransaction::ordered()->first()->name)->toBe('توكيل رسمي عام شامل')
        ->and(PortalTransaction::where('number', 3)->value('notes'))->toContain('حتى الدرجة الثالثة');

    // تعديلٌ من الشاشة بعد الزرع لا تمحوه إعادة التشغيل
    PortalTransaction::where('number', 1)->update(['branches' => 'معدَّلة']);
    $this->seed(\Database\Seeders\PortalTransactionsSeeder::class);

    expect(PortalTransaction::count())->toBe(7)
        ->and(PortalTransaction::where('number', 1)->value('branches'))->toBe('معدَّلة');
});
