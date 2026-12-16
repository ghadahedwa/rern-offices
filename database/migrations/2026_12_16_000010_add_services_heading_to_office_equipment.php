<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * عنوان «الخدمات والتجهيزات» أول قائمة تجهيزات المقر (القسم الأول في فورم المقر) قبل «الأجهزة والمعدات».
 * يزيح ترتيب ما قبله موضعاً واحداً. قوائم الخدمات الست تدخل تحته حين تُنقل.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('office_equipment_items')->where('name', 'الخدمات والتجهيزات')->where('kind', 'heading')->exists()) {
            return;
        }

        DB::table('office_equipment_items')->increment('order');

        DB::table('office_equipment_items')->insert([
            'name' => 'الخدمات والتجهيزات', 'kind' => 'heading', 'order' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $deleted = DB::table('office_equipment_items')->where('name', 'الخدمات والتجهيزات')->where('kind', 'heading')->delete();

        if ($deleted) {
            DB::table('office_equipment_items')->decrement('order');
        }
    }
};
