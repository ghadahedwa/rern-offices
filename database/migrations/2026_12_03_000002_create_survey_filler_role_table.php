<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «مَن يملأ الاستبيان؟» للاستبيان الداخلي — الأدوار التي يُطلب منها. الفارغ = كل مستخدمي النظام.
 * جدولٌ جديد لا عمودٌ على جدولٍ قائم (الموديول معزول، والتراجع rollback).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survey_filler_role', function (Blueprint $table) {
            $table->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['survey_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_filler_role');
    }
};
