<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «مدى رضائك بشكل عام» — المحافظة والمقر والهاتف صارت إلزامية (قرار المستخدمة 2026-12-09).
 * أعمدة nullable: الصفوف السابقة (بلا مقر ولا هاتف) تبقى كما هي. FK بـnullOnDelete كباقي جداول البوابة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback_satisfactions', function (Blueprint $table) {
            $table->foreignId('governorate_id')->nullable()->after('score')->constrained()->nullOnDelete();
            $table->foreignId('office_id')->nullable()->after('governorate_id')->constrained()->nullOnDelete();
            $table->string('phone', 11)->nullable()->after('office_id');

            // مفاتيح قفل التكرار (هاتف · جهاز) + المقر — كجداول البوابة الأخرى
            $table->index(['phone', 'office_id']);
            $table->index(['device_token', 'office_id']);
        });
    }

    public function down(): void
    {
        Schema::table('feedback_satisfactions', function (Blueprint $table) {
            $table->dropIndex(['phone', 'office_id']);
            $table->dropIndex(['device_token', 'office_id']);
            $table->dropConstrainedForeignId('office_id');
            $table->dropConstrainedForeignId('governorate_id');
            $table->dropColumn('phone');
        });
    }
};
