<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «اسم القائم بالزيارة» و«تاريخ الزيارة» كإعدادٍ جاهز في الاستبيان (طلب المستخدمة 2026-12-07، على نمط البحث
 * الميداني): خانتان في `surveys` تُفعَّلان لكل استبيان (الافتراضي مقفول فلا يتغيّر شيءٌ في القائم)، وعمودان على الرد
 * نفسه لا في الإجابات — فيُفلتر التاريخ ويُرتَّب ويُصدَّر. ⚠️ أعمدة على جداول الموديول وحده — التراجع rollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surveys', function (Blueprint $table) {
            $table->boolean('asks_name')->default(false)->after('asks_office');
            $table->boolean('asks_visit_date')->default(false)->after('asks_name');
        });

        Schema::table('survey_responses', function (Blueprint $table) {
            $table->string('respondent_name', 100)->nullable()->after('user_id');
            $table->date('visited_on')->nullable()->after('respondent_name');
            $table->index(['survey_id', 'visited_on']);
        });
    }

    public function down(): void
    {
        Schema::table('survey_responses', function (Blueprint $table) {
            $table->dropIndex(['survey_id', 'visited_on']);
            $table->dropColumn(['respondent_name', 'visited_on']);
        });

        Schema::table('surveys', function (Blueprint $table) {
            $table->dropColumn(['asks_name', 'asks_visit_date']);
        });
    }
};
