<?php

namespace App\Support\FeedbackResults;

use App\Models\FeedbackMessage;
use App\Models\User;

/**
 * صلاحيات موديول نتائج رأي المواطن ونطاق محافظاته — المصدر الواحد.
 *
 * الحُرّاس متفرّقة بالضرورة (٤ شاشات + تصدير + كنترولرات PDF + الحذف الجماعي)،
 * لأن كل إجراء يصل في طلب مستقل عن `mount`. فلو كتب كل موضع فحصه بنفسه
 * لافترقت المواضع مع أول تعديل — وفرْق حارس واحد ثغرة لا خطأ تنسيق.
 *
 * ⚠️ الصلاحية والنطاق شيئان مختلفان: `feedback.view` تقول «يدخل الشاشة»،
 *    و`governorateIds()` تقول «يرى بيانات أي محافظات». مَن له الصلاحية بلا
 *    محافظات يفتح الشاشة ويجدها فارغة — وهو السلوك الصحيح لا عطل.
 */
final class FeedbackAccess
{
    public const VIEW = 'feedback.view';

    public const EXPORT = 'feedback.export';

    public const DELETE = 'feedback.delete';

    /**
     * شاشة المحاولات المرفوضة — صلاحية مستقلة عن `VIEW` بقرار المستخدمة (2026-08-20).
     * السبب: الشاشة **أمنية لا تقريرية** (سبب الرفض، الـIP، بصمة المتصفح)،
     * فليست كل مَن يقرأ آراء المواطنين يحتاجها.
     */
    public const REJECTED = 'feedback.rejected';

    /**
     * شاشة «آراء المواطنين» وحدها — كل النصوص الحرة في تاباتٍ (طلب العميل 2026-12-09).
     * صلاحية مستقلة عن `VIEW`: صاحبها يرى هذه الشاشة فقط بلا لوحة ولا شاشات النتائج الأخرى،
     * ومن له `VIEW` يبقى يفتحها كما كان.
     */
    public const OPINIONS = 'feedback.opinions';

    /**
     * كتابة «الإجراء المتخذ» وتغيير حالة الرأي — مستقلة عن قراءة «آراء المواطنين» (قرار 2026-12-09):
     * يقرأ مَن لا يكتب. القواعد في OpinionActions.
     */
    public const ACTIONS = 'feedback.actions';

    /** تعديل نص إجراءٍ كُتب (بسببٍ إجباري، والأصل محفوظ) — مستقلة عن الكتابة. */
    public const ACTIONS_EDIT = 'feedback.actions.edit';

    /** حذف إجراء (ناعم، بسببٍ إجباري) — مستقلة عن الكتابة والتعديل. */
    public const ACTIONS_DELETE = 'feedback.actions.delete';

    /** استلام تنبيهات رأي المواطن (جديد · أُعيد فتحه · متأخر) — الكتم الشخصي في Notifier. */
    public const NOTIFICATIONS = 'feedback.notifications';

    /** كل صلاحيات الموديول — تقرأها الهجرة الزارعة وconfig/branches.php. */
    public const ALL = [
        self::VIEW, self::EXPORT, self::DELETE, self::REJECTED, self::OPINIONS,
        self::ACTIONS, self::ACTIONS_EDIT, self::ACTIONS_DELETE, self::NOTIFICATIONS,
    ];

    public static function canWriteActions(?User $user): bool
    {
        return (bool) $user?->can(self::ACTIONS);
    }

    /** يستلم تنبيهات «الإجراء المتخذ» ويرى جرسها وصفحتها (السوبر أدمن عبر Gate::before). */
    public static function canReceiveNotifications(?User $user): bool
    {
        return (bool) $user?->can(self::NOTIFICATIONS);
    }

    public static function canEditActions(?User $user): bool
    {
        return (bool) $user?->can(self::ACTIONS_EDIT);
    }

    public static function canDeleteActions(?User $user): bool
    {
        return (bool) $user?->can(self::ACTIONS_DELETE);
    }

    public static function canView(?User $user): bool
    {
        return (bool) $user?->can(self::VIEW);
    }

    /** شاشة «آراء المواطنين»: بصلاحيتها أو بالعرض العام (لا يفقد صاحب `VIEW` شاشةً كانت له). */
    public static function canViewOpinions(?User $user): bool
    {
        return (bool) ($user?->can(self::OPINIONS) || $user?->can(self::VIEW));
    }

    /**
     * تابات «آراء المواطنين» بترتيبها — لكلٍّ مصدر نصٍّ حر. «digital» نصّان: المشاكل المكتوبة
     * وأسباب عدم الاستخدام. وغير النصوص الاعتيادية الأربعة الأولى، البلاغات الحساسة لا يراها
     * إلا صاحب `OPINIONS` والسوبر أدمن.
     */
    public const OPINION_TABS = ['rating', 'suggestion', 'digital', 'thanks', 'needs', 'idea', 'problem', 'behavior'];

    /** تابات صاحب «عرض النتائج» وحده (كما كانت شاشاته) — الباقي بـ`OPINIONS`. */
    private const VIEW_TABS = ['rating', 'suggestion', 'digital', 'thanks'];

    public static function canViewOpinionTab(?User $user, string $tab): bool
    {
        if ($user === null || ! in_array($tab, self::OPINION_TABS, true)) {
            return false;
        }

        if ($user->hasRole('super-admin') || $user->can(self::OPINIONS)) {
            return true;
        }

        return $user->can(self::VIEW) && in_array($tab, self::VIEW_TABS, true);
    }

    /** @return array<int, string> التابات التي يفتحها المستخدم بترتيبها */
    public static function viewableOpinionTabs(?User $user): array
    {
        return array_values(array_filter(self::OPINION_TABS, fn (string $tab) => self::canViewOpinionTab($user, $tab)));
    }

    public static function canExport(?User $user): bool
    {
        return (bool) $user?->can(self::EXPORT);
    }

    public static function canDelete(?User $user): bool
    {
        return (bool) $user?->can(self::DELETE);
    }

    /** شاشة المحاولات المرفوضة وبطاقتها في اللوحة وسطرها في الملف المصدَّر. */
    public static function canViewRejected(?User $user): bool
    {
        return (bool) $user?->can(self::REJECTED);
    }

    /**
     * شاشة رسائل نوعٍ بعينه — حسب `access` في FeedbackMessage::TYPES:
     * الشكر لصاحب العرض كباقي الآراء، والبلاغات للسوبر أدمن وحده (قرار العميل).
     */
    public static function canViewMessages(?User $user, string $type): bool
    {
        if (! FeedbackMessage::isType($type) || $user === null) {
            return false;
        }

        return match (FeedbackMessage::config($type)['access']) {
            'view'        => self::canView($user),
            'super-admin' => $user->hasRole('super-admin'),
            default       => false,
        };
    }

    /** أنواع الرسائل التي يفتح المستخدم شاشاتها — للقائمة الجانبية. */
    public static function viewableMessageTypes(?User $user): array
    {
        return array_values(array_filter(
            FeedbackMessage::types(),
            fn (string $type) => self::canViewMessages($user, $type),
        ));
    }

    /**
     * معرّفات المحافظات التي يرى المستخدم بياناتها.
     *
     * **null = بلا حدّ** (super-admin وحده) — وليست مصفوفة فارغة، لأن الفارغة
     * معناها «لا يرى شيئاً» وهو ما يقع فعلاً لمستخدم بصلاحية بلا محافظات.
     * الخلط بين المعنيين يفتح كل البيانات لمن لا محافظة له.
     *
     * @return array<int, int>|null
     */
    public static function governorateIds(?User $user): ?array
    {
        if ($user === null) {
            return [];
        }

        if ($user->hasRole('super-admin')) {
            return null;
        }

        return $user->governorates()->pluck('governorates.id')->all();
    }
}
