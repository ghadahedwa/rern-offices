<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تاب «احتياجات المقر» وخطوته في فورم المقر (طلب المستخدمة 2026-12-14، «زي الزيارة الميدانية بالظبط»):
 * الاستبيان يُعدَّل من الرابط ومن داخل النظام، وهو واحدٌ للمقر فآخر تعديل يكتب فوق السابق — فسطر
 * «آخر تعديل» يقول مِن أين جاء ومَن كتبه. الاستبيانات القائمة كلها جاءت من الرابط.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('office_needs', function (Blueprint $table) {
            $table->string('updated_via', 10)->default('link')->after('user_agent');
            $table->foreignId('updated_by')->nullable()->after('updated_via')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('office_needs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn('updated_via');
        });
    }
};
