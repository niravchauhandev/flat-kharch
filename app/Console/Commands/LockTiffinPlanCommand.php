<?php

namespace App\Console\Commands;

use App\Services\TiffinPlanService;
use Illuminate\Console\Command;
use Throwable;

class LockTiffinPlanCommand extends Command
{
    protected $signature = 'tiffin:lock {--date= : Optional tiffin plan date (YYYY-MM-DD)}';

    protected $description = 'Lock next-day tiffin plan and orders after previous night cutoff';

    public function handle(TiffinPlanService $tiffinPlanService): int
    {
        $planDate = trim((string) ($this->option('date') ?? ''));
        if ($planDate === '') {
            $planDate = $tiffinPlanService->getTomorrowDate();
        }

        try {
            $result = $tiffinPlanService->lockPlan($planDate, null);

            $this->info(
                sprintf(
                    'Tiffin lock processed for %s. Found: %s | Newly locked: %d | Needed: %d | Skip: %d',
                    $result['plan_date'],
                    $result['found'] ? 'yes' : 'no',
                    $result['newly_locked'],
                    $result['needed_count'],
                    $result['skip_count']
                )
            );

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
