<?php

namespace App\Console\Commands;

use App\Support\Notifications\OpinionNotifications;
use Illuminate\Console\Command;

class NotifyLateOpinions extends Command
{
    protected $signature = 'opinions:notify-late';

    protected $description = 'تنبيه مستلمي «الإجراء المتخذ» بالآراء المتأخرة بلا إجراء (config: feedback.late_after_days)';

    public function handle(): int
    {
        $made = OpinionNotifications::notifyLate();

        $this->info("أُنشئ {$made} تنبيه تأخير.");

        return self::SUCCESS;
    }
}
