<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الرقم القومي للعامل بالتعاقد — طلب م. محمد عبده 2026-12-15 («بنجمع الداتا من الأول»).
 *
 * يُملأ من ملف «تحديث بيانات العاملين» (إلزامي فيه). ⚠️ nullable: العاملون القائمون
 * بلا رقم حتى ترفع محافظتهم ملفها. وفريد — NULL متمايزة على المحرّكين.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contractors', function (Blueprint $table) {
            $table->string('national_id', 14)->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('contractors', function (Blueprint $table) {
            $table->dropUnique(['national_id']);
            $table->dropColumn('national_id');
        });
    }
};
