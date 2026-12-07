<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «يظهر في بوابة المقرات» (طلب المستخدمة 2026-12-07): الاستبيان العام المنشور يظهر كارتاً في لينك البوابة الواحد
 * بجانب كارتَي البحث الميداني والاحتياجات. الافتراضي مقفول — فلا يظهر شيءٌ إلا بعلامتها. عمودٌ على جدول الموديول وحده.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surveys', function (Blueprint $table) {
            $table->boolean('in_portal')->default(false)->after('asks_visit_date');
        });
    }

    public function down(): void
    {
        Schema::table('surveys', function (Blueprint $table) {
            $table->dropColumn('in_portal');
        });
    }
};
