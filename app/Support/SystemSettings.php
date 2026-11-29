<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * جدول `system_settings` (مفتاح ← قيمة) — القراءة والكتابة المشتركة بين تجميد النظام
 * ورابط البحث الميداني.
 *
 * ⚠️ جدولٌ غير موجود (نشرٌ بلا migrate) = قيمة فارغة لا ٥٠٠: تجميد النظام يُقرأ في كل طلب.
 */
class SystemSettings
{
    public static function get(string $key): ?string
    {
        try {
            return DB::table('system_settings')->where('key', $key)->value('value');
        } catch (QueryException) {
            return null;
        }
    }

    public static function put(string $key, string $value, ?User $by): void
    {
        DB::table('system_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'updated_by' => $by?->id, 'updated_at' => now()],
        );
    }
}
