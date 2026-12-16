<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «عناصر تجهيزات السيارات» قائمةً تُدار من «إدارة النظام» بدل الأعمدة الثابتة
 * (قرار العميل 2026-12-16). هذه الهجرة تُنشئ القائمة وجدول القيم فقط — نقل قيم
 * الأعمدة القديمة وربط تاب التجهيزات دفعةٌ لاحقة، والأعمدة القديمة لا تُمسّ.
 *
 * `legacy_column` يربط العنصر بعموده القديم فتنقل الهجرة اللاحقة بلا مطابقة أسماء.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_equipment_items', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('kind', 10);                 // count | status
            $table->string('legacy_column')->nullable();
            $table->unsignedSmallInteger('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vehicle_equipment_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_equipment_item_id')->constrained('vehicle_equipment_items')->restrictOnDelete();
            $table->unsignedInteger('count')->nullable();
            $table->string('status', 20)->nullable();
            $table->timestamps();
            $table->unique(['vehicle_id', 'vehicle_equipment_item_id'], 'veh_equip_values_unique');
        });

        $now = now();
        $rows = [
            ['لابتوب',            'count',  'laptops_count'],
            ['جهاز بصمة',         'count',  'fingerprints_count'],
            ['طابعات',            'count',  'printers_count'],
            ['ماكينات تحصيل',     'count',  'collection_machines_count'],
            ['MiFi',              'count',  'mifi_count'],
            ['شاشات',             'count',  null],
            ['المولد الكهربائي',  'status', 'generator_status'],
            ['كاميرات المراقبة',  'status', 'surveillance_cameras'],
            ['شنطة التنقلات',     'status', 'mobility_bag'],
        ];

        foreach ($rows as $i => [$name, $kind, $column]) {
            DB::table('vehicle_equipment_items')->insert([
                'name' => $name, 'kind' => $kind, 'legacy_column' => $column,
                'order' => $i + 1, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_equipment_values');
        Schema::dropIfExists('vehicle_equipment_items');
    }
};
