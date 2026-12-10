<?php

use App\Models\OfficeNeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// مستلزمات التشغيل (2026-12-10) — أعدادٌ nullable. الأعمدة تُنشأ إن لم تكن (القاعدة الجديدة تنشئها هجرة الجدول نفسها).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('office_needs', function (Blueprint $table) {
            foreach (array_keys(OfficeNeed::SUPPLIES) as $column) {
                if (! Schema::hasColumn('office_needs', $column)) {
                    $table->unsignedSmallInteger($column)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('office_needs', function (Blueprint $table) {
            foreach (array_keys(OfficeNeed::SUPPLIES) as $column) {
                if (Schema::hasColumn('office_needs', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
