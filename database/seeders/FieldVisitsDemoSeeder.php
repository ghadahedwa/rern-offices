<?php

namespace Database\Seeders;

use App\Models\FieldVisit;
use App\Models\Governorate;
use App\Models\Office;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * بيانات تجريبية للبحث الميداني — للاختبار المحلي وحده:
 *   php artisan db:seed --class=FieldVisitsDemoSeeder
 *
 * يزرع زيارات على مقرات حقيقية في أول ثلاث محافظات بها مقرات، خلال آخر شهرين، وبعض المقرات
 * مُزارٌ مرتين فأكثر (لتجربة «آخر حالة» عند اختيار المقر)، ونسبةٌ من الإجابات سيئة (لتظهر الألوان).
 *
 * ⚠️ يرفض العمل على production، ولا يُستدعى من DatabaseSeeder. **يمسح الزيارات الموجودة** قبل الزرع.
 */
class FieldVisitsDemoSeeder extends Seeder
{
    private const NAMES = [
        'أحمد محمود سيد', 'منى عبد الرحمن', 'خالد إبراهيم علي', 'سارة حسن فؤاد',
        'محمد عبد الله شعبان', 'هدى مصطفى كامل', 'ياسر السيد رشاد',
    ];

    private const TEXTS = [
        'development_proposals' => ['توفير شاشة انتظار بالأرقام في الصالة.', 'زيادة عدد الشبابيك في أول الشهر.', 'تخصيص شباك لكبار السن وذوي الهمم.'],
        'citizen_harm'          => ['رُصد طلب مبالغ خارج الرسوم المقررة من أحد المترددين على المكتب.'],
        'booking_obstacles'     => ['انقطاع الشبكة أكثر من مرة في الأسبوع.', 'المواطنون لا يعرفون رابط الحجز.', 'المواعيد المتاحة تنفد في الساعة الأولى.'],
        'unjustified_obstacles' => ['تأخير بدء العمل نصف ساعة يومياً.', 'رفض استلام معاملات قبل نهاية الدوام بساعة.'],
        'actions_taken'         => ['تم توجيه رئيس الفرع بمتابعة الشبكة وإبلاغ الدعم الفني.', 'تم التنبيه على الالتزام بمواعيد العمل.', 'تم رفع مذكرة للمستشار المختص.'],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('FieldVisitsDemoSeeder لا يعمل على production.');

            return;
        }

        DB::table('field_visits')->delete();

        $governorates = Governorate::whereHas('offices')->orderBy('order')->limit(3)->pluck('id');
        $count = 0;

        foreach ($governorates as $govId) {
            $offices = Office::where('governorate_id', $govId)->inRandomOrder()->limit(10)->get(['id', 'governorate_id']);

            foreach ($offices as $i => $office) {
                // أول ثلاثة مقرات مُزارة مرتين أو ثلاثاً — لتجربة «آخر حالة» عند اختيار المقر
                $visits = $i < 3 ? rand(2, 3) : 1;

                for ($v = 0; $v < $visits; $v++) {
                    $this->visit($office, now()->subDays(rand(1, 60))->format('Y-m-d'));
                    $count++;
                }
            }
        }

        $this->command?->info("زُرعت {$count} زيارة على ".$governorates->count().' محافظات.');
    }

    private function visit(Office $office, string $date): void
    {
        $poor = rand(1, 100) <= 30;   // ٣٠٪ زيارات بها إجابات سيئة

        $choices = [];
        foreach (FieldVisit::CHOICES as $column => [, , $options]) {
            $keys = array_keys($options);
            $choices[$column] = $poor ? $keys[array_rand($keys)] : $keys[rand(0, min(1, count($keys) - 1))];
        }

        $staff = [];
        foreach (array_keys(FieldVisit::STAFF) as $column) {
            $staff[$column] = $column === 'staff_branch_head' ? 1 : rand(0, 5);
        }

        $texts = [];
        foreach (self::TEXTS as $column => $samples) {
            // الإجراءات والمقترحات غالباً مكتوبة، والتلاعب نادر
            $chance = ['actions_taken' => 80, 'development_proposals' => 60, 'citizen_harm' => 10][$column] ?? 35;
            $texts[$column] = rand(1, 100) <= $chance ? $samples[array_rand($samples)] : null;
        }

        FieldVisit::create([
            'governorate_id'     => $office->governorate_id,
            'office_id'          => $office->id,
            'visited_on'         => $date,
            'visitor_name'       => self::NAMES[array_rand(self::NAMES)],
            'daily_transactions' => rand(20, 180),
            'ip_address'         => '127.0.0.1',
            ...$choices,
            ...$staff,
            ...$texts,
        ]);
    }
}
