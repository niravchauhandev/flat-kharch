<?php

namespace Tests\Feature;

use App\Models\CashAdvance;
use App\Models\MonthlyPool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CashAdvanceApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $member;
    private MonthlyPool $pool;

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'cash-advance list', 'cash-advance add', 'cash-advance edit', 'cash-advance delete',
        ];
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions(['cash-advance list']);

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
            'name'      => 'Rohit Mehta',
            'email'     => 'rohit@flat.com',
            'phone'     => '9876543211',
            'role'      => 2,
            'password'  => Hash::make('password'),
            'is_active' => 1,
            'status'    => 1,
        ]);
        $this->member->assignRole($memberRole);

        $this->pool = MonthlyPool::create([
            'pool_code'                => 'POL-2026-12',
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 5000,
            'total_target_amount'      => 10000,
            'opening_balance'          => 0,
            'pool_status'              => 1,
            'status'                   => 1,
            'added_by'                 => $this->admin->id,
            'updated_by'               => $this->admin->id,
        ]);
    }

    public function test_admin_can_issue_filter_update_and_delete_cash_advance(): void
    {
        Sanctum::actingAs($this->admin);

        $res = $this->postJson('/api/cash-advances/store', [
            'user_id'         => $this->member->id,
            'monthly_pool_id' => $this->pool->id,
            'advance_amount'  => 1000,
            'purpose'         => 'Vegetable market',
            'issued_date'     => '2026-12-25',
            'notes'           => 'Morning mandi run',
        ]);

        $res->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.advance_code', 'ADV-2026-12-01')
            ->assertJsonPath('data.advance_status', 1);

        $id = $res->json('data.id');

        // Index with summary
        $this->postJson('/api/cash-advances', ['advance_status' => 1, 'search' => 'Vegetable'])
            ->assertOk()
            ->assertJsonCount(1, 'data.advances')
            ->assertJsonPath('data.summary.total_issued_amount', 1000)
            ->assertJsonPath('data.summary.pending_with_members', 1000);

        // Update
        $this->postJson("/api/cash-advances/update/{$id}", [
            'user_id'         => $this->member->id,
            'monthly_pool_id' => $this->pool->id,
            'advance_amount'  => 1200,
            'purpose'         => 'Vegetable & grocery',
            'issued_date'     => '2026-12-25',
        ])
            ->assertOk()
            ->assertJsonPath('data.advance_amount', 1200);

        // Soft delete
        $this->postJson("/api/cash-advances/delete/{$id}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertEquals(3, CashAdvance::find($id)->status);
    }

    public function test_reconciliation_handles_partial_full_overspend_and_invalid_return(): void
    {
        Sanctum::actingAs($this->admin);

        $id = $this->postJson('/api/cash-advances/store', [
            'user_id'        => $this->member->id,
            'advance_amount' => 1000,
            'purpose'        => 'Grocery run',
            'issued_date'    => '2026-12-25',
        ])->json('data.id');

        // Over-return rejected
        $this->postJson("/api/cash-advances/{$id}/settle", [
            'settled_spend_amount'    => 700,
            'unspent_returned_amount' => 400,
            'settled_date'            => '2026-12-25',
        ])->assertStatus(422);

        // Partial settlement
        $this->postJson("/api/cash-advances/{$id}/settle", [
            'settled_spend_amount'    => 600,
            'unspent_returned_amount' => 100,
            'settled_date'            => '2026-12-25',
        ])
            ->assertOk()
            ->assertJsonPath('data.advance_status', 2)
            ->assertJsonPath('data.reimbursement_due', 0)
            ->assertJsonPath('data.remaining_to_account', 300);

        // Full settlement (spend < advance, all balance returned)
        $this->postJson("/api/cash-advances/{$id}/settle", [
            'settled_spend_amount'    => 600,
            'unspent_returned_amount' => 400,
            'settled_date'            => '2026-12-25',
        ])
            ->assertOk()
            ->assertJsonPath('data.advance_status', 3)
            ->assertJsonPath('data.remaining_to_account', 0);

        // Overspend (spend > advance -> reimbursement due)
        $this->postJson("/api/cash-advances/{$id}/settle", [
            'settled_spend_amount'    => 1250,
            'unspent_returned_amount' => 0,
            'settled_date'            => '2026-12-25',
        ])
            ->assertOk()
            ->assertJsonPath('data.advance_status', 3)
            ->assertJsonPath('data.reimbursement_due', 250)
            ->assertJsonPath('data.unspent_returned_amount', 0);
    }

    public function test_member_can_list_but_cannot_issue_or_delete_cash_advance(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/cash-advances')->assertOk();

        $this->postJson('/api/cash-advances/store', [
            'user_id'        => $this->member->id,
            'advance_amount' => 500,
            'purpose'        => 'Unauthorized test',
            'issued_date'    => '2026-12-25',
        ])->assertStatus(403);

        $this->postJson('/api/cash-advances/update/1', [
            'user_id'        => $this->member->id,
            'advance_amount' => 500,
            'purpose'        => 'Unauthorized edit',
            'issued_date'    => '2026-12-25',
        ])->assertStatus(403);

        $this->postJson('/api/cash-advances/1/settle', [
            'settled_spend_amount'    => 100,
            'unspent_returned_amount' => 400,
            'settled_date'            => '2026-12-25',
        ])->assertStatus(403);

        $this->postJson('/api/cash-advances/delete/1')->assertStatus(403);
    }

    public function test_unauthenticated_not_found_boundary_and_code_sequence_after_delete(): void
    {
        $this->postJson('/api/cash-advances')->assertStatus(401);

        Sanctum::actingAs($this->admin);

        // Non-existent ID returns 404 across endpoints
        $this->postJson('/api/cash-advances/details/99999')->assertStatus(404);
        $this->postJson('/api/cash-advances/update/99999', [
            'user_id'        => $this->member->id,
            'advance_amount' => 100,
            'purpose'        => 'Missing record',
            'issued_date'    => '2026-12-25',
        ])->assertStatus(404);
        $this->postJson('/api/cash-advances/99999/settle', [
            'settled_spend_amount'    => 50,
            'unspent_returned_amount' => 50,
            'settled_date'            => '2026-12-25',
        ])->assertStatus(404);
        $this->postJson('/api/cash-advances/delete/99999')->assertStatus(404);

        // Boundary amounts rejected (zero, negative, above DECIMAL(10,2) limit)
        $this->postJson('/api/cash-advances/store', [
            'user_id'        => $this->member->id,
            'advance_amount' => 0,
            'purpose'        => 'Zero amount',
            'issued_date'    => '2026-12-25',
        ])->assertStatus(422);

        $this->postJson('/api/cash-advances/store', [
            'user_id'        => $this->member->id,
            'advance_amount' => 100000000.00,
            'purpose'        => 'Overflow amount',
            'issued_date'    => '2026-12-25',
        ])->assertStatus(422);

        // Auto-code remains unique after soft delete
        $firstId = $this->postJson('/api/cash-advances/store', [
            'user_id'        => $this->member->id,
            'advance_amount' => 500,
            'purpose'        => 'First run',
            'issued_date'    => '2026-12-25',
        ])->assertCreated()->assertJsonPath('data.advance_code', 'ADV-2026-12-01')->json('data.id');

        $this->postJson("/api/cash-advances/delete/{$firstId}")->assertOk();

        $this->postJson('/api/cash-advances/store', [
            'user_id'        => $this->member->id,
            'advance_amount' => 600,
            'purpose'        => 'Second run',
            'issued_date'    => '2026-12-25',
        ])->assertCreated()->assertJsonPath('data.advance_code', 'ADV-2026-12-02');
    }

    public function test_inactive_pool_rejected_for_cash_advance_issue(): void
    {
        Sanctum::actingAs($this->admin);

        $this->pool->update(['status' => 2]);

        $this->postJson('/api/cash-advances/store', [
            'user_id'         => $this->member->id,
            'monthly_pool_id' => $this->pool->id,
            'advance_amount'  => 500,
            'purpose'         => 'Inactive pool test',
            'issued_date'     => '2026-12-25',
        ])->assertStatus(422);
    }
}
