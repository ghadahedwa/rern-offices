<?php

namespace App\Models;

use App\Models\Concerns\HasFeedbackIdentity;
use App\Models\Concerns\NotifiesOnOpinion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * رسالة مواطن نصية في البوابة — نوعها في `type` وتعريفه في TYPES.
 *
 * TYPES هو **المصدر الواحد** للفورم (ما يُطلب ونصوصه) والتحقق والحماية وشاشة النتائج.
 * النصوص هنا inline كـ`FeedbackRating::CRITERIA` (استثناء البوابة العامة في CLAUDE.md)،
 * أما تسميات الشاشات الإدارية فمفاتيح `fr_msg_*` في home.php.
 *
 *   identity  required | optional — الاسم والرقم القومي (والهاتف إلزامي دائماً)
 *   national_id  اختياري: required = الرقم القومي إلزامي ولو كانت identity اختيارية (السلوك غير اللائق)
 *   office    هل المحافظة والمقر مطلوبان — false: رسالة للجمهورية كلها بلا مقر (فكرة التطوير)
 *   employee  required | optional | null — خانة اسم الموظف
 *   color     لون الشاشة من متغيّرات layouts/feedback
 *   access    view = صاحب feedback.view في محافظاته · super-admin = السوبر أدمن وحده (البلاغات)
 *   icon      أيقونة الشاشة في القائمة الجانبية (Flux)
 *   confidential  اختياري: true = لا IP ولا متصفح ولا بصمة جهاز مع الرسالة ولا مع رفضها
 *   identity_hint  اختياري: سطر قسم الهوية بدل الافتراضي · stepper  نصّ مؤشر الخطوات الثلاث (فكرة التطوير)
 */
class FeedbackMessage extends Model
{
    use HasFactory, HasFeedbackIdentity, NotifiesOnOpinion, SoftDeletes;

    public const TYPE_THANKS = 'thanks';

    public const TYPE_NEEDS = 'needs';

    public const TYPE_IDEA = 'idea';

    public const TYPE_PROBLEM = 'problem';

    public const TYPE_BEHAVIOR = 'behavior';

    public const TYPES = [
        // ⚠️ للسوبر أدمن وحده: النص قد يكشف إعاقة صاحبه مع اسمه ورقمه القومي (بيانات حساسة)
        self::TYPE_NEEDS => [
            'identity'          => 'required',
            'office'            => true,
            'employee'          => null,
            'color'             => 'needs',
            'access'            => 'super-admin',
            'icon'              => 'hand-raised',
            'eyebrow'           => 'صوتك مسموع',
            'title'             => ['اقتراح من', 'أصحاب الهمم'],
            'lead'              => 'سجّل ملاحظاتك واحتياجاتك لتيسير حصولك على الخدمة داخل المقرات.',
            'body_label'        => 'اكتب احتياجاتك',
            'body_placeholder'  => 'اكتب هنا ما تحتاجه لتيسير حصولك على الخدمة داخل المقر...',
            'stage_hint'        => 'أدخل بياناتك واختر المحافظة والمقر لكتابة احتياجاتك.',
            'submit'            => 'إرسال',
            'thanks_title'      => 'شكراً لمشاركتك',
            'thanks_text'       => 'وصلت ملاحظاتك واحتياجاتك بنجاح، وستؤخذ في الاعتبار لتيسير الخدمة.',
            'blocked_text'      => 'لا يتيح النظام إرسال أكثر من رسالة لهذا المقر كل أسبوع.',
        ],

        self::TYPE_THANKS => [
            'identity'          => 'required',
            'office'            => true,
            'employee'          => 'required',
            'color'             => 'thanks',
            'access'            => 'view',
            'icon'              => 'heart',
            'eyebrow'           => 'نقدّر كلمتك الطيبة',
            'title'             => ['إشادة', 'بمتميز'],
            'lead'              => 'قدّم لك أحد الموظفين خدمة متميزة؟ سجّل إشادة به تقديراً لتميّزه.',
            'employee_label'    => 'اسم الموظف',
            'employee_hint'     => 'الاسم كما عرفته، أو وصفه إن لم تعرف اسمه (مثل: موظف الشباك رقم ٣)',
            'body_label'        => 'نص الإشادة',
            'body_placeholder'  => 'اكتب هنا ما قدّمه لك الموظف من خدمة متميزة...',
            'stage_hint'        => 'أدخل بياناتك واختر المحافظة والمقر لكتابة الإشادة.',
            'submit'            => 'إرسال الإشادة',
            'thanks_title'      => 'شكراً لك',
            'thanks_text'       => 'وصلت إشادتك بنجاح. نقدّر حرصك على تقدير المتميزين.',
            'blocked_text'      => 'لا يتيح النظام إرسال أكثر من إشادة لهذا المقر كل أسبوع.',
        ],

        // فكرة لتطوير الخدمات — اختيارٌ داخل «تقديم اقتراح» (صفحتها تحمل عنوانه ومنتقي النوع)
        // **بلا مقر**: فكرة للجمهورية كلها. ولذلك للسوبر أدمن وحده — لا محافظة يُقصر عليها غيره.
        self::TYPE_IDEA => [
            'identity'          => 'required',
            'office'            => false,
            'employee'          => null,
            'color'             => 'suggestion',
            'access'            => 'super-admin',
            'icon'              => 'light-bulb',
            'eyebrow'           => 'صوتك مسموع',
            'title'             => ['تقديم', 'اقتراح'],
            'lead'              => 'لديك فكرة لتطوير الخدمة؟ اختر ما يخصّك من العناوين، أو اكتب مقترحك بحرية. رأيك يصنع الفرق.',
            'stepper'           => 'بياناتك وفكرتك',
            'body_label'        => 'اكتب فكرتك',
            'body_placeholder'  => 'اشرح فكرتك: ما الذي تقترح تغييره أو إضافته، وكيف ستفيد المواطنين...',
            'stage_hint'        => '',
            'submit'            => 'إرسال الفكرة',
            'thanks_title'      => 'شكراً لفكرتك',
            'thanks_text'       => 'وصلت فكرتك بنجاح، وستُدرس ضمن خطط تطوير الخدمات. نقدّر حرصك ومشاركتك.',
            'blocked_text'      => 'لا يتيح النظام إرسال أكثر من فكرة كل أسبوع.',
        ],

        // ⚠️ للسوبر أدمن وحده (قرار العميل): بلاغٌ عن مقر يتابعه مستوى الإدارة لا المقر نفسه.
        // ولا رقم متابعة بعد — مؤجَّل للتحديث القادم (قرار العميل).
        self::TYPE_PROBLEM => [
            'identity'          => 'required',
            'office'            => true,
            'employee'          => null,
            'color'             => 'problem',
            'access'            => 'super-admin',
            'icon'              => 'exclamation-triangle',
            'eyebrow'           => 'نهتم بحل مشكلتك',
            'title'             => ['', 'مشكلة'],
            'lead'              => 'واجهتك مشكلة داخل أحد المقرات، كالتأخير أو تعطّل الخدمة؟ أبلغنا بها لنعمل على حلّها.',
            'body_label'        => 'اكتب المشكلة',
            'body_placeholder'  => 'صف المشكلة التي واجهتك: ماذا حدث، ومتى، وأين داخل المقر...',
            'stage_hint'        => 'أدخل بياناتك واختر المحافظة والمقر لكتابة المشكلة.',
            'submit'            => 'إرسال البلاغ',
            'thanks_title'      => 'وصل بلاغك',
            'thanks_text'       => 'تم تسجيل بلاغك بنجاح، وسيُعرض على الإدارة المختصة. نشكرك على حرصك.',
            'blocked_text'      => 'لا يتيح النظام إرسال أكثر من بلاغ عن مشكلة لهذا المقر كل أسبوع.',
        ],

        // بلاغٌ بسرية (قرار العميل): الاسم واسم الموظف اختياريان، والهاتف والرقم القومي إلزاميان، و`confidential` — لا IP ولا متصفح
        // ولا بصمة جهاز مع البلاغ ولا مع رفضه. فالمجهول بلا قفل أسبوع (لا مفتاح يُقفل به)، ويبقى
        // عليه سقف الخط اليومي للمقر (في الذاكرة المؤقتة، لا مع البلاغ). للسوبر أدمن وحده.
        self::TYPE_BEHAVIOR => [
            'identity'          => 'optional',
            'office'            => true,
            'employee'          => 'optional',
            'national_id'       => 'required',
            'confidential'      => true,
            'color'             => 'danger',
            'access'            => 'super-admin',
            'icon'              => 'shield-exclamation',
            'eyebrow'           => 'نحمي حقك',
            'title'             => ['سلوك', 'غير لائق'],
            'lead'              => 'سوء المعاملة أو طلب مبالغ غير مستحقة أو الوساطة أو استغلال المواطنين أو أي مخالفة، مع إمكانية الإبلاغ بسرية.',
            'identity_hint'     => 'بياناتك الشخصية لا يطّلع عليها إلا مدير النظام، ولا يُحفظ مع البلاغ ما يدل على جهازك.',
            'employee_label'    => 'اسم الموظف',
            'employee_hint'     => 'الاسم إن عرفته، أو وصفه (مثل: موظف الشباك رقم ٣)',
            'body_label'        => 'اكتب ما حدث',
            'body_placeholder'  => 'صف ما حدث: ماذا طُلب منك أو كيف عوملت، ومتى، وأين داخل المقر...',
            'stage_hint'        => 'اختر المحافظة والمقر لكتابة البلاغ.',
            'submit'            => 'إرسال البلاغ',
            'thanks_title'      => 'وصل بلاغك',
            'thanks_text'       => 'تم تسجيل بلاغك بسرية، وسيُعرض على الإدارة المختصة. نشكرك على شجاعتك وحرصك.',
            'blocked_text'      => 'لا يتيح النظام إرسال أكثر من بلاغ عن سلوك لهذا المقر كل أسبوع بالبيانات نفسها.',
        ],
    ];

    /**
     * ألوان `color` بقيمها — للشاشات الإدارية (نقطة النوع في لوحة النتائج)، فمتغيّرات البوابة
     * لا تصلها. ⚠️ تُحدَّث مع ألوان layouts/feedback إن تغيّرت.
     */
    public const COLOR_HEX = [
        'needs' => '#7a5aa6', 'thanks' => '#3f8a57', 'suggestion' => '#2f7d78',
        'problem' => '#c8742c', 'danger' => '#b8544a',
    ];

    protected $fillable = [
        'type', 'governorate_id', 'office_id',
        'name', 'national_id', 'phone', 'device_token',
        'employee_name', 'body',
        'ip_address', 'user_agent',
    ];

    /** مفاتيح الأنواع المفعَّلة — قيد الراوت وقائمة الحماية البيضاء. */
    public static function types(): array
    {
        return array_keys(self::TYPES);
    }

    public static function isType(string $type): bool
    {
        return array_key_exists($type, self::TYPES);
    }

    /** تعريف النوع — ⚠️ النوع المجهول استثناء لا سقوط إلى نوعٍ آخر. */
    public static function config(string $type): array
    {
        return self::TYPES[$type] ?? throw new \InvalidArgumentException("نوع رسالة غير معروف: {$type}");
    }

    /** بلاغٌ بسرية: لا IP ولا متصفح ولا بصمة جهاز معه (انظر TYPE_BEHAVIOR). */
    public static function isConfidential(string $type): bool
    {
        return (bool) (self::config($type)['confidential'] ?? false);
    }

    /** هل يُطلب للنوع محافظة ومقر؟ */
    public static function needsOffice(string $type): bool
    {
        return (bool) self::config($type)['office'];
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where($query->qualifyColumn('type'), $type);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class)->withTrashed();
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }
}
