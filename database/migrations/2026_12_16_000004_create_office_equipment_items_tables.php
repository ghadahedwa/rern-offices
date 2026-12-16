<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «عناصر تجهيزات المقرات» قائمةً تُدار من «إدارة النظام» بدل الأعمدة التسعة الثابتة — بالنمط نفسه
 * الذي نُشر للسيارات (`vehicle_equipment_items`). هذه الهجرة تُنشئ القائمة وجدول القيم فقط؛ نقل
 * القيم هجرةٌ تالية، والأعمدة القديمة على `offices` لا تُمسّ.
 *
 * `legacy_column` يربط العنصر بعموده القديم فتنقل الهجرة التالية بلا مطابقة أسماء.
 * بنود الحالات في المقر (كاميرات · طابور · برايل · عدّادات) تبقى أعمدة ثابتة — خارج هذه القائمة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('office_equipment_items', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('kind', 10);                 // count | status
            $table->string('legacy_column')->nullable();
            $table->unsignedSmallInteger('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('office_equipment_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_equipment_item_id')->constrained('office_equipment_items')->restrictOnDelete();
            $table->unsignedInteger('count')->nullable();
            $table->string('status', 20)->nullable();
            $table->timestamps();
            $table->unique(['office_id', 'office_equipment_item_id'], 'off_equip_values_unique');
        });

        // بترتيب ظهورها في فورم المقر اليوم
        $rows = [
            ['ماكينات التحصيل',   'payment_machine_count'],
            ['أجهزة الكمبيوتر',   'computers_count'],
            ['شاشات العرض',       'monitors_count'],
            ['أجهزة الاسكانر',    'scanners_count'],
            ['الطابعات',          'printers_count'],
            ['أجهزة البصمة',      'fingerprints_count'],
            ['التكييفات',         'air_conditioners_count'],
            ['UPS',               'ups_count'],
            ['طفايات الحريق',     'fire_extinguishers_count'],
        ];

        $now = now();
        foreach ($rows as $i => [$name, $column]) {
            DB::table('office_equipment_items')->insert([
                'name' => $name, 'kind' => 'count', 'legacy_column' => $column,
                'order' => $i + 1, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('office_equipment_values');
        Schema::dropIfExists('office_equipment_items');
    }
};
