<?php

namespace App\Console\Commands;

use App\Services\FixedBillService;
use Illuminate\Console\Command;

class RemindFixedBillsCommand extends Command
{
    protected $signature = 'bills:remind {--date= : Optional reference date (YYYY-MM-DD)}';

    protected $description = 'Send in-app reminders for fixed bills that are due tomorrow, due today, or overdue.';

    public function handle(FixedBillService $fixedBillService): int
    {
        $dateOption = trim((string) ($this->option('date') ?? ''));
        $result = $fixedBillService->sendDueReminders($dateOption !== '' ? $dateOption : null);

        $this->info("Notified admins for {$result['notified_bills']} bill(s) ({$result['notifications_sent']} alert(s)).");

        return self::SUCCESS;
    }
}
