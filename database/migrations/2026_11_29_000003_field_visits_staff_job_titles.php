<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * البند ١٤ «قوة المكتب» بالمسمّيات الوظيفية لا الدرجات (م. محمد عبده 2026-11-29: «المسمّيات اللي الناس
 * عارفاها مش الدرجة» — ٨ بالضبط): + موثق · + مراجع مساحي · − باحث قانوني.
 * الجدول كان فارغاً على السيرفر وقت التغيير (عُدَّ قبلها) فلا بيانات تضيع بحذف الأعمدة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            $table->unsignedSmallInteger('staff_notary')->nullable()->after('staff_branch_head');
            $table->unsignedSmallInteger('staff_survey_reviewer')->nullable()->after('staff_worker');
        });

        // ومعها الرقم القومي والهاتف (طلب المستخدمة 2026-11-29): القائم بالزيارة باسمه وحده
        Schema::table('field_visits', function (Blueprint $table) {
            $table->dropColumn(['staff_legal', 'visitor_national_id', 'visitor_phone']);
        });
    }

    public function down(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            $table->string('visitor_national_id', 14)->nullable()->after('visitor_name');
            $table->string('visitor_phone', 11)->nullable()->after('visitor_national_id');
            $table->unsignedSmallInteger('staff_legal')->nullable()->after('staff_clerk');
        });

        Schema::table('field_visits', function (Blueprint $table) {
            $table->dropColumn(['staff_notary', 'staff_survey_reviewer']);
        });
    }
};
