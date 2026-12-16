<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نوع ثالث لعناصر تجهيزات السيارات: «قائمة» (`kind = list`) يكتب المدير خياراتها بنفسه كسؤال الاختيار في
 * منشئ الاستبيانات. الخيارات JSON على العنصر `[{key, label}]` والقيمة المحفوظة (`status`) هي **المفتاح** (`o1`…)
 * فيتبع تغيير الاسم كل السيارات. بلا أثر على العناصر الحالية (العدد والحالة).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_equipment_items', function (Blueprint $table) {
            $table->json('options')->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_equipment_items', function (Blueprint $table) {
            $table->dropColumn('options');
        });
    }
};
