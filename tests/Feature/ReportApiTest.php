<?php

namespace Tests\Feature;

use App\Models\CashAdvance;
use App\Models\CommonFund;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseSplit;
use App\Models\FixedBill;
use App\Models\MonthlyPool;
use App\Models\MonthlyPoolContribution;
use App\Models\Penalty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $member;
    protected User $viewerWithoutReportAccess;

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'report list',
            'report export',
        ];

        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions(['report list']);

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

        $this->viewerWithoutReportAccess = User::factory()->create([
            'name'      => 'Restricted User',
            'phone'     => '9800000003',
            'role'      => 2,
            'status'    => 1,
            'is_active' => 1,
        ]);
    }

    public function test_unauthenticated_and_unauthorized_requests_are_rejected(): void
    {
        $this->postJson('/api/reports')->assertUnauthorized();
        $this->postJson('/api/reports/export-pdf')->assertUnauthorized();

        Sanctum::actingAs($this->viewerWithoutReportAccess);
        $this->postJson('/api/reports')->assertForbidden();
        $this->postJson('/api/reports/export-pdf')->assertForbidden();

        Sanctum::actingAs($this->member);
        $this->postJson('/api/reports/export-pdf')->assertForbidden();
    }

    public function test_empty_period_returns_clean_zero_and_dash_fallbacks(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->postJson('/api/reports', [
            'month' => 1,
            'year'  => 2026,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.period.pool_code', '-')
            ->assertJsonPath('data.period.period_label', 'January 2026')
            ->assertJsonPath('data.summary.total_inflow', 0)
            ->assertJsonPath('data.summary.closing_balance', 0)
            ->assertJsonPath('data.summary.expense_count', 0)
            ->assertJsonPath('data.categories', [])
            ->assertJsonPath('data.ledger', [])
            ->assertJsonPath('data.pagination.total', 0);
    }

    public function test_report_aggregates_accurately_without_double_counting_and_supports_filters(): void
    {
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
            'paid_amount'     => 3000,
            'payment_status'  => 3,
            'payment_mode'    => 1,
            'payment_date'    => '2026-12-03',
            'status'          => 1,
            'added_by'        => $this->admin->id,
            'updated_by'      => $this->admin->id,
        ]);

        $groceryCategory = ExpenseCategory::create([
            'name'          => 'Grocery',
            'category_type' => 1,
            'color_code'    => '#059669',
            'status'        => 1,
            'added_by'      => $this->admin->id,
            'updated_by'    => $this->admin->id,
        ]);

        $rentCategory = ExpenseCategory::create([
            'name'          => 'Rent',
            'category_type' => 2,
            'color_code'    => '#0284C7',
            'status'        => 1,
            'added_by'      => $this->admin->id,
            'updated_by'    => $this->admin->id,
        ]);

        $rentExpense = Expense::create([
            'title'           => 'Flat Rent December',
            'category_id'     => $rentCategory->id,
            'monthly_pool_id' => $pool->id,
            'total_amount'    => 4000,
            'paid_by'         => $this->admin->id,
            'expense_date'    => '2026-12-05',
            'payment_source'  => Expense::PAYMENT_SOURCE_MONTHLY_POOL,
            'payment_mode'    => Expense::PAYMENT_MODE_BANK_TRANSFER,
            'split_type'      => Expense::SPLIT_TYPE_EQUAL,
            'status'          => Expense::STATUS_ACTIVE,
            'added_by'        => $this->admin->id,
            'updated_by'      => $this->admin->id,
        ]);

        FixedBill::create([
            'bill_name'           => 'Flat Rent',
            'expense_id'          => $rentExpense->id,
            'monthly_pool_id'     => $pool->id,
            'expense_category_id' => $rentCategory->id,
            'bill_type'           => FixedBill::BILL_TYPE_FIXED,
            'payment_source'      => FixedBill::PAYMENT_SOURCE_MONTHLY_POOL,
            'target_month'        => 12,
            'target_year'         => 2026,
            'total_amount'        => 4000,
            'per_head_share'      => 2000,
            'member_count'        => 2,
            'due_date'            => '2026-12-05',
            'paid_by'             => $this->admin->id,
            'bill_status'         => FixedBill::BILL_STATUS_PAID,
            'status'              => FixedBill::STATUS_ACTIVE,
            'added_by'            => $this->admin->id,
            'updated_by'          => $this->admin->id,
        ]);

        $advance = CashAdvance::create([
            'advance_code'            => 'ADV-2026-12-01',
            'user_id'                 => $this->member->id,
            'monthly_pool_id'         => $pool->id,
            'advance_amount'          => 1000,
            'purpose'                 => 'Vegetables Run',
            'issued_date'             => '2026-12-10',
            'settled_spend_amount'    => 700,
            'unspent_returned_amount' => 300,
            'reimbursement_due'       => 0,
            'advance_status'          => CashAdvance::ADVANCE_STATUS_FULLY_SETTLED,
            'approved_by'             => $this->admin->id,
            'status'                  => CashAdvance::STATUS_ACTIVE,
            'added_by'                => $this->admin->id,
            'updated_by'              => $this->admin->id,
        ]);

        $vegExpense = Expense::create([
            'title'           => 'Fresh Vegetables',
            'category_id'     => $groceryCategory->id,
            'monthly_pool_id' => $pool->id,
            'cash_advance_id' => $advance->id,
            'total_amount'    => 700,
            'paid_by'         => $this->member->id,
            'expense_date'    => '2026-12-11',
            'payment_source'  => Expense::PAYMENT_SOURCE_CASH_ADVANCE,
            'payment_mode'    => Expense::PAYMENT_MODE_CASH,
            'split_type'      => Expense::SPLIT_TYPE_EQUAL,
            'status'          => Expense::STATUS_ACTIVE,
            'added_by'        => $this->member->id,
            'updated_by'      => $this->member->id,
        ]);

        $milkExpense = Expense::create([
            'title'           => 'Morning Milk',
            'category_id'     => $groceryCategory->id,
            'monthly_pool_id' => $pool->id,
            'total_amount'    => 300,
            'paid_by'         => $this->member->id,
            'expense_date'    => '2026-12-15',
            'payment_source'  => Expense::PAYMENT_SOURCE_PERSONAL,
            'payment_mode'    => Expense::PAYMENT_MODE_UPI,
            'split_type'      => Expense::SPLIT_TYPE_EQUAL,
            'status'          => Expense::STATUS_ACTIVE,
            'added_by'        => $this->member->id,
            'updated_by'      => $this->member->id,
        ]);

        ExpenseSplit::create([
            'expense_id'        => $milkExpense->id,
            'user_id'           => $this->admin->id,
            'share_amount'      => 150,
            'settlement_status' => ExpenseSplit::SETTLEMENT_STATUS_PENDING,
            'status'            => ExpenseSplit::STATUS_ACTIVE,
            'added_by'          => $this->member->id,
            'updated_by'        => $this->member->id,
        ]);

        ExpenseSplit::create([
            'expense_id'        => $milkExpense->id,
            'user_id'           => $this->member->id,
            'share_amount'      => 150,
            'settlement_status' => ExpenseSplit::SETTLEMENT_STATUS_PENDING,
            'status'            => ExpenseSplit::STATUS_ACTIVE,
            'added_by'          => $this->member->id,
            'updated_by'        => $this->member->id,
        ]);

        $penalty = Penalty::create([
            'user_id'        => $this->member->id,
            'reason'         => 'Missed night dishes',
            'amount'         => 50,
            'fine_date'      => '2026-12-20',
            'penalty_status' => Penalty::PENALTY_STATUS_UNPAID,
            'status'         => Penalty::STATUS_ACTIVE,
            'added_by'       => $this->admin->id,
            'updated_by'     => $this->admin->id,
        ]);

        CommonFund::create([
            'transaction_type'     => CommonFund::TYPE_PENALTY_INFLOW,
            'amount'               => 50,
            'reference_penalty_id' => $penalty->id,
            'transaction_date'     => '2026-12-20',
            'notes'                => 'Penalty credited',
            'logged_by'            => $this->admin->id,
            'status'               => CommonFund::STATUS_ACTIVE,
            'added_by'             => $this->admin->id,
            'updated_by'           => $this->admin->id,
        ]);

        Sanctum::actingAs($this->member);
        $reportResponse = $this->postJson('/api/reports', [
            'monthly_pool_id' => $pool->id,
            'per_page'        => 10,
        ]);

        $reportResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.period.pool_status_label', 'Ongoing')
            ->assertJsonMissingPath('data.period.pool_status_lbl')
            ->assertJsonMissingPath('data.period.month_name')
            ->assertJsonMissingPath('data.ledger.0.date_formatted')
            ->assertJsonMissingPath('data.ledger.0.badge_tone')
            ->assertJsonMissingPath('data.ledger.0.is_receipt_pdf')
            ->assertJsonPath('data.summary.total_inflow', 9000)
            ->assertJsonPath('data.summary.direct_pool_spend', 4000)
            ->assertJsonPath('data.summary.net_advance_outflow', 700)
            ->assertJsonPath('data.summary.total_pool_outflow', 4700)
            ->assertJsonPath('data.summary.closing_balance', 4300)
            ->assertJsonPath('data.summary.total_expenses', 5000)
            ->assertJsonPath('data.summary.expense_count', 3)
            ->assertJsonPath('data.summary.fixed_bills_total', 4000)
            ->assertJsonPath('data.summary.fixed_bills_due', 0)
            ->assertJsonPath('data.summary.fines_unpaid', 50)
            ->assertJsonPath('data.summary.common_fund_net', 50)
            ->assertJsonPath('data.categories.0.category_name', 'Rent')
            ->assertJsonPath('data.categories.0.percentage', 80)
            ->assertJsonPath('data.ledger.0.entry_type', 'penalty')
            ->assertJsonPath('data.pagination.total', 7);

        $memberSummary = collect($reportResponse->json('data.member_summary'))->keyBy('user_id');
        $this->assertEquals(5000, $memberSummary[$this->admin->id]['pool_paid']);
        $this->assertEquals(0, $memberSummary[$this->admin->id]['net_position']);
        $this->assertEquals(300, $memberSummary[$this->member->id]['personal_paid']);
        $this->assertEquals(2000, $memberSummary[$this->member->id]['pool_pending']);
        $this->assertEquals(-1750, $memberSummary[$this->member->id]['net_position']);

        $filteredResponse = $this->postJson('/api/reports', [
            'monthly_pool_id' => $pool->id,
            'category_id'     => $groceryCategory->id,
            'payment_source'  => Expense::PAYMENT_SOURCE_PERSONAL,
            'search'          => 'Milk',
        ]);

        $filteredResponse->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.ledger.0.title', 'Morning Milk');
    }

    public function test_admin_can_export_monthly_pdf_statement(): void
    {
        $pool = MonthlyPool::create([
            'pool_code'                => 'POL-2026-12',
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 5000,
            'opening_balance'          => 500,
            'total_target_amount'      => 10000,
            'pool_status'              => 1,
            'status'                   => 1,
            'added_by'                 => $this->admin->id,
            'updated_by'               => $this->admin->id,
        ]);

        Sanctum::actingAs($this->admin);
        $pdfResponse = $this->post('/api/reports/export-pdf', [
            'monthly_pool_id' => $pool->id,
        ]);

        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));
        $this->assertStringContainsString('Flat-Kharch-Statement-2026-12.pdf', (string) $pdfResponse->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());
    }
}
