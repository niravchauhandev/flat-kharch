<?php

namespace Tests\Feature;

use App\Models\CashAdvance;
use App\Models\Chore;
use App\Models\ChoreLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FixedBill;
use App\Models\InventoryItem;
use App\Models\Leave;
use App\Models\MealPoll;
use App\Models\MonthlyPool;
use App\Models\MonthlyPoolContribution;
use App\Models\Penalty;
use App\Models\RoomRule;
use App\Models\TiffinPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'meal-poll list',
            'meal-poll add',
            'chore list',
            'chore add',
            'expense list',
            'expense add',
            'grocery list',
            'room-rule list',
            'room-rule add',
            'room-rule edit',
            'room-rule delete',
            'leave list',
            'leave add',
        ];

        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions(['meal-poll list', 'meal-poll add', 'chore list', 'chore add', 'grocery list', 'room-rule list', 'room-rule add']);

        $this->admin = User::factory()->create([
            'name'      => 'Admin Lead',
            'phone'     => '9800000001',
            'role'      => 1,
            'status'    => 1,
            'is_active' => 1,
        ]);
        $this->admin->assignRole($adminRole);

        $this->member = User::factory()->create([
            'name'      => 'Room Member',
            'phone'     => '9800000002',
            'role'      => 2,
            'status'    => 1,
            'is_active' => 1,
        ]);
        $this->member->assignRole($memberRole);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->postJson('/api/dashboard')->assertUnauthorized();
    }

    public function test_empty_database_returns_clean_fallback_payload(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->postJson('/api/dashboard', ['date' => '2026-12-26']);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.active_pool', null)
            ->assertJsonPath('data.month_expenses.expense_count', 0)
            ->assertJsonPath('data.chores_today.my_duties', [])
            ->assertJsonPath('data.alerts_strip.grocery.shopping_list_count', 0)
            ->assertJsonPath('data.occupancy.present_today', 2)
            ->assertJsonPath('data.recent_activity', []);
    }

    public function test_command_center_aggregates_live_modules_without_double_counting(): void
    {
        $referenceDate = '2026-12-26';

        $pool = MonthlyPool::create([
            'pool_code'                => 'POL-2026-12',
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 5000,
            'opening_balance'          => 1000,
            'total_target_amount'      => 10000,
            'pool_status'              => 1,
            'status'                   => 1,
            'added_by'                 => $this->admin->id,
            'updated_by'               => $this->admin->id,
        ]);

        MonthlyPoolContribution::create([
            'monthly_pool_id' => $pool->id,
            'user_id'         => $this->admin->id,
            'expected_amount' => 5000,
            'paid_amount'     => 5000,
            'payment_status'  => 1,
            'payment_mode'    => 2,
            'payment_date'    => '2026-12-01',
            'status'          => 1,
            'added_by'        => $this->admin->id,
            'updated_by'      => $this->admin->id,
        ]);

        MonthlyPoolContribution::create([
            'monthly_pool_id' => $pool->id,
            'user_id'         => $this->member->id,
            'expected_amount' => 5000,
            'paid_amount'     => 2000,
            'payment_status'  => 3,
            'payment_mode'    => 1,
            'payment_date'    => '2026-12-05',
            'status'          => 1,
            'added_by'        => $this->admin->id,
            'updated_by'      => $this->admin->id,
        ]);

        $category = ExpenseCategory::create([
            'name'          => 'Grocery',
            'category_type' => 1,
            'status'        => 1,
            'added_by'      => $this->admin->id,
            'updated_by'    => $this->admin->id,
        ]);

        Expense::create([
            'title'           => 'Monthly Rice Bag',
            'category_id'     => $category->id,
            'monthly_pool_id' => $pool->id,
            'total_amount'    => 1200,
            'paid_by'         => $this->admin->id,
            'expense_date'    => '2026-12-20',
            'payment_source'  => Expense::PAYMENT_SOURCE_MONTHLY_POOL,
            'payment_mode'    => Expense::PAYMENT_MODE_UPI,
            'split_type'      => Expense::SPLIT_TYPE_EQUAL,
            'status'          => Expense::STATUS_ACTIVE,
            'added_by'        => $this->admin->id,
            'updated_by'      => $this->admin->id,
        ]);

        $advance = CashAdvance::create([
            'advance_code'            => 'ADV-2026-12-01',
            'user_id'                 => $this->member->id,
            'monthly_pool_id'         => $pool->id,
            'advance_amount'          => 1000,
            'purpose'                 => 'Vegetables Run',
            'issued_date'             => '2026-12-22',
            'settled_spend_amount'    => 600,
            'unspent_returned_amount' => 200,
            'reimbursement_due'       => 0,
            'advance_status'          => CashAdvance::ADVANCE_STATUS_PARTIALLY_SETTLED,
            'approved_by'             => $this->admin->id,
            'status'                  => CashAdvance::STATUS_ACTIVE,
            'added_by'                => $this->admin->id,
            'updated_by'              => $this->admin->id,
        ]);

        Expense::create([
            'title'           => 'Fresh Vegetables',
            'category_id'     => $category->id,
            'monthly_pool_id' => $pool->id,
            'cash_advance_id' => $advance->id,
            'total_amount'    => 600,
            'paid_by'         => $this->member->id,
            'expense_date'    => '2026-12-25',
            'payment_source'  => Expense::PAYMENT_SOURCE_CASH_ADVANCE,
            'payment_mode'    => Expense::PAYMENT_MODE_CASH,
            'split_type'      => Expense::SPLIT_TYPE_EQUAL,
            'status'          => Expense::STATUS_ACTIVE,
            'added_by'        => $this->member->id,
            'updated_by'      => $this->member->id,
        ]);

        MealPoll::create([
            'user_id'       => $this->admin->id,
            'poll_date'     => $referenceDate,
            'meal_type'     => MealPoll::MEAL_TYPE_LUNCH,
            'meal_status'   => MealPoll::MEAL_STATUS_EATING,
            'lock_status'   => MealPoll::LOCK_STATUS_OPEN,
            'override_flag' => MealPoll::OVERRIDE_NORMAL,
            'status'        => MealPoll::STATUS_ACTIVE,
            'added_by'      => $this->admin->id,
            'updated_by'    => $this->admin->id,
        ]);

        TiffinPlan::create([
            'plan_date'             => '2026-12-27',
            'menu_name'             => 'Chana Masala',
            'ready_by_time'         => '08:00:00',
            'needs_soaking'         => TiffinPlan::NEEDS_SOAKING_YES,
            'soak_item_name'        => 'Kabuli Chana',
            'soak_assigned_user_id' => $this->admin->id,
            'soak_status'           => TiffinPlan::SOAK_STATUS_PENDING,
            'lock_status'           => TiffinPlan::LOCK_STATUS_OPEN,
            'status'                => TiffinPlan::STATUS_ACTIVE,
            'added_by'              => $this->admin->id,
            'updated_by'            => $this->admin->id,
        ]);

        $chore = Chore::create([
            'chore_name'          => 'Evening Dishes',
            'frequency'           => Chore::FREQUENCY_DAILY,
            'default_fine_amount' => 50,
            'order_seq'           => 1,
            'status'              => Chore::STATUS_ACTIVE,
            'added_by'            => $this->admin->id,
            'updated_by'          => $this->admin->id,
        ]);

        $choreLog = ChoreLog::create([
            'chore_id'         => $chore->id,
            'assigned_user_id' => $this->member->id,
            'duty_date'        => $referenceDate,
            'duty_status'      => ChoreLog::DUTY_STATUS_PENDING,
            'status'           => ChoreLog::STATUS_ACTIVE,
            'added_by'         => $this->admin->id,
            'updated_by'       => $this->admin->id,
        ]);

        Penalty::create([
            'user_id'        => $this->member->id,
            'chore_log_id'   => $choreLog->id,
            'reason'         => 'Previous missed chore',
            'amount'         => 50,
            'fine_date'      => '2026-12-24',
            'penalty_status' => Penalty::PENALTY_STATUS_UNPAID,
            'status'         => Penalty::STATUS_ACTIVE,
            'added_by'       => $this->admin->id,
            'updated_by'     => $this->admin->id,
        ]);

        FixedBill::create([
            'bill_name'           => 'Flat Rent',
            'bill_type'           => FixedBill::BILL_TYPE_FIXED,
            'payment_source'      => FixedBill::PAYMENT_SOURCE_MONTHLY_POOL,
            'target_month'        => 12,
            'target_year'         => 2026,
            'total_amount'        => 12000,
            'per_head_share'      => 6000,
            'member_count'        => 2,
            'due_date'            => '2026-12-30',
            'bill_status'         => FixedBill::BILL_STATUS_SCHEDULED,
            'status'              => FixedBill::STATUS_ACTIVE,
            'added_by'            => $this->admin->id,
            'updated_by'          => $this->admin->id,
        ]);

        InventoryItem::create([
            'item_name'      => 'Cooking Oil',
            'category_id'    => $category->id,
            'stock_status'   => InventoryItem::STOCK_RUNNING_LOW,
            'priority'       => InventoryItem::PRIORITY_URGENT,
            'estimated_cost' => 650,
            'status'         => InventoryItem::STATUS_ACTIVE,
            'added_by'       => $this->admin->id,
            'updated_by'     => $this->admin->id,
        ]);

        Leave::create([
            'user_id'         => $this->member->id,
            'start_date'      => '2026-12-28',
            'end_date'        => '2026-12-30',
            'approval_status' => Leave::APPROVAL_PENDING,
            'status'          => Leave::STATUS_ACTIVE,
            'added_by'        => $this->member->id,
            'updated_by'      => $this->member->id,
        ]);

        RoomRule::create([
            'title'           => 'Lights Off at 11 PM',
            'description'     => 'Turn off hall lights after 11 PM.',
            'display_order'   => 1,
            'approval_status' => RoomRule::APPROVAL_PENDING,
            'suggested_by'    => $this->member->id,
            'status'          => RoomRule::STATUS_ACTIVE,
            'added_by'        => $this->member->id,
            'updated_by'      => $this->member->id,
        ]);

        Sanctum::actingAs($this->admin);
        $adminResponse = $this->postJson('/api/dashboard', ['date' => $referenceDate]);

        $adminResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.active_pool.total_inflow', 8000)
            ->assertJsonPath('data.active_pool.direct_pool_spend', 1200)
            ->assertJsonPath('data.active_pool.net_advance_outflow', 800)
            ->assertJsonPath('data.active_pool.total_pool_outflow', 2000)
            ->assertJsonPath('data.active_pool.available_balance', 6000)
            ->assertJsonPath('data.active_pool.burn_rate_percentage', 25)
            ->assertJsonPath('data.month_expenses.expense_count', 2)
            ->assertJsonPath('data.month_expenses.total_amount', 1800)
            ->assertJsonPath('data.meal_and_tiffin.lunch.counts.eating', 1)
            ->assertJsonPath('data.meal_and_tiffin.tiffin.menu_name', 'Chana Masala')
            ->assertJsonPath('data.meal_and_tiffin.tiffin.soak_required', true)
            ->assertJsonPath('data.alerts_strip.grocery.shopping_list_count', 1)
            ->assertJsonPath('data.alerts_strip.fixed_bills.pending_count', 1)
            ->assertJsonPath('data.alerts_strip.pending_leaves_count', 1)
            ->assertJsonPath('data.alerts_strip.pending_room_rules_count', 1)
            ->assertJsonPath('data.recent_activity.0.title', 'Fresh Vegetables')
            ->assertJsonPath('data.activity_pagination.total', 4)
            ->assertJsonPath('data.activity_pagination.from', 1)
            ->assertJsonPath('data.activity_pagination.to', 4);

        $filteredResponse = $this->postJson('/api/dashboard', [
            'date'          => $referenceDate,
            'activity_type' => 'expense',
            'search'        => 'Rice',
            'page'          => 1,
            'per_page'      => 6,
        ]);

        $filteredResponse->assertOk()
            ->assertJsonPath('data.activity_pagination.total', 1)
            ->assertJsonPath('data.recent_activity.0.title', 'Monthly Rice Bag');

        $this->assertStringContainsString('POL-2026-12', $adminResponse->json('data.whatsapp_summary_text'));

        Sanctum::actingAs($this->member);
        $memberResponse = $this->postJson('/api/dashboard', ['date' => $referenceDate]);

        $memberResponse->assertOk()
            ->assertJsonPath('data.chores_today.my_duties.0.chore_name', 'Evening Dishes')
            ->assertJsonPath('data.my_status.unpaid_fines_amount', 50)
            ->assertJsonPath('data.alerts_strip.pending_leaves_count', 0)
            ->assertJsonPath('data.alerts_strip.pending_room_rules_count', 0);
    }
}
