<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * مركز التنبيهات — المرحلة ١ (الأساس العام بلا شكل ظاهر).
 *
 * جدول **عام** لا يعرف شيئاً عن الآراء: يستعمله «الإجراء المتخذ» أولاً ثم المراسلات والاستبيانات
 * بلا هجرة. اسمه `app_notifications` لأن `notifications` لجدول Laravel الخاص بـNotifiable.
 *  - `subject_key` يربط التنبيه بموضوعه (مثل `new:rating:12`) فيُغلق عند الجميع حين يُتصرَّف فيه.
 *  - `read_at` خاص بكل مستخدم (صفٌّ لكل مستلم).
 *  - `users.notifications_muted`: مفتاح الكتم الشخصي — المكتوم لا يُنشأ له تنبيه.
 * وصلاحية `feedback.notifications` (الاستلام) تُمنح لـ`super-admin`/`admin` فقط، والباقي من شاشة الأدوار.
 * التراجع: `migrate:rollback --step=1`.
 */
return new class extends Migration
{
    private const PERMISSION = 'feedback.notifications';

    public function up(): void
    {
        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('subject_key', 80)->nullable();
            $table->json('data')->nullable();
            $table->string('url', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
            $table->index('subject_key');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notifications_muted')->default(false);
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $permission = Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

        foreach (['super-admin', 'admin'] as $roleName) {
            Role::where('name', $roleName)->first()?->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notifications_muted');
        });

        Schema::dropIfExists('app_notifications');

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::where('name', self::PERMISSION)->delete();
    }
};
