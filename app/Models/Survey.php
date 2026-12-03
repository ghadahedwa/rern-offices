<?php

namespace App\Models;

use App\Support\Surveys\QuestionTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * استبيانٌ مبنيٌّ من شاشة «الاستبيانات» (منشئ الاستبيانات).
 *
 * الحالات: مسودّة (تُعدَّل بحرية ولا تستقبل) ← منشور (يستقبل، **وأسئلته مقفولة**) ↔ مغلق (لا يستقبل
 * وتبقى الردود). المنشور لا يُعدَّل بل يُنسخ منه استبيانٌ جديد — وإلا فسدت الردود القديمة.
 */
class Survey extends Model
{
    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_CLOSED    = 'closed';
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_CLOSED];

    public const AUDIENCE_INTERNAL = 'internal';
    public const AUDIENCE_PUBLIC   = 'public';
    public const AUDIENCES = [self::AUDIENCE_INTERNAL, self::AUDIENCE_PUBLIC];

    public const DEDUPE_NONE   = 'none';
    public const DEDUPE_DEVICE = 'device';
    public const DEDUPE_OFFICE = 'office';
    public const DEDUPES = [self::DEDUPE_NONE, self::DEDUPE_DEVICE, self::DEDUPE_OFFICE];

    public const MANAGE_PERMISSION    = 'surveys.manage';
    public const RESPONSES_PERMISSION = 'surveys.responses';
    public const PERMISSIONS = [self::MANAGE_PERMISSION, self::RESPONSES_PERMISSION];

    public const TOKEN_LENGTH = 24;

    protected $fillable = [
        'title', 'intro', 'status', 'audience', 'dedupe', 'asks_office', 'token',
        'copied_from_id', 'created_by', 'published_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'asks_office'  => 'boolean',
            'published_at' => 'datetime',
            'closed_at'    => 'datetime',
        ];
    }

    public static function canManage(?User $user): bool
    {
        return (bool) $user && ($user->hasRole('super-admin') || $user->can(self::MANAGE_PERMISSION));
    }

    /** يدخل شاشة الاستبيانات أصلاً؟ — المدير يبني، وصاحب الردود يطالع ما أُسند لأدواره */
    public static function canOpenList(?User $user): bool
    {
        return self::canManage($user) || (bool) $user?->can(self::RESPONSES_PERMISSION);
    }

    /**
     * يرى ردود هذا الاستبيان؟ السوبر أدمن دائماً · وغيره بصلاحية `surveys.responses` **و**دورٍ من أدوار
     * الاستبيان (`survey_role`). والمسودّة لا ردود لها. ونطاق المحافظات يُطبَّق فوق هذا (SurveyResponsesQuery).
     */
    public function canViewResponses(?User $user): bool
    {
        if (! $user || $this->isDraft()) {
            return false;
        }
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->can(self::RESPONSES_PERMISSION)
            && $this->roles()->whereIn('roles.id', $user->roles()->pluck('roles.id'))->exists();
    }

    /** الاستبيانات التي يرى المستخدم ردودها — نفس قاعدة canViewResponses استعلاماً (للقائمة) */
    public function scopeResponsesViewableBy(Builder $query, ?User $user): Builder
    {
        $query->where('status', '!=', self::STATUS_DRAFT);

        if ($user?->hasRole('super-admin')) {
            return $query;
        }
        if (! $user?->can(self::RESPONSES_PERMISSION)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $user->roles()->pluck('roles.id')));
    }

    public function questions(): HasMany
    {
        return $this->hasMany(SurveyQuestion::class)->orderBy('position')->orderBy('id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(SurveyResponse::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'survey_role');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function isPublic(): bool
    {
        return $this->audience === self::AUDIENCE_PUBLIC;
    }

    /** «مرة لكل مقر» تستلزم سؤال المقر — فالمصدر الواحد لها هنا لا في الفورم */
    public function asksOffice(): bool
    {
        return $this->asks_office || $this->dedupe === self::DEDUPE_OFFICE;
    }

    /** رابط التعبئة: العام برمزه، والداخلي بمعرّفه خلف الدخول */
    public function fillUrl(): string
    {
        return $this->isPublic() && $this->token
            ? route('surveys.public', $this->token)
            : route('surveys.fill', $this);
    }

    public static function newToken(): string
    {
        do {
            $token = Str::random(self::TOKEN_LENGTH);
        } while (self::where('token', $token)->exists());

        return $token;
    }

    /**
     * نسخةٌ مسودّة من الاستبيان بأسئلته (للتعديل بعد النشر) — المعرّفات جديدة، وشرط الظهور
     * يُعاد ربطه بالأسئلة المنسوخة لا الأصلية.
     */
    public function duplicate(User $by): self
    {
        return DB::transaction(function () use ($by) {
            $copy = self::create([
                'title'          => mb_substr(__('home.sv_copy_title', ['title' => $this->title]), 0, 200),
                'intro'          => $this->intro,
                'status'         => self::STATUS_DRAFT,
                'audience'       => $this->audience,
                'dedupe'         => $this->dedupe,
                'asks_office'    => $this->asks_office,
                'copied_from_id' => $this->id,
                'created_by'     => $by->id,
            ]);
            $copy->roles()->sync($this->roles()->pluck('roles.id'));

            $map = [];
            foreach ($this->questions as $question) {
                $new = $copy->questions()->create($question->only(['position', 'type', 'label', 'help', 'required', 'options', 'settings', 'show_if_value']));
                $map[$question->id] = $new;
            }
            foreach ($this->questions as $question) {
                if ($question->show_if_question_id && isset($map[$question->show_if_question_id])) {
                    $map[$question->id]->update(['show_if_question_id' => $map[$question->show_if_question_id]->id]);
                }
            }

            return $copy;
        });
    }

    /** عدد الأسئلة التي لها إجابة (بلا عناوين الأقسام) */
    public function answerableCount(): int
    {
        return $this->questions->filter(fn ($q) => QuestionTypes::isAnswerable($q->type))->count();
    }
}
