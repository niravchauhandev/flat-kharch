<?php

namespace App\Console\Commands;

use App\Services\ChoreService;
use Illuminate\Console\Command;
use Throwable;

class EnforceChoreFinesCommand extends Command
{
    protected $signature = 'chores:enforce-fines {--date= : Optional duty date (YYYY-MM-DD)}';

    protected $description = 'Apply auto-fines and karma deductions for pending chores past 11:00 PM';

    public function handle(ChoreService $choreService): int
    {
        $dutyDate = trim((string) ($this->option('date') ?? ''));
        if ($dutyDate === '') {
            $dutyDate = $choreService->getTodayDate();
        }

        try {
            $result = $choreService->enforceDailyFines($dutyDate, null);

            $this->info(
                sprintf(
                    'Chore fines enforced for %s. Fined: %d | Total Fine: ₹%s',
                    $result['duty_date'],
                    $result['fined_count'],
                    number_format((float) $result['total_fine_amount'], 2)
                )
            );

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
