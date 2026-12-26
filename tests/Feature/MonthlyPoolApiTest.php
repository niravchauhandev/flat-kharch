<?php

namespace Tests\Feature;

use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\ExpenseCategory;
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

        $res = $this->postJson('/api/monthly-pools/store', [
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 5000,
            'opening_balance'          => 500,
            'notes'                    => 'December pool',
        ]);

        $res->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.pool_code', 'POL-2026-12')
            ->assertJsonPath('data.total_target_amount', 10000);

        $this->assertDatabaseCount('monthly_pool_contributions', 2);

        // Duplicate month should fail with 422
        $this->postJson('/api/monthly-pools/store', [
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 5000,
        ])->assertStatus(422);
    }

    public function test_record_payment_whatsapp_reminder_update_dashboard_and_delete(): void
    {
        Sanctum::actingAs($this->admin);

        $poolId = $this->postJson('/api/monthly-pools/store', [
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
        $reminderResponse = $this->postJson("/api/monthly-pools/contributions/{$contribution->id}/whatsapp-reminder")
            ->assertOk()
            ->assertJsonPath('status', 'success');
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
        $this->postJson("/api/monthly-pools/update/{$poolId}", [
            'target_amount_per_member' => 5000,
            'opening_balance'          => 200,
            'pool_status'              => 1,
            'notes'                    => 'Updated target',
        ])
            ->assertOk()
            ->assertJsonPath('data.total_target_amount', 10000);

        $this->assertEquals(3, $contribution->fresh()->payment_status);

        // Dashboard endpoint reflects active pool
        $this->postJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.active_pool.id', $poolId)
            ->assertJsonPath('data.active_pool.total_collected', 4000);

        // Delete soft-deletes pool & contributions
        $this->postJson("/api/monthly-pools/delete/{$poolId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertEquals(3, MonthlyPool::find($poolId)->status);
        $this->assertEquals(3, $contribution->fresh()->status);
    }

    public function test_member_can_view_but_cannot_create_or_delete_pool(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/monthly-pools')->assertOk();

        $this->postJson('/api/monthly-pools/store', [
            'target_month'             => 10,
            'target_year'              => 2026,
            'target_amount_per_member' => 3000,
        ])->assertStatus(403);
    }

    public function test_close_monthly_pool_rolls_over_surplus_without_double_counting(): void
    {
        Sanctum::actingAs($this->admin);

        // Dec 2026 pool with opening balance 500 and target 5000 per member (2 members)
        $poolId = $this->postJson('/api/monthly-pools/store', [
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 5000,
            'opening_balance'          => 500,
        ])->assertCreated()->json('data.id');

        // Total collected = 5000 + 3000 = 8000 (available funds = 8500)
        $contributions = MonthlyPoolContribution::where('monthly_pool_id', $poolId)->get();
        $this->postJson("/api/monthly-pools/contributions/{$contributions[0]->id}/payment", [
            'paid_amount'  => 5000,
            'payment_mode' => 2,
            'payment_date' => '2026-12-01',
        ])->assertOk();
        $this->postJson("/api/monthly-pools/contributions/{$contributions[1]->id}/payment", [
            'paid_amount'  => 3000,
            'payment_mode' => 1,
            'payment_date' => '2026-12-02',
        ])->assertOk();

        $category = ExpenseCategory::create([
            'name'          => 'Grocery',
            'category_type' => 1,
            'status'        => 1,
            'added_by'      => $this->admin->id,
            'updated_by'    => $this->admin->id,
        ]);

        // Direct pool expense: 2000
        Expense::create([
            'title'           => 'Monthly Rice & Oil',
            'category_id'     => $category->id,
            'monthly_pool_id' => $poolId,
            'total_amount'    => 2000,
            'paid_by'         => $this->admin->id,
            'expense_date'    => '2026-12-10',
            'payment_source'  => Expense::PAYMENT_SOURCE_MONTHLY_POOL,
            'payment_mode'    => Expense::PAYMENT_MODE_UPI,
            'split_type'      => Expense::SPLIT_TYPE_EQUAL,
            'status'          => Expense::STATUS_ACTIVE,
            'added_by'        => $this->admin->id,
            'updated_by'      => $this->admin->id,
        ]);

        // Cash advance issued from pool: 1000, returned: 300 (net outflow = 700)
        $advance = CashAdvance::create([
            'user_id'                 => $this->member->id,
            'monthly_pool_id'         => $poolId,
            'advance_amount'          => 1000,
            'purpose'                 => 'Veggies Run',
            'issued_date'             => '2026-12-12',
            'settled_spend_amount'    => 700,
            'unspent_returned_amount' => 300,
            'reimbursement_due'       => 0,
            'advance_status'          => CashAdvance::ADVANCE_STATUS_FULLY_SETTLED,
            'approved_by'             => $this->admin->id,
            'status'                  => CashAdvance::STATUS_ACTIVE,
            'added_by'                => $this->admin->id,
            'updated_by'              => $this->admin->id,
        ]);

        // Expense paid via cash advance (700) must NOT be double counted in pool outflow
        Expense::create([
            'title'           => 'APMC Veggies',
            'category_id'     => $category->id,
            'monthly_pool_id' => $poolId,
            'cash_advance_id' => $advance->id,
            'total_amount'    => 700,
            'paid_by'         => $this->member->id,
            'expense_date'    => '2026-12-12',
            'payment_source'  => Expense::PAYMENT_SOURCE_CASH_ADVANCE,
            'payment_mode'    => Expense::PAYMENT_MODE_CASH,
            'split_type'      => Expense::SPLIT_TYPE_EQUAL,
            'status'          => Expense::STATUS_ACTIVE,
            'added_by'        => $this->admin->id,
            'updated_by'      => $this->admin->id,
        ]);

        // Expected closing balance: 500 + 8000 - (2000 + 700) = 5800
        $closeResponse = $this->postJson("/api/monthly-pools/{$poolId}/close", [
            'create_next_pool'              => true,
            'next_target_amount_per_member' => 5500,
            'notes'                         => 'Year end close',
        ]);

        $closeResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.rollover_action', 'created_next')
            ->assertJsonPath('data.rollover_amount', 5800)
            ->assertJsonPath('data.financial_summary.direct_pool_spend', 2000)
            ->assertJsonPath('data.financial_summary.net_advance_outflow', 700)
            ->assertJsonPath('data.financial_summary.total_pool_outflow', 2700)
            ->assertJsonPath('data.closed_pool.pool_status', 2)
            ->assertJsonPath('data.next_pool.pool_code', 'POL-2027-01')
            ->assertJsonPath('data.next_pool.opening_balance', 5800)
            ->assertJsonPath('data.next_pool.target_amount_per_member', 5500);

        // Closing again must be rejected
        $this->postJson("/api/monthly-pools/{$poolId}/close", [
            'create_next_pool' => false,
        ])->assertStatus(422);

        // Member cannot close pool
        Sanctum::actingAs($this->member);
        $nextPoolId = $closeResponse->json('data.next_pool.id');
        $this->postJson("/api/monthly-pools/{$nextPoolId}/close", [])->assertStatus(403);
    }
}
