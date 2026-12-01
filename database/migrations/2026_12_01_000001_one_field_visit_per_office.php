<?php

use App\Models\FieldVisit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * زيارةٌ واحدة لكل مقر (قرار المستخدمة 2026-12-01): الإرسال لمقرٍّ له زيارة يعدّلها.
 * على السيرفر ٦٩ زيارة لـ٥٥ مقراً — ١٤ إرسالاً ثانياً في اليوم نفسه من الشخص نفسه (تصحيحات).
 * يبقى **الأحدث** (تاريخ الزيارة ثم المعرّف = آخر ما وصل) ونصوصه الفارغة من أقدم منه، وتُحذف البقية،
 * ثم فهرسٌ فريد يمنع الثانية.
 *
 * ⚠️ الحذف لا يُرجَع بالـdown — النسخة الاحتياطية تُؤخذ قبل النشر.
 */
return new class extends Migration
{
    public function up(): void
    {
        $texts = array_keys(FieldVisit::TEXTS);

        DB::table('field_visits')->whereNotNull('office_id')
            ->orderByDesc('visited_on')->orderByDesc('id')->get()
            ->groupBy('office_id')
            ->filter(fn ($visits) => $visits->count() > 1)
            ->each(function ($visits) use ($texts) {
                $keep = $visits->first();

                // الفورم القديم لم يكن يحمّل النصوص، فخرج إرسال التصحيح بنصوصٍ فارغة (مقارنة السيرفر
                // 2026-12-01): النص الفارغ في الأحدث يُؤخذ من أحدث نسخةٍ كتبته — والمكتوب فيه لا يُمسّ.
                $filled = [];
                foreach ($texts as $column) {
                    if (trim((string) $keep->{$column}) === '') {
                        $older = $visits->slice(1)->first(fn ($v) => trim((string) $v->{$column}) !== '');
                        if ($older) {
                            $filled[$column] = $older->{$column};
                        }
                    }
                }

                if ($filled) {
                    DB::table('field_visits')->where('id', $keep->id)->update($filled);
                }
                DB::table('field_visits')->whereIn('id', $visits->slice(1)->pluck('id'))->delete();
            });

        Schema::table('field_visits', function (Blueprint $table) {
            $table->unique('office_id', 'field_visits_office_unique');
        });
    }

    public function down(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            $table->dropUnique('field_visits_office_unique');
        });
    }
};
