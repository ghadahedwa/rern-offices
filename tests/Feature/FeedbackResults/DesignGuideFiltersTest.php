<?php

use App\Livewire\FeedbackResults\Ratings;
use App\Livewire\FeedbackResults\RejectedAttempts;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * شاشات نتائج رأي المواطن على دليل التصميم (2026-11-26): الجدول الفاضي يقول السبب ويعطي زرّاً يحلّه ·
 * «الهوية» أزرار ظاهرة · المنسدلة المختارة ذهبية · التصدير ذهبي بإطار · «النوع» بتسمية فوقه.
 */
uses(RefreshDatabase::class);

function guideFrAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

it('يقول «لا توجد تقييمات» حين لا بيانات ولا فلتر', function () {
    Livewire::actingAs(guideFrAdmin())->test(Ratings::class)
        ->assertSee(__('home.fr_no_ratings'))
        ->assertDontSee(__('home.fr_no_matches_filters'))
        ->assertDontSeeHtml('wire:click="clearNarrowing"');
});

it('يقول إن الفلتر لم يطابق ويعطي زرّ المسح حين يضيّق البحث النتائج', function () {
    $office = Office::factory()->public()->create();
    FeedbackRating::factory()->create(['office_id' => $office->id, 'name' => 'منى سالم']);

    Livewire::actingAs(guideFrAdmin())->test(Ratings::class)
        ->set('search', 'اسم لا وجود له')
        ->assertSee(__('home.fr_no_matches_filters'))
        ->assertSeeHtml('wire:click="clearNarrowing"')
        ->assertDontSee(__('home.fr_no_ratings'));
});

it('يعامل الفلتر المشترك كتضييق أيضاً', function () {
    $gov = Governorate::factory()->create();

    Livewire::actingAs(guideFrAdmin())->test(Ratings::class)
        ->set('governorate_id', (string) $gov->id)
        ->assertSee(__('home.fr_no_matches_filters'));
});

it('يمسح زرّ الجدول الفاضي البحث والفلاتر معاً فتعود الصفوف', function () {
    $gov    = Governorate::factory()->create();
    $office = Office::factory()->public()->create();
    FeedbackRating::factory()->create(['office_id' => $office->id, 'name' => 'منى سالم']);

    Livewire::actingAs(guideFrAdmin())->test(Ratings::class)
        ->set('governorate_id', (string) $gov->id)
        ->set('search', 'اسم لا وجود له')
        ->call('clearNarrowing')
        ->assertSet('search', '')
        ->assertSet('governorate_id', '')
        ->assertSee('منى سالم');
});

it('يمسح زرّ الجدول الفاضي في المرفوضات السبب والنوع أيضاً', function () {
    Livewire::actingAs(guideFrAdmin())->test(RejectedAttempts::class)
        ->set('reason', 'honeypot')
        ->set('type', 'rating')
        ->assertSee(__('home.fr_no_matches_filters'))
        ->call('clearNarrowing')
        ->assertSet('reason', '')
        ->assertSet('type', '')
        ->assertSee(__('home.fr_no_rejected'));
});

it('يعرض «الهوية» أزراراً ظاهرة لا قائمة، والمختار ذهبي', function () {
    $html = Livewire::actingAs(guideFrAdmin())->test(Ratings::class)
        ->call('$set', 'identity', 'anonymous')
        ->html();

    expect($html)->not->toContain('wire:model.live="identity"')
        ->and($html)->toContain("\$set('identity', 'anonymous')")
        ->and($html)->toMatch('/bg-\[#c9a847\] text-white[^>]*>\s*'.preg_quote(__('home.fr_identity_anonymous'), '/').'/');
});

it('يلوّن منسدلة المحافظة ذهبياً حين فيها اختيار وحدها', function () {
    $gov = Governorate::factory()->create(['name' => 'المنوفية']);
    Office::factory()->public()->create(['governorate_id' => $gov->id]);

    $component = Livewire::actingAs(guideFrAdmin())->test(Ratings::class);
    expect($component->html())->not->toContain('border-[#c9a847]! bg-[#c9a847]/5!');

    expect($component->set('governorate_id', (string) $gov->id)->html())
        ->toContain('border-[#c9a847]! bg-[#c9a847]/5!')
        ->toMatch('/text-\[#b8962e\] font-semibold"[^>]*>\s*المنوفية/');
});

it('يجعل زرّي Excel وPDF ذهبيين بإطار', function () {
    $html = Livewire::actingAs(guideFrAdmin())->test(Ratings::class)->html();

    expect($html)->toMatch('/wire:click="exportExcel"[^>]*class="[^"]*border-\[#c9a847\] text-\[#c9a847\]/')
        ->and($html)->toMatch('/wire:click="exportPdf"[^>]*class="[^"]*border-\[#c9a847\] text-\[#c9a847\]/');
});

it('يضع تسمية «النوع» فوق قائمة المرفوضات وأول خياراتها «كل الأنواع»', function () {
    $html = Livewire::actingAs(guideFrAdmin())->test(RejectedAttempts::class)->html();

    expect($html)->toMatch('/<label[^>]*>\s*'.preg_quote(__('home.fr_type'), '/').'\s*<\/label>\s*<select wire:model.live="type"/')
        ->and($html)->toMatch('/<option value="">\s*'.preg_quote(__('home.fr_all_types_any'), '/').'/');
});
