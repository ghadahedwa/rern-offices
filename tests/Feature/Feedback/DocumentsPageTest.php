<?php

use App\Livewire\Feedback\Documents;
use App\Models\PortalTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

/**
 * «المستندات المطلوبة» في بوابة المواطن — صفحة قراءة عامة فوق معاملات إدارة النظام.
 */
uses(RefreshDatabase::class);

function docsRow(array $attrs = []): PortalTransaction
{
    return PortalTransaction::create($attrs + [
        'name'      => 'توكيل رسمي عام',
        'documents' => "1. أصل بطاقة الرقم القومي\n2. اسم الوكيل",
        'notes'     => '- راجع الصلاحيات',
        'branches'  => 'كافة فروع التوثيق',
    ])->fresh();
}

it('opens without login and shows the card on the landing page only when a visible transaction exists', function () {
    $this->get(route('feedback.documents'))->assertOk()->assertSee('لا توجد معاملات متاحة الآن');
    $this->get(route('feedback'))->assertOk()->assertDontSee(route('feedback.documents'));

    // المسودّة المخفية وحدها لا تُظهر الكارت
    docsRow(['is_visible' => false]);
    $this->get(route('feedback'))->assertDontSee(route('feedback.documents'));

    docsRow(['name' => 'ظاهرة']);
    // أزرق «معلومة» للمستندات وحدها (دليل التصميم) — «تقييم الخدمات الإلكترونية» نيلي بـ--digital
    $this->get(route('feedback'))->assertSee(route('feedback.documents'))
        ->assertSee('"--c:var(--info);--tint:var(--info-tint)"', false);
});

it('shows the chosen transaction\'s documents, notes and branches', function () {
    $tx = docsRow(['service' => 'تحرير توكيل رسمي عام.']);

    Livewire::test(Documents::class)
        ->assertDontSee('أصل بطاقة الرقم القومي')
        ->call('choose', $tx->id)
        ->assertSet('transactionId', (string) $tx->id)
        ->assertSee('تحرير توكيل رسمي عام.')
        ->assertSee('أصل بطاقة الرقم القومي')
        ->assertSee('راجع الصلاحيات')
        ->assertSee('كافة فروع التوثيق');
});

it('opens the transaction from the link, but never a hidden draft or a malformed id', function () {
    $tx = docsRow();
    $draft = docsRow(['name' => 'مسودة', 'documents' => 'نص المسودة السري', 'is_visible' => false]);

    $this->get(route('feedback.documents', ['t' => $tx->id]))->assertSee('أصل بطاقة الرقم القومي');
    $this->get(route('feedback.documents', ['t' => $draft->id]))->assertDontSee('نص المسودة السري');

    Livewire::withQueryParams(['t' => $tx->id.'x'])->test(Documents::class)
        ->assertDontSee('أصل بطاقة الرقم القومي');
});

it('hides the notes box when the transaction has none', function () {
    $tx = docsRow(['notes' => null]);

    Livewire::test(Documents::class)->call('choose', $tx->id)->assertDontSee('خلي بالك');
});

it('lists visible transactions only, searches with Arabic normalization and keeps the chosen one', function () {
    $tax = docsRow(['name' => 'توكيل في الضرائب', 'number' => 4]);
    docsRow(['name' => 'اقرار بنوة', 'number' => 1]);
    docsRow(['name' => 'مسودة مخفية', 'is_visible' => false]);

    $component = Livewire::test(Documents::class);
    expect($component->get('transactions')->pluck('name')->all())->toBe(['اقرار بنوة', 'توكيل في الضرائب']);

    // «أقرار» بهمزة تجد «اقرار» المخزَّنة بلا همزة — التطبيع على الطرفين — والمختارة تبقى في القائمة ولو لم تطابق
    $component->call('choose', $tax->id)->set('search', 'أقرار');
    expect($component->get('transactions')->pluck('name')->all())->toBe(['اقرار بنوة', 'توكيل في الضرائب']);

    $component->set('search', 'لا شيء يطابق');
    expect($component->get('transactions')->pluck('name')->all())->toBe(['توكيل في الضرائب']);
});
