<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Chore;
use App\Models\ChoreLog;
use App\Models\CommonFund;
use App\Models\DutySwap;
use App\Models\Penalty;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChoreApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $memberOne;
    private User $memberTwo;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 25, 19, 0, 0, 'Asia/Kolkata'));

        $permissions = [
            'chore list',
            'chore add',
            'chore edit',
            'chore delete',
        ];
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions(['chore list', 'chore add']);

        $this->admin = User::create([
            'name'         => 'Admin Flatmate',
            'email'        => 'admin@flat.com',
            'phone'        => '9876543210',
            'role'         => 1,
            'karma_points' => 0,
            'password'     => Hash::make('password'),
            'is_active'    => 1,
            'status'       => 1,
        ]);
        $this->admin->assignRole($adminRole);

        $this->memberOne = User::create([
            'name'         => 'Member One',
            'email'        => 'one@flat.com',
            'phone'        => '9876543211',
            'role'         => 2,
            'karma_points' => 0,
            'password'     => Hash::make('password'),
            'is_active'    => 1,
            'status'       => 1,
        ]);
        $this->memberOne->assignRole($memberRole);

        $this->memberTwo = User::create([
            'name'         => 'Member Two',
            'email'        => 'two@flat.com',
            'phone'        => '9876543212',
            'role'         => 2,
            'karma_points' => 0,
            'password'     => Hash::make('password'),
            'is_active'    => 1,
            'status'       => 1,
        ]);
        $this->memberTwo->assignRole($memberRole);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_can_seed_defaults_and_rotate_wheel_idempotently(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/chores/master/seed-defaults')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.created', 4);

        $this->assertDatabaseCount('chores', 4);

        $this->postJson('/api/chores/rotate', ['duty_date' => '2026-12-25'])
            ->assertOk()
            ->assertJsonPath('data.created', 4);

        // Second run must skip existing entries
        $this->postJson('/api/chores/rotate', ['duty_date' => '2026-12-25'])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.skipped', 4);

        $this->assertDatabaseCount('chore_logs', 4);
    }

    public function test_member_cannot_access_admin_chore_master_routes(): void
    {
        Sanctum::actingAs($this->memberOne);

        $this->postJson('/api/chores/master/store', [
            'chore_name'          => 'Unauthorized Chore',
            'frequency'           => 1,
            'default_fine_amount' => 50,
        ])->assertStatus(403);

        $this->postJson('/api/chores/rotate', ['duty_date' => '2026-12-25'])
            ->assertStatus(403);
    }

    public function test_mark_done_awards_karma_based_on_time_and_rejects_webp(): void
    {
        $chore = Chore::create([
            'chore_name'          => 'Dishes',
            'icon'                => '🍽️',
            'frequency'           => 1,
            'default_fine_amount' => 50,
            'order_seq'           => 1,
            'status'              => 1,
        ]);

        $earlyLog = ChoreLog::create([
            'chore_id'         => $chore->id,
            'assigned_user_id' => $this->memberOne->id,
            'duty_date'        => '2026-12-25',
            'duty_status'      => ChoreLog::DUTY_STATUS_PENDING,
            'status'           => 1,
        ]);

        Sanctum::actingAs($this->memberOne);

        // Reject WebP proof upload
        $webp = UploadedFile::fake()->create('proof.webp', 10, 'image/webp');
        $this->postJson("/api/chores/logs/{$earlyLog->id}/done", [
            'proof_image' => $webp,
        ])->assertStatus(422);

        // 19:00 IST -> +15 karma
        $jpg = UploadedFile::fake()->create('done.jpg', 10, 'image/jpeg');
        $response = $this->postJson("/api/chores/logs/{$earlyLog->id}/done", [
            'proof_image' => $jpg,
            'notes'       => 'Kitchen spotless',
        ])->assertOk()
          ->assertJsonPath('data.duty_status', ChoreLog::DUTY_STATUS_DONE)
          ->assertJsonPath('data.karma_awarded', 15);

        $proofFile = $response->json('data.proof_image_name');
        $this->assertNotEmpty($proofFile);
        $this->assertTrue(File::exists(public_path('uploads/chores/' . $proofFile)));
        File::delete(public_path('uploads/chores/' . $proofFile));

        $this->assertSame(15, (int) $this->memberOne->fresh()->karma_points);

        // 21:30 IST -> +10 karma
        Carbon::setTestNow(Carbon::create(2026, 12, 26, 21, 30, 0, 'Asia/Kolkata'));
        $onTimeLog = ChoreLog::create([
            'chore_id'         => $chore->id,
            'assigned_user_id' => $this->memberOne->id,
            'duty_date'        => '2026-12-26',
            'duty_status'      => ChoreLog::DUTY_STATUS_PENDING,
            'status'           => 1,
        ]);

        $this->postJson("/api/chores/logs/{$onTimeLog->id}/done")
            ->assertOk()
            ->assertJsonPath('data.karma_awarded', 10);

        $this->assertSame(25, (int) $this->memberOne->fresh()->karma_points);
    }

    public function test_duty_swap_flow_transfers_assignment_and_awards_karma(): void
    {
        $chore = Chore::create([
            'chore_name'          => 'Trash Disposal',
            'icon'                => '🗑️',
            'frequency'           => 1,
            'default_fine_amount' => 50,
            'order_seq'           => 1,
            'status'              => 1,
        ]);

        $log = ChoreLog::create([
            'chore_id'         => $chore->id,
            'assigned_user_id' => $this->memberOne->id,
            'duty_date'        => '2026-12-25',
            'duty_status'      => ChoreLog::DUTY_STATUS_PENDING,
            'status'           => 1,
        ]);

        Sanctum::actingAs($this->memberOne);
        $swapResponse = $this->postJson("/api/chores/logs/{$log->id}/swap", [
            'reason' => 'Stuck in office',
        ])->assertStatus(201);

        $swapId = $swapResponse->json('data.id');
        $this->assertDatabaseHas('app_notifications', [
            'user_id'           => $this->memberTwo->id,
            'notification_type' => AppNotification::TYPE_DUTY_SWAP,
        ]);

        Sanctum::actingAs($this->memberTwo);
        $this->postJson("/api/chores/swaps/{$swapId}/accept")
            ->assertOk()
            ->assertJsonPath('data.swap_status', DutySwap::SWAP_STATUS_ACCEPTED);

        $log->refresh();
        $this->assertSame($this->memberTwo->id, (int) $log->assigned_user_id);
        $this->assertSame($this->memberOne->id, (int) $log->swapped_with_user_id);
        $this->assertSame(20, (int) $this->memberTwo->fresh()->karma_points);
    }

    public function test_enforce_fines_command_creates_penalty_common_fund_and_deducts_karma(): void
    {
        $chore = Chore::create([
            'chore_name'          => 'Sweeping & Mopping',
            'icon'                => '🧹',
            'frequency'           => 1,
            'default_fine_amount' => 50.00,
            'order_seq'           => 1,
            'status'              => 1,
        ]);

        $log = ChoreLog::create([
            'chore_id'         => $chore->id,
            'assigned_user_id' => $this->memberOne->id,
            'duty_date'        => '2026-12-25',
            'duty_status'      => ChoreLog::DUTY_STATUS_PENDING,
            'status'           => 1,
        ]);

        $this->artisan('chores:remind', ['--date' => '2026-12-25'])
            ->assertSuccessful();

        $this->assertDatabaseHas('app_notifications', [
            'user_id'           => $this->memberOne->id,
            'notification_type' => AppNotification::TYPE_CHORE_REMINDER,
        ]);

        $this->artisan('chores:enforce-fines', ['--date' => '2026-12-25'])
            ->assertSuccessful();

        // Running again must not duplicate penalty
        $this->artisan('chores:enforce-fines', ['--date' => '2026-12-25'])
            ->assertSuccessful();

        $this->assertSame(ChoreLog::DUTY_STATUS_FINED, (int) $log->fresh()->duty_status);
        $this->assertSame(-30, (int) $this->memberOne->fresh()->karma_points);
        $this->assertDatabaseCount('penalties', 1);
        $this->assertDatabaseHas('common_funds', [
            'transaction_type' => CommonFund::TYPE_PENALTY_INFLOW,
            'amount'           => 50.00,
        ]);

        // Admin settles penalty and logs a party spend from common fund
        Sanctum::actingAs($this->admin);
        $penalty = Penalty::firstOrFail();

        $this->postJson("/api/chores/penalties/{$penalty->id}/settle")
            ->assertOk()
            ->assertJsonPath('data.penalty_status', Penalty::PENALTY_STATUS_SETTLED);

        $this->postJson('/api/chores/common-fund/store', [
            'transaction_type' => CommonFund::TYPE_PARTY_SPEND,
            'amount'           => 30,
            'notes'            => 'Samosa treat',
        ])->assertStatus(201);

        $this->postJson('/api/chores/common-fund')
            ->assertOk()
            ->assertJsonPath('data.summary.total_inflow', 50)
            ->assertJsonPath('data.summary.total_spend', 30)
            ->assertJsonPath('data.summary.balance', 20);

        $this->postJson('/api/chores/common-fund', ['search' => 'Samosa'])
            ->assertOk()
            ->assertJsonCount(1, 'data.entries')
            ->assertJsonPath('data.entries.0.notes', 'Samosa treat');
    }
}
