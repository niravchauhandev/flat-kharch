<?php

namespace App\Console\Commands;

use App\Services\FixedBillService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateMonthlyBillsCommand extends Command
{
    protected $signature = 'bills:generate-monthly {--month= : Target calendar month (1-12)} {--year= : Target calendar year}';

    protected $description = 'Generate recurring monthly fixed bills and carry forward electricity meter readings.';

    public function handle(FixedBillService $fixedBillService): int
    {
        $now = Carbon::now(FixedBillService::TIMEZONE);
        $month = (int) ($this->option('month') ?: $now->month);
        $year = (int) ($this->option('year') ?: $now->year);

        $result = $fixedBillService->generateMonthlyBills($month, $year, null);

        $this->info("Month {$month}/{$year}: created {$result['created_count']} bill(s), skipped {$result['skipped_count']} existing.");

        return self::SUCCESS;
    }
}
