<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * «الإجراء المتخذ» على آراء المواطنين — المرحلة ١ (المحرّك بلا شكل).
 *
 * جدولان جديدان **لا يمسّان جداول الآراء**، والتراجع `migrate:rollback --step=1`:
 *  - `opinion_statuses`: حالة الرأي. الرأي بلا صفٍّ هنا = «جديد» (بلا تعبئة للقديم).
 *  - `opinion_actions`: سجل الإجراءات المتتابع (لا يُعدَّل ولا يُحذف).
 * الرأي يُعرَّف بـ(`kind`، `source_id`) كما في اتحاد OpinionsQuery — لا بالنص — فنصّا
 * الخدمات الإلكترونية (`digital_problem`/`digital_reason`) لرأيٍ واحد سجلّان مستقلان.
 *
 * وصلاحية `feedback.actions` (كتابة الإجراء) مستقلة عن قراءة «آراء المواطنين» —
 * تُمنح لـ`super-admin`/`admin` فقط، والباقي من شاشة الأدوار.
 */
return new class extends Migration
{
    private const PERMISSION = 'feedback.actions';

    public function up(): void
    {
        Schema::create('opinion_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->unsignedBigInteger('source_id');
            $table->string('status', 12);                 // in_progress | done
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['kind', 'source_id']);
            $table->index('status');
        });

        Schema::create('opinion_actions', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->unsignedBigInteger('source_id');
            $table->text('body');
            $table->string('status_after', 12);           // الحالة التي صار إليها الرأي بهذا الإجراء
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();  // سجلٌّ لا يتحدّث

            $table->index(['kind', 'source_id']);
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $permission = Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

        foreach (['super-admin', 'admin'] as $roleName) {
            Role::where('name', $roleName)->first()?->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opinion_actions');
        Schema::dropIfExists('opinion_statuses');

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::where('name', self::PERMISSION)->delete();
    }
};
