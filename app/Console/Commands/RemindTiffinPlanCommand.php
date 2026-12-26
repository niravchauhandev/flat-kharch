<?php

namespace App\Console\Commands;

use App\Services\TiffinPlanService;
use Illuminate\Console\Command;
use Throwable;

class RemindTiffinPlanCommand extends Command
{
    protected $signature = 'tiffin:remind {--date= : Optional tiffin plan date (YYYY-MM-DD)} {--urgent : Send urgent kathol soaking reminder}';

    protected $description = 'Send in-app reminders for next-day tiffin menu planning and pending kathol soaking';

    public function handle(TiffinPlanService $tiffinPlanService): int
    {
        $planDate = trim((string) ($this->option('date') ?? ''));
        if ($planDate === '') {
            $planDate = $tiffinPlanService->getTomorrowDate();
        }

        $urgent = (bool) $this->option('urgent');

        try {
            $result = $tiffinPlanService->sendScheduledReminders($planDate, $urgent);

            $this->info(
                sprintf(
                    'Tiffin reminder processed for %s. Type: %s | Notifications sent: %d',
                    $result['plan_date'],
                    $result['type'],
                    $result['sent']
                )
            );

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
