<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CronApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_returns_service_unavailable_when_secret_is_not_configured(): void
    {
        config(['app.cron_secret' => '']);

        $response = $this->postJson('/api/cron/run');

        $response->assertStatus(503)
            ->assertJson([
                'status'  => 'error',
                'message' => 'Cron trigger is not configured.',
            ]);
    }

    public function test_rejects_missing_or_invalid_cron_secret(): void
    {
        config(['app.cron_secret' => 'test-cron-secret-value']);

        $this->postJson('/api/cron/run')
            ->assertStatus(403)
            ->assertJson([
                'status'  => 'error',
                'message' => 'Unauthorized cron request.',
            ]);

        $this->withHeader('X-Cron-Secret', 'wrong-secret')
            ->postJson('/api/cron/run')
            ->assertStatus(403)
            ->assertJson([
                'status'  => 'error',
                'message' => 'Unauthorized cron request.',
            ]);
    }

    public function test_executes_schedule_with_valid_header_or_bearer_token(): void
    {
        config(['app.cron_secret' => 'test-cron-secret-value']);

        Artisan::shouldReceive('call')
            ->twice()
            ->with('schedule:run')
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->twice()
            ->andReturn('No scheduled commands are ready to run.');

        $this->withHeader('X-Cron-Secret', 'test-cron-secret-value')
            ->postJson('/api/cron/run')
            ->assertOk()
            ->assertJson([
                'status'  => 'success',
                'message' => 'Scheduler executed successfully.',
                'data'    => [
                    'executed'  => true,
                    'exit_code' => 0,
                ],
            ]);

        $this->withHeader('Authorization', 'Bearer test-cron-secret-value')
            ->postJson('/api/cron/run')
            ->assertOk()
            ->assertJson([
                'status' => 'success',
            ]);
    }

    public function test_blocks_overlapping_scheduler_execution(): void
    {
        config(['app.cron_secret' => 'test-cron-secret-value']);

        $lock = Cache::lock('flat_kharch_scheduler_run_lock', 120);
        $this->assertTrue($lock->get());

        try {
            $this->withHeader('X-Cron-Secret', 'test-cron-secret-value')
                ->postJson('/api/cron/run')
                ->assertStatus(409)
                ->assertJson([
                    'status'  => 'error',
                    'message' => 'Scheduler is already running.',
                ]);
        } finally {
            $lock->release();
        }
    }
}
