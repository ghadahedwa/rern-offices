<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نوع «قائمة» لعناصر تجهيزات المقرات (كالسيارات: عمود `options` JSON `[{key,label}]` والقيمة المحفوظة مفتاح الخيار)،
 * وزرع بنود الفورم ذات القوائم النصية السبعة عناصر قائمة — **بمفاتيح خياراتها = قيم أعمدتها القديمة حرفياً**
 * (`available` · `working` · `prepaid` · `yes` …) فتبقى الكتابة المزدوجة والفلاتر القديمة سليمة.
 * وتُعاد ترتيب العناصر على ترتيب الفورم الحالي.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('office_equipment_items', function (Blueprint $table) {
            $table->json('options')->nullable()->after('kind');
        });

        $yesNo   = [['key' => 'available', 'label' => 'يوجد'], ['key' => 'not_available', 'label' => 'لا يوجد']];
        $meter   = [['key' => 'prepaid', 'label' => 'مسبق الدفع'], ['key' => 'invoice', 'label' => 'فاتورة'], ['key' => 'entity_meter', 'label' => 'عداد خاص بالجهة التابع لها المقر']];
        $debt    = [['key' => 'yes', 'label' => 'يوجد'], ['key' => 'no', 'label' => 'لا يوجد']];

        // ترتيب الفورم: برايل · الطابور · الكاميرات · (التسعة) · العدّادات الأربعة
        $lists = [
            1  => ['جهاز برايل لغة الإشارة', 'Braille_sign_device',     $yesNo],
            2  => ['منظم الدور كيوسيستم',    'queue_management_system', [['key' => 'working', 'label' => 'يعمل'], ['key' => 'not_working', 'label' => 'لا يعمل'], ['key' => 'not_available', 'label' => 'لا يوجد']]],
            3  => ['كاميرات المراقبة',       'surveillance_cameras',    [['key' => 'available', 'label' => 'يوجد'], ['key' => 'not_available', 'label' => 'لا يوجد'], ['key' => 'broken', 'label' => 'معطل']]],
            13 => ['عداد الكهرباء',          'electricity_meter_type',  $meter],
            14 => ['مديونية عداد الكهرباء',  'electricity_meter_debt',  $debt],
            15 => ['عداد المياه',            'water_meter_type',        $meter],
            16 => ['مديونية عداد المياه',    'water_meter_debt',        $debt],
        ];

        // التسعة الأعداد تنزل إلى المواضع ٤–١٢
        DB::table('office_equipment_items')->where('kind', 'count')->orderBy('order')->get()
            ->each(fn ($row, $i) => DB::table('office_equipment_items')->where('id', $row->id)->update(['order' => $i + 4]));

        $now = now();
        foreach ($lists as $order => [$name, $column, $options]) {
            DB::table('office_equipment_items')->insert([
                'name' => $name, 'kind' => 'list', 'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
                'legacy_column' => $column, 'order' => $order, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $ids = DB::table('office_equipment_items')->where('kind', 'list')->pluck('id');
        DB::table('office_equipment_values')->whereIn('office_equipment_item_id', $ids)->delete();
        DB::table('office_equipment_items')->whereIn('id', $ids)->delete();

        DB::table('office_equipment_items')->where('kind', 'count')->orderBy('order')->get()
            ->each(fn ($row, $i) => DB::table('office_equipment_items')->where('id', $row->id)->update(['order' => $i + 1]));

        Schema::table('office_equipment_items', function (Blueprint $table) {
            $table->dropColumn('options');
        });
    }
};
