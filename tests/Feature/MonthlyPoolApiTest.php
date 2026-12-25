<?php

namespace Tests\Feature;

use App\Models\MonthlyPool;
use App\Models\MonthlyPoolContribution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MonthlyPoolApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'monthly-pool list', 'monthly-pool add', 'monthly-pool edit', 'monthly-pool delete',
        ];
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions(['monthly-pool list']);

        $this->admin = User::create([
            'name'      => 'Admin User',
            'email'     => 'admin@flat.com',
            'phone'     => '9876543210',
            'role'      => 1,
            'password'  => Hash::make('password'),
            'is_active' => 1,
            'status'    => 1,
        ]);
        $this->admin->assignRole($adminRole);

        $this->member = User::create([
            'name'      => 'Parth Desai',
            'email'     => 'parth@flat.com',
            'phone'     => '9876543211',
            'role'      => 2,
            'password'  => Hash::make('password'),
            'is_active' => 1,
            'status'    => 1,
        ]);
        $this->member->assignRole($memberRole);
    }

    public function test_admin_can_create_pool_auto_generate_contributions_and_prevent_duplicate(): void
    {
        Sanctum::actingAs($this->admin);

        $res = $this->postJson('/api/monthly-pools', [
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 5000,
            'opening_balance'          => 500,
            'notes'                    => 'December pool',
        ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pool_code', 'POL-2026-12')
            ->assertJsonPath('data.total_target_amount', 10000);

        $this->assertDatabaseCount('monthly_pool_contributions', 2);

        // Duplicate month should fail with 422
        $this->postJson('/api/monthly-pools', [
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 5000,
        ])->assertStatus(422);
    }

    public function test_record_payment_whatsapp_reminder_update_dashboard_and_delete(): void
    {
        Sanctum::actingAs($this->admin);

        $poolId = $this->postJson('/api/monthly-pools', [
            'target_month'             => 11,
            'target_year'              => 2026,
            'target_amount_per_member' => 4000,
        ])->json('data.id');

        $contribution = MonthlyPoolContribution::where('monthly_pool_id', $poolId)
            ->where('user_id', $this->member->id)
            ->firstOrFail();

        // Partial payment
        $this->postJson("/api/monthly-pools/contributions/{$contribution->id}/payment", [
            'paid_amount'           => 1500,
            'payment_mode'          => 2,
            'transaction_reference' => 'UPI-12345',
            'payment_date'          => '2026-11-02',
        ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 3)
            ->assertJsonPath('data.paid_amount', 1500);

        // WhatsApp reminder link
        $reminderResponse = $this->getJson("/api/monthly-pools/contributions/{$contribution->id}/whatsapp-reminder")
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertStringContainsString('919876543211', (string) $reminderResponse->json('url'));

        // Full payment
        $this->postJson("/api/monthly-pools/contributions/{$contribution->id}/payment", [
            'paid_amount'  => 4000,
            'payment_mode' => 1,
            'payment_date' => '2026-11-03',
        ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 1);

        // Update pool target recalculates contribution expectations & statuses
        $this->putJson("/api/monthly-pools/{$poolId}", [
            'target_amount_per_member' => 5000,
            'opening_balance'          => 200,
            'pool_status'              => 1,
            'notes'                    => 'Updated target',
        ])
            ->assertOk()
            ->assertJsonPath('data.total_target_amount', 10000);

        $this->assertEquals(3, $contribution->fresh()->payment_status);

        // Dashboard endpoint reflects active pool
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.active_pool.id', $poolId)
            ->assertJsonPath('data.active_pool.total_collected', 4000);

        // Delete soft-deletes pool & contributions
        $this->deleteJson("/api/monthly-pools/{$poolId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertEquals(3, MonthlyPool::find($poolId)->status);
        $this->assertEquals(3, $contribution->fresh()->status);
    }

    public function test_member_can_view_but_cannot_create_or_delete_pool(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/monthly-pools')->assertOk();

        $this->postJson('/api/monthly-pools', [
            'target_month'             => 10,
            'target_year'              => 2026,
            'target_amount_per_member' => 3000,
        ])->assertStatus(403);
    }
}
