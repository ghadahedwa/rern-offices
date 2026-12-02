<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تاب «الزيارة الميدانية» في صفحة المقر (طلب م. محمد عبده 2026-12-02): الزيارة تُعدَّل من الرابط
 * ومن داخل النظام، والزيارة واحدةٌ للمقر فآخر تقرير يكتب فوق السابق — فسطر «آخر تعديل» يقول
 * مِن أين جاء ومَن كتبه. الزيارات القائمة كلها جاءت من الرابط.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            $table->string('updated_via', 10)->default('link')->after('user_agent');
            $table->foreignId('updated_by')->nullable()->after('updated_via')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn('updated_via');
        });
    }
};
