<?php

use App\Models\OfficeNeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * استبيان احتياجات المقرات (طلب م. محمد عبده 2026-12-02): رابطٌ سرّي ثانٍ بلا حسابات، و**صفٌّ واحد
 * لكل مقر** (فهرسٌ فريد) — الإرسال يعدّله ولا تُحفظ النسخ القديمة. الأعمدة من OfficeNeed.
 *
 * المقر `nullOnDelete` والمحافظة محفوظة معه (كالزيارات الميدانية).
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        OfficeNeed::VIEW_PERMISSION,
        OfficeNeed::DELETE_PERMISSION,
    ];

    public function up(): void
    {
        Schema::create('office_needs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('governorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('office_id')->nullable()->unique()->constrained()->nullOnDelete();

            // الخانات الإجبارية الخمس (مع المحافظة والمقر)
            $table->string('requester_name', 100);
            $table->date('reported_on');
            $table->text('address');

            foreach (array_keys(OfficeNeed::CONSTRUCTION) as $column) {
                $table->boolean($column)->default(false);
            }
            foreach (OfficeNeed::countColumns() as $column) {
                $table->unsignedSmallInteger($column)->nullable();
            }
            $table->text('notes')->nullable();

            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['governorate_id', 'reported_on']);
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $name) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            foreach (['super-admin', 'admin'] as $roleName) {
                Role::where('name', $roleName)->first()?->givePermissionTo($permission);
            }
        }
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('office_needs');

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::whereIn('name', self::PERMISSIONS)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
