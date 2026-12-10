<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * تعديل الإجراء المتخذ وحذفه (طلب 2026-12-10) — بلا مسحٍ للأثر:
 *  - التعديل يحفظ **النص الأصلي** (`original_body`، مرة واحدة عند أول تعديل) ومن عدّل ومتى وسببه.
 *  - الحذف **ناعم**: يبقى الصفّ ظاهراً مشطوباً بمن حذفه وسببه، وحالة الرأي تُحسب من آخر إجراء باقٍ.
 * والصلاحيتان مستقلتان عن `feedback.actions` — للـ`super-admin`/`admin` فقط، والباقي من شاشة الأدوار.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['feedback.actions.edit', 'feedback.actions.delete'];

    public function up(): void
    {
        Schema::table('opinion_actions', function (Blueprint $table) {
            $table->text('original_body')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('edit_reason', 500)->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('delete_reason', 500)->nullable();
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);

            foreach (['super-admin', 'admin'] as $roleName) {
                Role::where('name', $roleName)->first()?->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        Schema::table('opinion_actions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('edited_by');
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropColumn(['original_body', 'edited_at', 'edit_reason', 'deleted_at', 'delete_reason']);
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::whereIn('name', self::PERMISSIONS)->delete();
    }
};
