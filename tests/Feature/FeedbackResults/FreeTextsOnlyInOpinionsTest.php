<?php

use App\Livewire\FeedbackResults\Dashboard;
use App\Livewire\FeedbackResults\DigitalRatings;
use App\Livewire\FeedbackResults\DigitalSummary;
use App\Livewire\FeedbackResults\Messages;
use App\Livewire\FeedbackResults\Opinions;
use App\Livewire\FeedbackResults\Ratings;
use App\Livewire\FeedbackResults\Suggestions;
use App\Models\FeedbackDigitalRating;
use App\Models\FeedbackMessage;
use App\Models\FeedbackRating;
use App\Models\FeedbackSuggestion;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * قرار العميل (2026-12-09، بعد «أ لحين ردّه»): النصوص الحرة تظهر في «آراء المواطنين» **وحدها** —
 * لا في الشاشات الأصلية (التقييمات · المقترحات · الخدمات الإلكترونية وملخصها · الرسائل · اللوحة)
 * ولا في ملفاتها المصدَّرة. وتبقى الأرقام والنسب والأعمدة غير النصية.
 */
function freeTextAdmin(): User
{
    Role::findOrCreate('super-admin', 'web');

    return tap(User::factory()->create())->assignRole('super-admin');
}

/** كل خلايا أول ورقة نصاً واحداً. */
function freeTextSheet(object $export): string
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
    $rows = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($path)->getSheet(0)->toArray();
    unlink($path);

    return collect($rows)->flatten()->implode('|');
}

it('الشاشات الأصلية وتفاصيلها واللوحة بلا أي نص حر، و«آراء المواطنين» تعرضها', function () {
    $office = Office::factory()->public()->create();
    $rating = FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'نص-ملاحظة-حر']);
    $suggestion = FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => 'نص-اقتراح-حر']);
    $digital = FeedbackDigitalRating::factory()->create(['office_id' => $office->id, 'q201' => 'booked', 'q203' => 'yes', 'q204' => 'نص-مشكلة-حر', 'q210' => 'نص-سبب-حر']);
    $message = FeedbackMessage::factory()->create(['office_id' => $office->id, 'type' => 'thanks', 'body' => 'نص-شكر-حر']);
    $admin = freeTextAdmin();

    $texts = ['نص-ملاحظة-حر', 'نص-اقتراح-حر', 'نص-مشكلة-حر', 'نص-سبب-حر', 'نص-شكر-حر'];

    $screens = [
        Livewire::actingAs($admin)->test(Ratings::class)->call('toggle', $rating->id),
        Livewire::actingAs($admin)->test(Suggestions::class)->call('toggle', $suggestion->id),
        Livewire::actingAs($admin)->test(DigitalRatings::class)->call('toggle', $digital->id),
        Livewire::actingAs($admin)->test(DigitalSummary::class),
        Livewire::actingAs($admin)->test(Messages::class, ['messageType' => 'thanks'])->call('toggle', $message->id),
        Livewire::actingAs($admin)->test(Dashboard::class),
    ];

    foreach ($screens as $screen) {
        foreach ($texts as $text) {
            $screen->assertDontSee($text);
        }
    }

    // وهي كلها في «آراء المواطنين» بتاباتها
    foreach (['rating' => 'نص-ملاحظة-حر', 'suggestion' => 'نص-اقتراح-حر', 'thanks' => 'نص-شكر-حر'] as $tab => $text) {
        Livewire::actingAs($admin)->test(Opinions::class)->set('type', $tab)->assertSee($text);
    }
    Livewire::actingAs($admin)->test(Opinions::class)->set('type', 'digital')->assertSee('نص-مشكلة-حر')->assertSee('نص-سبب-حر');
});

it('الملفات المصدَّرة من الشاشات الأصلية بلا نص حر', function () {
    $office = Office::factory()->public()->create();
    FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'نص-ملاحظة-حر']);
    FeedbackSuggestion::factory()->create(['office_id' => $office->id, 'other_suggestion' => 'نص-اقتراح-حر']);
    FeedbackDigitalRating::factory()->create(['office_id' => $office->id, 'q201' => 'booked', 'q203' => 'yes', 'q204' => 'نص-مشكلة-حر', 'q210' => 'نص-سبب-حر']);
    FeedbackMessage::factory()->create(['office_id' => $office->id, 'type' => 'thanks', 'body' => 'نص-شكر-حر']);
    $admin = freeTextAdmin();

    $files = [
        freeTextSheet(Livewire::actingAs($admin)->test(Ratings::class)->instance()->excelExport()),
        freeTextSheet(Livewire::actingAs($admin)->test(Suggestions::class)->instance()->excelExport()),
        freeTextSheet(Livewire::actingAs($admin)->test(DigitalRatings::class)->instance()->excelExport()),
        freeTextSheet(Livewire::actingAs($admin)->test(Messages::class, ['messageType' => 'thanks'])->instance()->excelExport()),
    ];

    foreach ($files as $flat) {
        expect($flat)->not->toContain('نص-ملاحظة-حر')->not->toContain('نص-اقتراح-حر')
            ->not->toContain('نص-مشكلة-حر')->not->toContain('نص-سبب-حر')->not->toContain('نص-شكر-حر');
    }

    // والأعمدة النصية نفسها غائبة عن الرؤوس
    expect($files[0])->not->toContain(__('home.fr_notes'))
        ->and($files[1])->not->toContain(__('home.fr_other_suggestion'))
        ->and($files[3])->not->toContain(__('home.fr_msg_body'));
});

it('ملف «آراء المواطنين» يحمل النصوص (هو مكانها الوحيد)', function () {
    $office = Office::factory()->public()->create();
    FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'نص-ملاحظة-حر']);

    $flat = freeTextSheet(Livewire::actingAs(freeTextAdmin())->test(Opinions::class)->instance()->excelExport());

    expect($flat)->toContain('نص-ملاحظة-حر');
});
