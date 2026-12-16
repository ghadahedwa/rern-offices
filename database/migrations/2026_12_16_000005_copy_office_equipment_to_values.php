<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ينقل قيم أعمدة تجهيزات المقرات التسعة إلى `office_equipment_values` (عنصر ← عموده القديم بـ`legacy_column`).
 * NULL يبقى «لم يُسجَّل» فلا صفّ له. يشمل المقرات المحذوفة ناعماً (DB::table بلا global scope) — تقييماتها
 * وبياناتها باقية وقد تُسترجع.
 *
 * ⚠️ يطابق عدد الصفوف والمجموع لكل عنصر قبل وبعد ويرمي استثناءً إن اختلف — فتتراجع الهجرة.
 * الأعمدة القديمة تبقى حتى نتأكد من الأرقام على السيرفر.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (DB::table('office_equipment_items')->whereNotNull('legacy_column')->get() as $item) {
            $col = $item->legacy_column;

            // يمنع تكرار النقل لو أُعيد تشغيلها بعد تراجع جزئي
            DB::table('office_equipment_values')->where('office_equipment_item_id', $item->id)->delete();

            $sourceRows  = DB::table('offices')->whereNotNull($col)->count();
            $sourceTotal = (int) DB::table('offices')->whereNotNull($col)->sum($col);

            DB::table('offices')->whereNotNull($col)->orderBy('id')->chunkById(500, function ($offices) use ($item, $col, $now) {
                DB::table('office_equipment_values')->insert($offices->map(fn ($o) => [
                    'office_id'                => $o->id,
                    'office_equipment_item_id' => $item->id,
                    'count'                    => $o->{$col},
                    'status'                   => null,
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ])->all());
            });

            $copiedRows = DB::table('office_equipment_values')->where('office_equipment_item_id', $item->id)->count();
            if ($copiedRows !== $sourceRows) {
                throw new RuntimeException("تجهيزات المقرات «{$item->name}»: عدد الصفوف {$sourceRows} ≠ {$copiedRows}");
            }

            $copiedTotal = (int) DB::table('office_equipment_values')->where('office_equipment_item_id', $item->id)->sum('count');
            if ($copiedTotal !== $sourceTotal) {
                throw new RuntimeException("تجهيزات المقرات «{$item->name}»: المجموع {$sourceTotal} ≠ {$copiedTotal}");
            }
        }
    }

    public function down(): void
    {
        // الأعمدة القديمة لم تُمسّ، وجدول القيم يُحذف مع تراجع هجرة إنشائه
        $ids = DB::table('office_equipment_items')->whereNotNull('legacy_column')->pluck('id');
        DB::table('office_equipment_values')->whereIn('office_equipment_item_id', $ids)->delete();
    }
};
