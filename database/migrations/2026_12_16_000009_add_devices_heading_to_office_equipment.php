<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * عنوان «الأجهزة والمعدات» أول قائمة تجهيزات المقر — كما في فورم المقر الحالي (القسم الثاني من خطوة الخدمات).
 * عنوان «الخدمات والتجهيزات» يُضاف مع نقل القوائم الست (المايكروفيلم وأخواتها) فلا يبقى فارغاً.
 * العنوان بلا قيمة (لا يدخل التحقق ولا الحفظ ولا التقارير).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('office_equipment_items')->where('name', 'الأجهزة والمعدات')->exists()) {
            return;
        }

        DB::table('office_equipment_items')->insert([
            'name' => 'الأجهزة والمعدات', 'kind' => 'heading', 'order' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('office_equipment_items')->where('name', 'الأجهزة والمعدات')->where('kind', 'heading')->delete();
    }
};
