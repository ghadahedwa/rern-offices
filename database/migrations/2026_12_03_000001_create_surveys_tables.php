<?php

use App\Models\Survey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * منشئ الاستبيانات (طلب العميل 2026-12-02، بنموذجٍ وافقت عليه المستخدمة): الأسئلة **بيانات** تُكتب
 * من شاشة لا كودٌ لكل استمارة. أربعة جداول + ربط الاستبيان بالأدوار التي ترى ردوده.
 *
 * ⚠️ موديولٌ معزول: **لا عمود يُضاف إلى جدولٍ قائم** — فالتراجع عنه `migrate:rollback` وحده.
 * ⚠️ «مرة لكل مقر» فهرسٌ فريد على (الاستبيان · `office_key`): الكود يملأ `office_key` برقم المقر
 *    حين يكون الاستبيان «مرة لكل مقر» ويتركه NULL غير ذلك — وNULL متمايزة في MySQL وsqlite،
 *    فالاستبيانات الأخرى تقبل ردوداً كثيرة للمقر نفسه.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surveys', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('intro')->nullable();
            $table->string('status', 20)->default('draft');      // draft | published | closed
            $table->string('audience', 20)->default('internal'); // internal | public
            $table->string('dedupe', 20)->default('none');       // none | device | office
            $table->boolean('asks_office')->default(false);      // المحافظة ← المقر أول الاستبيان
            $table->string('token', 32)->nullable()->unique();   // الرابط العام
            $table->foreignId('copied_from_id')->nullable()->constrained('surveys')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        // الأدوار التي ترى ردود الاستبيان (فوق صلاحية surveys.responses ونطاق المحافظات)
        Schema::create('survey_role', function (Blueprint $table) {
            $table->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['survey_id', 'role_id']);
        });

        Schema::create('survey_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('type', 20);                          // App\Support\Surveys\QuestionTypes
            $table->string('label', 500);
            $table->string('help', 500)->nullable();
            $table->boolean('required')->default(false);
            $table->json('options')->nullable();                 // [{key, label}] — الإجابة تحفظ المفتاح
            $table->json('settings')->nullable();                // {min, max} للرقم
            // شرط الظهور (المرحلة ج): يظهر إذا كانت إجابة سؤالٍ قبله = قيمة
            $table->foreignId('show_if_question_id')->nullable()->constrained('survey_questions')->nullOnDelete();
            $table->string('show_if_value', 50)->nullable();
            $table->timestamps();

            $table->index(['survey_id', 'position']);
        });

        Schema::create('survey_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $table->foreignId('governorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('office_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('office_key')->nullable(); // = office_id حين «مرة لكل مقر»
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('device_token', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->unique(['survey_id', 'office_key'], 'survey_responses_office_unique');
            $table->index(['survey_id', 'device_token']);
            $table->index(['survey_id', 'created_at']);
        });

        Schema::create('survey_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('response_id')->constrained('survey_responses')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('survey_questions')->cascadeOnDelete();
            $table->text('value_text')->nullable();               // نص · مفتاح خيار (سطرٌ لكل خيار في المتعدد)
            $table->decimal('value_number', 15, 2)->nullable();   // رقم · نجوم · مقياس
            $table->date('value_date')->nullable();
            $table->timestamps();

            $table->index(['question_id', 'response_id']);
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (Survey::PERMISSIONS as $name) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            foreach (['super-admin', 'admin'] as $roleName) {
                Role::where('name', $roleName)->first()?->givePermissionTo($permission);
            }
        }
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_answers');
        Schema::dropIfExists('survey_responses');
        Schema::dropIfExists('survey_questions');
        Schema::dropIfExists('survey_role');
        Schema::dropIfExists('surveys');

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::whereIn('name', Survey::PERMISSIONS)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
