<?php

namespace App\Models\Concerns;

use App\Support\Notifications\OpinionNotifications;

/**
 * يُنبّه مستلمي «الإجراء المتخذ» حين يُنشأ رأي (موديلات الآراء الأربعة).
 * التنبيه تابعٌ: فشله لا يُسقط حفظ رأي المواطن (`OpinionNotifications::guarded`).
 */
trait NotifiesOnOpinion
{
    public static function bootNotifiesOnOpinion(): void
    {
        static::created(fn ($model) => OpinionNotifications::opinionCreated($model));
    }
}
