<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * `feedback.opinions` — شاشة «آراء المواطنين» وحدها بصلاحيةٍ مستقلة (طلب العميل 2026-12-09):
 * المفتش الذي يتفاعل مع النصوص الحرة لا يحتاج اللوحة ولا باقي شاشات النتائج.
 * تُمنح لـ`super-admin`/`admin` فقط؛ الأدوار الأخرى تُعلَّمها من شاشة الأدوار.
 * ومن له `feedback.view` يبقى يفتح الشاشة كما كان (لا يفقد أحدٌ شيئاً).
 */
return new class extends Migration
{
    private const PERMISSION = 'feedback.opinions';

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

        foreach (['super-admin', 'admin'] as $roleName) {
            Role::where('name', $roleName)->first()?->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::where('name', self::PERMISSION)->delete();
    }
};
