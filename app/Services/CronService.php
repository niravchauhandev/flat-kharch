<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class CronService
{
    private const LOCK_KEY = 'flat_kharch_scheduler_run_lock';
    private const LOCK_SECONDS = 120;

    public function isConfigured(): bool
    {
        return trim((string) config('app.cron_secret', '')) !== '';
    }

    public function verifySecret(?string $providedSecret): bool
    {
        $configuredSecret = trim((string) config('app.cron_secret', ''));
        $candidate = trim((string) $providedSecret);

        if ($configuredSecret === '' || $candidate === '') {
            return false;
        }

        return hash_equals($configuredSecret, $candidate);
    }

    public function runSchedule(): array
    {
        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_SECONDS);

        if (!$lock->get()) {
            return [
                'status'      => 'error',
                'status_code' => 409,
                'message'     => 'Scheduler is already running.',
                'data'        => [
                    'executed' => false,
                ],
            ];
        }

        try {
            $exitCode = Artisan::call('schedule:run');
            $output = trim((string) Artisan::output());

            return [
                'status'      => $exitCode === 0 ? 'success' : 'error',
                'status_code' => $exitCode === 0 ? 200 : 500,
                'message'     => $exitCode === 0 ? 'Scheduler executed successfully.' : 'Scheduler finished with errors.',
                'data'        => [
                    'executed'    => true,
                    'exit_code'   => $exitCode,
                    'executed_at' => now('Asia/Kolkata')->format('Y-m-d H:i:s'),
                    'summary'     => $output !== '' ? $output : '-',
                ],
            ];
        } catch (Throwable $exception) {
            Log::error('Scheduled task trigger failed.', [
                'error' => $exception->getMessage(),
            ]);

            return [
                'status'      => 'error',
                'status_code' => 500,
                'message'     => 'Unable to execute scheduled tasks.',
                'data'        => [
                    'executed' => false,
                ],
            ];
        } finally {
            $lock->release();
        }
    }
}
