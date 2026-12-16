<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * قوائم الخدمات الست (المايكروفيلم · ذوو الإعاقة · الحماية المدنية · تصوير المستندات · البوفيه · عقد النظافة)
 * عناصر «قائمة» تحت عنوان «الخدمات والتجهيزات». خياراتها تُقرأ من جداولها وقت التشغيل (بأسمائها الحالية على كل بيئة)،
 * **ومفتاح كل خيار `o{رقم صفّه القديم}`** — فيُربط بالعمود القديم (`legacy_column` = مفتاحه الأجنبي) بلا مطابقة أسماء.
 * الجداول والشاشات القديمة لا تُمسّ.
 */
return new class extends Migration
{
    private const LISTS = [
        // [الاسم في الفورم, الجدول, العمود الأجنبي في offices]
        ['الميكروفيلم',          'microfilm_options',              'microfilm_option_id'],
        ['تجهيزات ذوى الهمم',    'disabilities_access',            'disabilities_access_id'],
        ['الحماية المدنية',      'fire_safety',                    'fire_safety_id'],
        ['خدمة تصوير المستندات', 'documents_photocopying_service', 'document_photocopying_service_id'],
        ['البوفيه',              'buffet_service',                 'buffet_service_id'],
        ['عقد النظافة',          'cleanliness_contracts',          'cleanliness_contract_id'],
    ];

    public function up(): void
    {
        // ما بعد عنوان «الخدمات والتجهيزات» (ترتيب ٠) يُزاح ستة مواضع لتأخذ القوائم ١–٦
        DB::table('office_equipment_items')->where('order', '>=', 1)->increment('order', count(self::LISTS));

        $now = now();
        foreach (self::LISTS as $i => [$name, $table, $fk]) {
            $options = DB::table($table)->orderBy('id')->get()
                ->map(fn ($r) => ['key' => 'o'.$r->id, 'label' => $r->name])->values()->all();

            DB::table('office_equipment_items')->insert([
                'name' => $name, 'kind' => 'list', 'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
                'legacy_column' => $fk, 'order' => $i + 1, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $fks = array_column(self::LISTS, 2);
        $ids = DB::table('office_equipment_items')->whereIn('legacy_column', $fks)->pluck('id');

        DB::table('office_equipment_values')->whereIn('office_equipment_item_id', $ids)->delete();
        DB::table('office_equipment_items')->whereIn('id', $ids)->delete();
        DB::table('office_equipment_items')->where('order', '>', count(self::LISTS))->decrement('order', count(self::LISTS));
    }
};
