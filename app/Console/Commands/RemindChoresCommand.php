<?php

namespace App\Console\Commands;

use App\Services\ChoreService;
use Illuminate\Console\Command;
use Throwable;

class RemindChoresCommand extends Command
{
    protected $signature = 'chores:remind {--urgent : Send final pre-11 PM reminder} {--date= : Optional duty date (YYYY-MM-DD)}';

    protected $description = 'Send in-app reminders to roommates with pending duties';

    public function handle(ChoreService $choreService): int
    {
        $dutyDate = trim((string) ($this->option('date') ?? ''));
        if ($dutyDate === '') {
            $dutyDate = $choreService->getTodayDate();
        }

        $urgent = (bool) $this->option('urgent');

        try {
            $result = $choreService->sendPendingReminders($dutyDate, $urgent);

            $this->info(
                sprintf(
                    '%s chore reminders sent for %s. Sent: %d',
                    $urgent ? 'Urgent' : 'Evening',
                    $result['duty_date'],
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
