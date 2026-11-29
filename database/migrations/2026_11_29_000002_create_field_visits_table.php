<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * البحث الميداني (طلب العميل 2026-11-29): فورم برابطٍ سرّي بلا حسابات، وكل زيارةٍ صفٌّ
 * مستقل — بخلاف تقريري المفتش والمستشار (نسخة واحدة على `offices`). البنود ومسمّياتها
 * في FieldVisit، والأعمدة نصّية بمفاتيحها.
 *
 * المقر `nullOnDelete` والمحافظة محفوظة معه: حذف مقرٍّ لا يمحو زياراته من تقرير محافظتها.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'offices.field-visits.view',
        'offices.field-visits.delete',
    ];

    public function up(): void
    {
        Schema::create('field_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('governorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('office_id')->nullable()->constrained()->nullOnDelete();
            $table->date('visited_on');

            // القائم بالزيارة — إلزامية (لا حسابات، فهي الدليل الوحيد على كاتب التقرير)
            $table->string('visitor_name', 100);
            $table->string('visitor_national_id', 14);
            $table->string('visitor_phone', 11);

            foreach (['structural', 'cleanliness', 'archive', 'work_schedule', 'citizen_treatment',
                      'qr_code', 'processing_speed', 'e_booking', 'shift_transfer', 'service_level'] as $column) {
                $table->string($column, 20)->nullable();
            }
            $table->unsignedInteger('daily_transactions')->nullable();

            foreach (['staff_branch_head', 'staff_admin_dev', 'staff_clerk', 'staff_legal',
                      'staff_finance', 'staff_data_entry', 'staff_worker'] as $column) {
                $table->unsignedSmallInteger($column)->nullable();
            }

            foreach (['development_proposals', 'citizen_harm', 'booking_obstacles',
                      'unjustified_obstacles', 'actions_taken'] as $column) {
                $table->text($column)->nullable();
            }

            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['governorate_id', 'visited_on']);
            $table->index(['office_id', 'visited_on']);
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
        Schema::dropIfExists('field_visits');

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::whereIn('name', self::PERMISSIONS)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
