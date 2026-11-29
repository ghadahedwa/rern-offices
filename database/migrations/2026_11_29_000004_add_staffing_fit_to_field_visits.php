<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * البند ١٦ «تناسب قوة المكتب مع عدد المعاملات» (م. محمد عبده 2026-11-29): fit · surplus · shortage —
 * المسمّيات في FieldVisit::CHOICES. nullable كباقي البنود (الزيارات السابقة له بلا إجابة).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            $table->string('staffing_fit', 20)->nullable()->after('service_level');
        });
    }

    public function down(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            $table->dropColumn('staffing_fit');
        });
    }
};
