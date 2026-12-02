<?php

namespace Database\Seeders;

use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeNeed;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * بيانات تجريبية لاحتياجات المقرات — للاختبار المحلي وحده:
 *   php artisan db:seed --class=OfficeNeedsDemoSeeder
 *
 * يزرع استبياناً لنحو نصف مقرات أول ثلاث محافظات بها مقرات، بأعدادٍ متفاوتة وأصنافٍ متروكة فارغة
 * (لتظهر الأصفار الباهتة في الملخّص)، وبعضها بلا احتياجات إلا البيانات الأساسية (الاختياري فعلاً).
 *
 * ⚠️ يرفض العمل على production، ولا يُستدعى من DatabaseSeeder. **يمسح الاستبيانات الموجودة** قبل الزرع.
 */
class OfficeNeedsDemoSeeder extends Seeder
{
    private const NAMES = ['أحمد محمود سيد', 'منى عبد الرحمن', 'خالد إبراهيم علي', 'سارة حسن فؤاد', 'ياسر السيد رشاد'];

    private const NOTES = [
        'السقف به تسريب مياه في الشتاء.',
        'دورة المياه خارج الخدمة منذ شهرين.',
        'الصالة ضيقة ولا تتسع للمواطنين أول الشهر.',
        'الكهرباء تنقطع أكثر من مرة يومياً.',
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('OfficeNeedsDemoSeeder لا يعمل على production.');

            return;
        }

        mt_srand(2026);
        DB::table('office_needs')->delete();

        $governorates = Governorate::whereHas('offices')->orderBy('order')->limit(3)->pluck('id');
        $offices = Office::whereIn('governorate_id', $governorates)->orderBy('id')->get(['id', 'governorate_id', 'address']);

        $count = 0;
        foreach ($offices as $i => $office) {
            if ($i % 2) {
                continue;   // نصف المقرات بلا استبيان
            }

            $basicOnly = mt_rand(1, 6) === 1;
            $values = [];
            foreach (array_keys(OfficeNeed::CONSTRUCTION) as $column) {
                $values[$column] = ! $basicOnly && mt_rand(1, 3) === 1;
            }
            foreach (OfficeNeed::countColumns() as $column) {
                $values[$column] = ! $basicOnly && mt_rand(1, 3) === 1 ? mt_rand(1, $column === 'f_bulbs' ? 30 : 6) : null;
            }

            OfficeNeed::create([
                'governorate_id' => $office->governorate_id,
                'office_id'      => $office->id,
                'requester_name' => self::NAMES[array_rand(self::NAMES)],
                'reported_on'    => now()->subDays(mt_rand(0, 20))->format('Y-m-d'),
                'address'        => trim((string) $office->address) ?: 'شارع الجمهورية — بجوار مجلس المدينة',
                ...$values,
                'notes'          => ! $basicOnly && mt_rand(1, 2) === 1 ? self::NOTES[array_rand(self::NOTES)] : null,
                'ip_address'     => '127.0.0.1',
            ]);
            $count++;
        }

        $this->command?->info("زُرع {$count} استبياناً في ".$governorates->count().' محافظات.');
    }
}
