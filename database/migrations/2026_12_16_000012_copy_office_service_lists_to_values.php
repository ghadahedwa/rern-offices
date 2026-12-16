<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ينقل مفاتيح قوائم الخدمات الست الأجنبية إلى `office_equipment_values.status` (`o{id}`).
 * يشمل المقرات المحذوفة ناعماً. صفٌّ يشير لخيارٍ غير موجود (يتيم) لا يُنقل ويُذكر عدده.
 * ⚠️ يطابق توزيع كل قائمة قبل وبعد ويرمي استثناءً إن اختلف. الأعمدة القديمة لا تُمسّ.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // ⚠️ الفلترة في PHP لا بـLIKE: الهروب بـ`\` غير قياسي في sqlite (الاختبارات) فيُسقط التطابق صامتاً
        foreach (DB::table('office_equipment_items')->where('kind', 'list')->whereNotNull('legacy_column')->get()->filter(fn ($i) => str_ends_with($i->legacy_column, '_id')) as $item) {
            $col  = $item->legacy_column;
            $keys = collect(json_decode($item->options, true))->pluck('key')->all();
            $ids  = array_map(fn ($k) => (int) substr($k, 1), $keys);

            DB::table('office_equipment_values')->where('office_equipment_item_id', $item->id)->delete();

            $source = DB::table('offices')->whereIn($col, $ids)->selectRaw("$col as s, COUNT(*) as c")->groupBy($col)->pluck('c', 's')->all();
            $orphan = DB::table('offices')->whereNotNull($col)->whereNotIn($col, $ids)->count();

            DB::table('offices')->whereIn($col, $ids)->orderBy('id')->chunkById(500, function ($offices) use ($item, $col, $now) {
                DB::table('office_equipment_values')->insert($offices->map(fn ($o) => [
                    'office_id'                => $o->id,
                    'office_equipment_item_id' => $item->id,
                    'count'                    => null,
                    'status'                   => 'o'.$o->{$col},
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ])->all());
            });

            $copied = DB::table('office_equipment_values')->where('office_equipment_item_id', $item->id)
                ->selectRaw('status as s, COUNT(*) as c')->groupBy('status')->pluck('c', 's')->all();
            $expected = [];
            foreach ($source as $id => $c) {
                $expected['o'.$id] = $c;
            }
            ksort($expected);
            ksort($copied);
            if ($expected !== $copied) {
                throw new RuntimeException("تجهيزات المقرات «{$item->name}»: توزيع القيم اختلف");
            }

            if ($orphan > 0) {
                echo "  ⚠ «{$item->name}»: {$orphan} قيمة تشير لخيار غير موجود لم تُنقل\n";
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('office_equipment_items')->where('kind', 'list')->whereNotNull('legacy_column')->get()
            ->filter(fn ($i) => str_ends_with($i->legacy_column, '_id'))->pluck('id');
        DB::table('office_equipment_values')->whereIn('office_equipment_item_id', $ids)->delete();
    }
};
