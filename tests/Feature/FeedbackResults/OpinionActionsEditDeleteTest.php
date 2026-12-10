<?php

use App\Livewire\FeedbackResults\Opinions;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OpinionAction;
use App\Models\OpinionStatus;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\OpinionActions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** «الإجراء المتخذ» — تعديل الإجراء وحذفه: الصلاحيتان · النطاق · السبب · الأصل · إعادة الحالة. */
function edUser(array $abilities, Governorate $gov): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($abilities);
    $user->governorates()->sync([$gov->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function edRating(Governorate $gov): FeedbackRating
{
    $office = Office::factory()->public()->create(['governorate_id' => $gov->id]);

    return FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'ملاحظة']);
}

const ED_ALL = [FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS, FeedbackAccess::ACTIONS_EDIT, FeedbackAccess::ACTIONS_DELETE];

it('التعديل يغيّر النص ويحفظ الأصل وسببه ومن عدّل، ولا يمسّ الحالة', function () {
    $gov    = Governorate::factory()->create();
    $rating = edRating($gov);
    $user   = edUser(ED_ALL, $gov);
    $action = OpinionActions::record($user, 'rating', $rating->id, 'النص الأول', 'done');

    OpinionActions::edit($user, 'rating', $rating->id, $action->id, 'النص المصحَّح', 'خطأ إملائي');
    OpinionActions::edit($user, 'rating', $rating->id, $action->id, 'نص ثانٍ', 'تصحيح آخر');

    $action->refresh();
    expect($action->body)->toBe('نص ثانٍ')
        ->and($action->original_body)->toBe('النص الأول')          // الأصل الأول يبقى لا الوسيط
        ->and($action->edit_reason)->toBe('تصحيح آخر')
        ->and($action->edited_by)->toBe($user->id)
        ->and($action->edited_at)->not->toBeNull()
        ->and(OpinionActions::statusOf('rating', $rating->id))->toBe('done');
});

it('التعديل بلا سبب أو بنص فارغ أو بلا تغيير يُرفض ولا يُكتب شيء', function () {
    $gov    = Governorate::factory()->create();
    $rating = edRating($gov);
    $user   = edUser(ED_ALL, $gov);
    $action = OpinionActions::record($user, 'rating', $rating->id, 'نص', 'in_progress');

    foreach ([['جديد', ''], ['جديد', '   '], ['', 'سبب'], ['نص', 'سبب']] as [$body, $reason]) {
        expect(fn () => OpinionActions::edit($user, 'rating', $rating->id, $action->id, $body, $reason))
            ->toThrow(ValidationException::class);
    }

    expect($action->fresh()->body)->toBe('نص')->and($action->fresh()->edited_at)->toBeNull();
});

it('التعديل والحذف بصلاحيتيهما: الكتابة وحدها لا تكفي، وكلٌّ منهما مستقلة عن الأخرى', function () {
    $gov    = Governorate::factory()->create();
    $rating = edRating($gov);
    $writer = edUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    $action = OpinionActions::record($writer, 'rating', $rating->id, 'نص', 'in_progress');

    expect(fn () => OpinionActions::edit($writer, 'rating', $rating->id, $action->id, 'غيّرت', 'سبب'))
        ->toThrow(AuthorizationException::class);
    expect(fn () => OpinionActions::delete($writer, 'rating', $rating->id, $action->id, 'سبب'))
        ->toThrow(AuthorizationException::class);

    $editorOnly = edUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS_EDIT], $gov);
    expect(fn () => OpinionActions::delete($editorOnly, 'rating', $rating->id, $action->id, 'سبب'))
        ->toThrow(AuthorizationException::class);
    OpinionActions::edit($editorOnly, 'rating', $rating->id, $action->id, 'عدّلها غيره', 'سبب');   // لا يلزمه الكتابة

    $deleterOnly = edUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS_DELETE], $gov);
    expect(fn () => OpinionActions::edit($deleterOnly, 'rating', $rating->id, $action->id, 'ثالث', 'سبب'))
        ->toThrow(AuthorizationException::class);

    expect($action->fresh()->body)->toBe('عدّلها غيره')->and($action->fresh()->deleted_at)->toBeNull();
});

it('خارج نطاق المحافظات لا تعديل ولا حذف', function () {
    $gov    = Governorate::factory()->create();
    $other  = Governorate::factory()->create();
    $rating = edRating($gov);
    $owner  = edUser(ED_ALL, $gov);
    $action = OpinionActions::record($owner, 'rating', $rating->id, 'نص', 'in_progress');
    $out    = edUser(ED_ALL, $other);

    expect(fn () => OpinionActions::edit($out, 'rating', $rating->id, $action->id, 'غيّرت', 'سبب'))
        ->toThrow(AuthorizationException::class);
    expect(fn () => OpinionActions::delete($out, 'rating', $rating->id, $action->id, 'سبب'))
        ->toThrow(AuthorizationException::class);

    expect($action->fresh()->body)->toBe('نص')->and($action->fresh()->deleted_at)->toBeNull();
});

it('إجراء رأيٍ آخر أو محذوف لا يُمسّ بمعرّفه', function () {
    $gov = Governorate::factory()->create();
    $a   = edRating($gov);
    $b   = edRating($gov);
    $u   = edUser(ED_ALL, $gov);
    $onB = OpinionActions::record($u, 'rating', $b->id, 'على ب', 'in_progress');
    $onA = OpinionActions::record($u, 'rating', $a->id, 'على أ', 'in_progress');

    // معرّف إجراء ب مدسوس على رأي أ
    expect(fn () => OpinionActions::edit($u, 'rating', $a->id, $onB->id, 'غيّرت', 'سبب'))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => OpinionActions::delete($u, 'rating', $a->id, $onB->id, 'سبب'))
        ->toThrow(ModelNotFoundException::class);

    // المحذوف لا يُعدَّل ولا يُحذف ثانية
    OpinionActions::delete($u, 'rating', $a->id, $onA->id, 'سبب');
    expect(fn () => OpinionActions::edit($u, 'rating', $a->id, $onA->id, 'بعد الحذف', 'سبب'))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => OpinionActions::delete($u, 'rating', $a->id, $onA->id, 'سبب'))
        ->toThrow(ModelNotFoundException::class);

    expect($onB->fresh()->body)->toBe('على ب')->and($onB->fresh()->deleted_at)->toBeNull();
});

it('الحذف ناعم بسببٍ إجباري: الصفّ يبقى بمن حذفه وسببه', function () {
    $gov    = Governorate::factory()->create();
    $rating = edRating($gov);
    $user   = edUser(ED_ALL, $gov);
    $action = OpinionActions::record($user, 'rating', $rating->id, 'نص', 'in_progress');

    foreach (['', '  '] as $reason) {
        expect(fn () => OpinionActions::delete($user, 'rating', $rating->id, $action->id, $reason))
            ->toThrow(ValidationException::class);
    }
    expect($action->fresh()->deleted_at)->toBeNull();

    OpinionActions::delete($user, 'rating', $rating->id, $action->id, 'كُتب على الرأي الخطأ');

    $action->refresh();
    expect(OpinionAction::count())->toBe(1)
        ->and($action->deleted_at)->not->toBeNull()
        ->and($action->deleted_by)->toBe($user->id)
        ->and($action->delete_reason)->toBe('كُتب على الرأي الخطأ')
        ->and(OpinionActions::historyOf('rating', $rating->id))->toHaveCount(1);   // يبقى ظاهراً في السجل
});

it('حذف آخر إجراء يُعيد الحالة من الإجراء الباقي، وحذف الوحيد يُعيدها «جديد»', function () {
    $gov    = Governorate::factory()->create();
    $rating = edRating($gov);
    $user   = edUser(ED_ALL, $gov);
    $first  = OpinionActions::record($user, 'rating', $rating->id, 'بدأنا', 'in_progress');
    $last   = OpinionActions::record($user, 'rating', $rating->id, 'انتهى', 'done');

    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('done');

    OpinionActions::delete($user, 'rating', $rating->id, $last->id, 'خطأ');
    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('in_progress');

    OpinionActions::delete($user, 'rating', $rating->id, $first->id, 'خطأ');
    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('new')
        ->and(OpinionStatus::count())->toBe(0);
});

it('حذف إجراءٍ في الوسط لا يغيّر الحالة، ولا يُحسب «أُعيد فتحه» عبر المحذوف', function () {
    $gov    = Governorate::factory()->create();
    $rating = edRating($gov);
    $user   = edUser(ED_ALL, $gov);
    OpinionActions::record($user, 'rating', $rating->id, 'بدأنا', 'in_progress');
    $done = OpinionActions::record($user, 'rating', $rating->id, 'انتهى', 'done');
    OpinionActions::record($user, 'rating', $rating->id, 'عاد', 'in_progress');

    expect(OpinionActions::historyOf('rating', $rating->id)->first()->reopened)->toBeTrue();

    OpinionActions::delete($user, 'rating', $rating->id, $done->id, 'خطأ');

    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('in_progress')
        ->and(OpinionActions::historyOf('rating', $rating->id)->first()->reopened)->toBeFalse();
});

it('الصفحة: أزرار التعديل والحذف لمن يملكهما فقط، والتعديل والحذف يعملان', function () {
    $gov    = Governorate::factory()->create();
    $rating = edRating($gov);
    $user   = edUser(ED_ALL, $gov);
    $action = OpinionActions::record($user, 'rating', $rating->id, 'النص الأول', 'in_progress');

    $readOnly = edUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);
    Livewire::actingAs($readOnly)->test(Opinions::class)
        ->call('toggleRow', 'rating', $rating->id)
        ->assertDontSee('startEdit', false)
        ->assertDontSee('startDelete', false);

    $test = Livewire::actingAs($user)->test(Opinions::class)
        ->call('toggleRow', 'rating', $rating->id)
        ->assertSee('startEdit', false)
        ->assertSee('startDelete', false);

    $test->call('startEdit', $action->id)->assertSet('editBody', 'النص الأول')
        ->set('editBody', 'النص بعد التعديل')->call('saveEdit')
        ->assertHasErrors('reason')
        ->set('editReason', 'صياغة')->call('saveEdit')
        ->assertHasNoErrors()->assertSet('editingId', 0);

    expect($action->fresh()->body)->toBe('النص بعد التعديل');

    $test->call('startDelete', $action->id)->call('confirmDelete')->assertHasErrors('reason')
        ->set('deleteReason', 'خطأ')->call('confirmDelete')->assertHasNoErrors()->assertSet('deletingId', 0);

    expect($action->fresh()->deleted_at)->not->toBeNull()
        ->and(OpinionActions::statusOf('rating', $rating->id))->toBe('new');
});

it('الصفحة: من لا يملك الصلاحية يُمنع من استدعاء الإجراءات مباشرة', function () {
    $gov    = Governorate::factory()->create();
    $rating = edRating($gov);
    $user   = edUser(ED_ALL, $gov);
    $action = OpinionActions::record($user, 'rating', $rating->id, 'نص', 'in_progress');
    $writer = edUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], $gov);

    Livewire::actingAs($writer)->test(Opinions::class)->call('toggleRow', 'rating', $rating->id)
        ->call('startEdit', $action->id)->assertForbidden();
    Livewire::actingAs($writer)->test(Opinions::class)->call('toggleRow', 'rating', $rating->id)
        ->call('startDelete', $action->id)->assertForbidden();

    expect($action->fresh()->deleted_at)->toBeNull()->and($action->fresh()->edited_at)->toBeNull();
});
