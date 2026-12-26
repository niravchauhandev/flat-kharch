<?php

namespace App\Console\Commands;

use App\Services\ChoreService;
use Illuminate\Console\Command;
use Throwable;

class RotateChoreWheelCommand extends Command
{
    protected $signature = 'chores:rotate-wheel {--date= : Optional duty date (YYYY-MM-DD)}';

    protected $description = 'Generate rotated household chore assignments for the given date';

    public function handle(ChoreService $choreService): int
    {
        $dutyDate = trim((string) ($this->option('date') ?? ''));
        if ($dutyDate === '') {
            $dutyDate = $choreService->getTodayDate();
        }

        try {
            $result = $choreService->rotateWheelForDate($dutyDate, null);

            $this->info(
                sprintf(
                    'Chore wheel rotated for %s. Created: %d | Skipped: %d',
                    $result['duty_date'],
                    $result['created'],
                    $result['skipped']
                )
            );

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
