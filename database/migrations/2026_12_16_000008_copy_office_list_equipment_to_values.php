<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ينقل قيم الأعمدة النصية السبعة (برايل · الطابور · الكاميرات · العدّادات) إلى `office_equipment_values.status`.
 * المفتاح المحفوظ = القيمة القديمة نفسها. ⚠️ قيمة ليست من خيارات العنصر (بيانات قديمة تالفة — وُجد «2» في الطابور)
 * **لا تُنقل** وتبقى في عمودها القديم، ويُقارَن العدد بالصالح وحده ويُكتب عدد المتروك في المخرج.
 * يرمي استثناءً إن اختلف عدد الصفوف أو توزيع القيم.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (DB::table('office_equipment_items')->where('kind', 'list')->whereNotNull('legacy_column')->get() as $item) {
            $col  = $item->legacy_column;
            $keys = collect(json_decode($item->options, true))->pluck('key')->all();

            DB::table('office_equipment_values')->where('office_equipment_item_id', $item->id)->delete();

            $source = DB::table('offices')->whereIn($col, $keys)->selectRaw("$col as s, COUNT(*) as c")->groupBy($col)->pluck('c', 's')->all();
            $bad    = DB::table('offices')->whereNotNull($col)->whereNotIn($col, $keys)->count();

            DB::table('offices')->whereIn($col, $keys)->orderBy('id')->chunkById(500, function ($offices) use ($item, $col, $now) {
                DB::table('office_equipment_values')->insert($offices->map(fn ($o) => [
                    'office_id'                => $o->id,
                    'office_equipment_item_id' => $item->id,
                    'count'                    => null,
                    'status'                   => $o->{$col},
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ])->all());
            });

            $copied = DB::table('office_equipment_values')->where('office_equipment_item_id', $item->id)
                ->selectRaw('status as s, COUNT(*) as c')->groupBy('status')->pluck('c', 's')->all();
            ksort($source);
            ksort($copied);
            if ($source !== $copied) {
                throw new RuntimeException("تجهيزات المقرات «{$item->name}»: توزيع القيم اختلف");
            }

            if ($bad > 0) {
                echo "  ⚠ «{$item->name}»: {$bad} قيمة خارج الخيارات لم تُنقل (بقيت في العمود القديم)\n";
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('office_equipment_items')->where('kind', 'list')->whereNotNull('legacy_column')->pluck('id');
        DB::table('office_equipment_values')->whereIn('office_equipment_item_id', $ids)->delete();
    }
};
