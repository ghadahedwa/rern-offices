<?php

use App\Models\FeedbackMessage;
use App\Models\FeedbackRating;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OpinionAction;
use App\Models\OpinionStatus;
use App\Models\User;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\OpinionActions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** «الإجراء المتخذ» — المحرّك (المرحلة ١): الحالة بإجراء · القفل · النطاق · الصلاحية. */
function actionsUser(array $abilities, array $governorates): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($abilities);
    $user->governorates()->sync(collect($governorates)->pluck('id')->all());
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function actionsOffice(?Governorate $gov = null): Office
{
    return Office::factory()->public()->create(['governorate_id' => ($gov ?? Governorate::factory()->create())->id]);
}

function actionsRating(Office $office): FeedbackRating
{
    return FeedbackRating::factory()->create(['office_id' => $office->id, 'notes' => 'ملاحظة']);
}

it('الرأي بلا إجراء «جديد»، والإجراء يجعله قيد الإجراء ثم منتهياً ثم يُعاد فتحه بإجراء', function () {
    $gov    = Governorate::factory()->create();
    $rating = actionsRating(actionsOffice($gov));
    $user   = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], [$gov]);

    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('new');

    OpinionActions::record($user, 'rating', $rating->id, 'تم التواصل مع المقر', 'in_progress');
    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('in_progress');

    OpinionActions::record($user, 'rating', $rating->id, 'تم الحل', 'done');
    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('done');

    OpinionActions::record($user, 'rating', $rating->id, 'عاد المواطن بالشكوى', 'in_progress');
    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('in_progress')
        ->and(OpinionStatus::count())->toBe(1)               // صفٌّ واحد للرأي لا صفٌّ لكل تغيير
        ->and(OpinionActions::historyOf('rating', $rating->id))->toHaveCount(3)
        ->and(OpinionActions::historyOf('rating', $rating->id)->first()->body)->toBe('عاد المواطن بالشكوى')   // الأحدث أولاً
        ->and(OpinionAction::first()->user_id)->toBe($user->id);
});

it('لا تُغيَّر الحالة بلا نص: الإجراء الفارغ أو المسافات يُرفض ولا يُكتب شيء', function () {
    $gov    = Governorate::factory()->create();
    $rating = actionsRating(actionsOffice($gov));
    $user   = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], [$gov]);

    foreach (['', '   ', "\n\t"] as $body) {
        expect(fn () => OpinionActions::record($user, 'rating', $rating->id, $body, 'done'))
            ->toThrow(ValidationException::class);
    }

    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('new')
        ->and(OpinionAction::count())->toBe(0);
});

it('الحالة المكتوبة بإجراء قائمةٌ بيضاء: «جديد» والمجهول مرفوضان، والنص الطويل مرفوض', function () {
    $gov    = Governorate::factory()->create();
    $rating = actionsRating(actionsOffice($gov));
    $user   = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], [$gov]);

    foreach (['new', 'closed', ''] as $status) {
        expect(fn () => OpinionActions::record($user, 'rating', $rating->id, 'إجراء', $status))
            ->toThrow(ValidationException::class);
    }

    expect(fn () => OpinionActions::record($user, 'rating', $rating->id, str_repeat('ا', 2001), 'done'))
        ->toThrow(ValidationException::class)
        ->and(OpinionAction::count())->toBe(0);
});

it('القراءة وحدها لا تكتب: صاحب آراء المواطنين بلا feedback.actions يُرفض', function () {
    $gov    = Governorate::factory()->create();
    $rating = actionsRating(actionsOffice($gov));
    $reader = actionsUser([FeedbackAccess::OPINIONS], [$gov]);

    expect(fn () => OpinionActions::record($reader, 'rating', $rating->id, 'إجراء', 'done'))
        ->toThrow(AuthorizationException::class)
        ->and(OpinionAction::count())->toBe(0);
});

it('الكتابة وحدها لا تكفي: feedback.actions بلا قراءة الآراء تُرفض', function () {
    $gov    = Governorate::factory()->create();
    $rating = actionsRating(actionsOffice($gov));
    $writer = actionsUser([FeedbackAccess::ACTIONS], [$gov]);

    expect(fn () => OpinionActions::record($writer, 'rating', $rating->id, 'إجراء', 'done'))
        ->toThrow(AuthorizationException::class);
});

it('لا كتابة على رأي محافظةٍ ليست له ولا على بلا محافظات', function () {
    $mine   = Governorate::factory()->create();
    $other  = Governorate::factory()->create();
    $rating = actionsRating(actionsOffice($other));

    $user     = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], [$mine]);
    $nowhere  = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], []);

    foreach ([$user, $nowhere] as $who) {
        expect(fn () => OpinionActions::record($who, 'rating', $rating->id, 'إجراء', 'done'))
            ->toThrow(AuthorizationException::class);
    }

    expect(OpinionAction::count())->toBe(0);
});

it('رأيٌ غير موجود أو نوعٌ مجهول أو رأيٌ محذوف إلى السلة يُرفض', function () {
    $gov    = Governorate::factory()->create();
    $rating = actionsRating(actionsOffice($gov));
    $user   = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], [$gov]);

    expect(fn () => OpinionActions::record($user, 'rating', 999999, 'إجراء', 'done'))->toThrow(AuthorizationException::class)
        ->and(fn () => OpinionActions::record($user, 'nonsense', $rating->id, 'إجراء', 'done'))->toThrow(AuthorizationException::class);

    $rating->delete();

    expect(fn () => OpinionActions::record($user, 'rating', $rating->id, 'إجراء', 'done'))->toThrow(AuthorizationException::class);
});

it('معرّف رأي من نوعٍ آخر لا يُكتب عليه: النوع جزء من هوية الرأي', function () {
    $gov    = Governorate::factory()->create();
    $rating = actionsRating(actionsOffice($gov));
    $user   = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], [$gov]);

    // لا اقتراح بهذا المعرّف — التقييم رقمه لا يصلح لنوعٍ آخر
    expect(fn () => OpinionActions::record($user, 'suggestion', $rating->id, 'إجراء', 'done'))
        ->toThrow(AuthorizationException::class);
});

it('التاب الحسّاس لا يُكتب عليه إلا لمن يفتحه: صاحب العرض العام لا يكتب على بلاغ السلوك', function () {
    $gov     = Governorate::factory()->create();
    $office  = actionsOffice($gov);
    $message = FeedbackMessage::create([
        'type' => 'behavior', 'office_id' => $office->id, 'governorate_id' => $gov->id, 'body' => 'نص البلاغ',
    ]);

    $viewer = actionsUser([FeedbackAccess::VIEW, FeedbackAccess::ACTIONS], [$gov]);
    $opin   = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], [$gov]);

    expect(fn () => OpinionActions::record($viewer, 'behavior', $message->id, 'إجراء', 'done'))
        ->toThrow(AuthorizationException::class);

    OpinionActions::record($opin, 'behavior', $message->id, 'إجراء', 'in_progress');
    expect(OpinionActions::statusOf('behavior', $message->id))->toBe('in_progress');
});

it('السوبر أدمن يكتب على كل المحافظات', function () {
    Role::findOrCreate('super-admin', 'web');
    $admin  = tap(User::factory()->create())->assignRole('super-admin');
    $rating = actionsRating(actionsOffice());

    OpinionActions::record($admin, 'rating', $rating->id, 'إجراء', 'done');

    expect(OpinionActions::statusOf('rating', $rating->id))->toBe('done');
});

it('حالات صفوف الصفحة باستعلام واحد وبـ«جديد» لما بلا إجراء', function () {
    $gov = Governorate::factory()->create();
    $one = actionsRating(actionsOffice($gov));
    $two = actionsRating(actionsOffice($gov));
    $user = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], [$gov]);

    OpinionActions::record($user, 'rating', $one->id, 'إجراء', 'done');

    expect(OpinionActions::statusesFor('rating', [$one->id, $two->id]))
        ->toBe([$one->id => 'done', $two->id => 'new']);
});

it('صلاحية الكتابة تُمنح للسوبر أدمن والأدمن في الهجرة', function () {
    expect(FeedbackAccess::ALL)->toContain(FeedbackAccess::ACTIONS)
        ->and(\Spatie\Permission\Models\Permission::where('name', 'feedback.actions')->exists())->toBeTrue();
});

it('نصّا الخدمات الإلكترونية سجلّان مستقلان: الكتابة على نص المشكلة لا تلمس نص السبب ولا تُقبل على ما لا نص له', function () {
    $gov    = Governorate::factory()->create();
    $office = actionsOffice($gov);
    $user   = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], [$gov]);
    $digital = \App\Models\FeedbackDigitalRating::factory()->create(['office_id' => $office->id, 'q204' => 'مشكلة مكتوبة', 'q210' => null]);

    OpinionActions::record($user, 'digital_problem', $digital->id, 'إجراء', 'done');

    expect(OpinionActions::statusOf('digital_problem', $digital->id))->toBe('done')
        ->and(OpinionActions::statusOf('digital_reason', $digital->id))->toBe('new')
        // q210 فارغ فلا رأي «سبب» بهذا المعرّف — النوع جزء من الهوية
        ->and(fn () => OpinionActions::record($user, 'digital_reason', $digital->id, 'إجراء', 'done'))
        ->toThrow(AuthorizationException::class);
});

it('يميّز الإجراء الذي أعاد فتح رأيٍ منتهٍ، لا كل إجراء «قيد الإجراء»', function () {
    $gov    = Governorate::factory()->create();
    $rating = actionsRating(actionsOffice($gov));
    $user   = actionsUser([FeedbackAccess::OPINIONS, FeedbackAccess::ACTIONS], [$gov]);

    foreach ([['أ', 'in_progress'], ['ب', 'done'], ['ج', 'in_progress'], ['د', 'in_progress'], ['هـ', 'done']] as [$body, $status]) {
        OpinionActions::record($user, 'rating', $rating->id, $body, $status);
    }

    // الأحدث أولاً: هـ د ج ب أ — «ج» وحده تلا «منتهٍ» بـ«قيد الإجراء»
    expect(OpinionActions::historyOf('rating', $rating->id)->pluck('reopened', 'body')->all())
        ->toBe(['هـ' => false, 'د' => false, 'ج' => true, 'ب' => false, 'أ' => false]);
});
