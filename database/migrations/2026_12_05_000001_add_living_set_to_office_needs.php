<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * خانة «انتريه» (عدد) في أثاث استبيان احتياجات المقرات — كباقي أعمدة الأعداد: nullable (الفارغ «لم يُطلب»).
 */
return new class extends Migration
{
    public function up(): void
    {
        // الهجرة الأولى تبني الأعمدة من الثابت، فقاعدةٌ جديدة (الاختبارات) فيها العمود أصلاً
        if (Schema::hasColumn('office_needs', 'f_living_set')) {
            return;
        }

        Schema::table('office_needs', function (Blueprint $table) {
            $table->unsignedSmallInteger('f_living_set')->nullable()->after('f_floodlights');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('office_needs', 'f_living_set')) {
            return;
        }

        Schema::table('office_needs', function (Blueprint $table) {
            $table->dropColumn('f_living_set');
        });
    }
};
