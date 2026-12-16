<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ينقل قيم أعمدة تجهيزات السيارات القديمة إلى `vehicle_equipment_values` (عنصر ← عموده القديم
 * بـ`legacy_column`، بلا مطابقة أسماء فلا يسقط شيء). NULL يبقى «لم يُسجَّل» فلا صفّ له.
 *
 * ⚠️ يطابق المجاميع قبل وبعد (مجموع كل عدد · عدد كل حالة) ويرمي استثناءً إن اختلف — فتتراجع الهجرة.
 * الأعمدة القديمة تبقى حتى نتأكد من الأرقام على السيرفر.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (DB::table('vehicle_equipment_items')->whereNotNull('legacy_column')->get() as $item) {
            $col     = $item->legacy_column;
            $isCount = $item->kind === 'count';

            // يمنع تكرار النقل لو أُعيد تشغيلها بعد تراجع جزئي
            DB::table('vehicle_equipment_values')->where('vehicle_equipment_item_id', $item->id)->delete();

            $sourceTotal = $isCount
                ? (int) DB::table('vehicles')->whereNotNull($col)->sum($col)
                : null;
            $sourceRows = DB::table('vehicles')->whereNotNull($col)->count();

            DB::table('vehicles')->whereNotNull($col)->orderBy('id')->chunkById(500, function ($vehicles) use ($item, $col, $isCount, $now) {
                DB::table('vehicle_equipment_values')->insert($vehicles->map(fn ($v) => [
                    'vehicle_id'                => $v->id,
                    'vehicle_equipment_item_id' => $item->id,
                    'count'                     => $isCount ? $v->{$col} : null,
                    'status'                    => $isCount ? null : $v->{$col},
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ])->all());
            });

            $copiedRows = DB::table('vehicle_equipment_values')->where('vehicle_equipment_item_id', $item->id)->count();
            if ($copiedRows !== $sourceRows) {
                throw new RuntimeException("تجهيزات السيارات «{$item->name}»: عدد الصفوف {$sourceRows} ≠ {$copiedRows}");
            }

            if ($isCount) {
                $copiedTotal = (int) DB::table('vehicle_equipment_values')->where('vehicle_equipment_item_id', $item->id)->sum('count');
                if ($copiedTotal !== $sourceTotal) {
                    throw new RuntimeException("تجهيزات السيارات «{$item->name}»: المجموع {$sourceTotal} ≠ {$copiedTotal}");
                }
            } else {
                $source = DB::table('vehicles')->whereNotNull($col)->selectRaw("$col as s, COUNT(*) as c")->groupBy($col)->pluck('c', 's')->all();
                $copied = DB::table('vehicle_equipment_values')->where('vehicle_equipment_item_id', $item->id)
                    ->selectRaw('status as s, COUNT(*) as c')->groupBy('status')->pluck('c', 's')->all();
                ksort($source);
                ksort($copied);
                if ($source !== $copied) {
                    throw new RuntimeException("تجهيزات السيارات «{$item->name}»: توزيع الحالات اختلف");
                }
            }
        }
    }

    public function down(): void
    {
        // الأعمدة القديمة لم تُمسّ، وجدول القيم يُحذف مع تراجع هجرة إنشائه
        $ids = DB::table('vehicle_equipment_items')->whereNotNull('legacy_column')->pluck('id');
        DB::table('vehicle_equipment_values')->whereIn('vehicle_equipment_item_id', $ids)->delete();
    }
};
