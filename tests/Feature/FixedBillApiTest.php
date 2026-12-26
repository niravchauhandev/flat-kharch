<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\FixedBill;
use App\Models\FixedBillShare;
use App\Models\FixedBillTemplate;
use App\Models\MonthlyPool;
use App\Models\MonthlyPoolContribution;
use App\Models\User;
use App\Services\MonthlyPoolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FixedBillApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected array $members = [];

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'fixed-bill list',
            'fixed-bill add',
            'fixed-bill edit',
            'fixed-bill delete',
        ];
        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions(['fixed-bill list']);

        $this->admin = User::factory()->create([
            'name'      => 'Admin User',
            'phone'     => '9800000001',
            'role'      => 1,
            'status'    => 1,
            'is_active' => 1,
        ]);
        $this->admin->assignRole($adminRole);

        $this->members[] = $this->admin;

        for ($i = 2; $i <= 8; $i++) {
            $member = User::factory()->create([
                'name'      => "Member {$i}",
                'phone'     => '980000000' . $i,
                'role'      => 2,
                'status'    => 1,
                'is_active' => 1,
            ]);
            $member->assignRole($memberRole);
            $this->members[] = $member;
        }
    }

    protected function tearDown(): void
    {
        $uploadDir = public_path('uploads/fixed-bills');
        if (File::isDirectory($uploadDir)) {
            File::cleanDirectory($uploadDir);
        }
        parent::tearDown();
    }

    public function test_admin_can_create_templates_generate_monthly_bills_and_avoid_duplicates(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/fixed-bills/templates/store', [
            'bill_name'              => 'Room Rent',
            'bill_type'              => 1,
            'default_payment_source' => 1,
            'default_amount'         => 19300,
            'due_day'                => 3,
        ])->assertCreated();

        $this->postJson('/api/fixed-bills/templates/store', [
            'bill_name'              => 'Cook / Rasoi',
            'bill_type'              => 1,
            'default_payment_source' => 1,
            'default_amount'         => 12000,
            'due_day'                => 5,
        ])->assertCreated();

        $this->postJson('/api/fixed-bills/generate-monthly', [
            'target_month' => 12,
            'target_year'  => 2026,
        ])->assertOk()->assertJsonPath('data.created_count', 2);

        $this->postJson('/api/fixed-bills/generate-monthly', [
            'target_month' => 12,
            'target_year'  => 2026,
        ])->assertOk()
            ->assertJsonPath('data.created_count', 0)
            ->assertJsonPath('data.skipped_count', 2);

        $rentBill = FixedBill::where('bill_name', 'Room Rent')->firstOrFail();
        $this->assertEquals(19300.00, (float) $rentBill->total_amount);
        $this->assertEquals(2412.50, (float) $rentBill->per_head_share);
        $this->assertEquals(8, (int) $rentBill->member_count);
        $this->assertEquals('2026-12-03', $rentBill->due_date->format('Y-m-d'));
        $this->assertEquals(FixedBill::BILL_STATUS_SCHEDULED, (int) $rentBill->bill_status);

        $rasoiBill = FixedBill::where('bill_name', 'Cook / Rasoi')->firstOrFail();
        $this->assertEquals(12000.00, (float) $rasoiBill->total_amount);
        $this->assertEquals(1500.00, (float) $rasoiBill->per_head_share);
        $this->assertEquals('2026-12-05', $rasoiBill->due_date->format('Y-m-d'));
    }

    public function test_paying_bills_from_monthly_pool_creates_linked_expense_and_updates_balance_without_double_counting(): void
    {
        Sanctum::actingAs($this->admin);

        $poolService = app(MonthlyPoolService::class);
        $pool = $poolService->storeMonthlyPool([
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 6000,
            'opening_balance'          => 0,
        ], $this->admin->id);

        foreach ($this->members as $member) {
            $contribution = MonthlyPoolContribution::where('monthly_pool_id', $pool->id)
                ->where('user_id', $member->id)
                ->firstOrFail();

            $poolService->recordContributionPayment($contribution->id, [
                'paid_amount'  => 6000,
                'payment_mode' => 2,
                'payment_date' => '2026-12-02',
            ], $this->admin->id);
        }

        $rentResponse = $this->postJson('/api/fixed-bills/store', [
            'bill_name'      => 'Room Rent',
            'bill_type'      => 1,
            'payment_source' => 1,
            'target_month'   => 12,
            'target_year'    => 2026,
            'total_amount'   => 19300,
            'due_date'       => '2026-12-03',
        ])->assertCreated();

        $rasoiResponse = $this->postJson('/api/fixed-bills/store', [
            'bill_name'      => 'Cook / Rasoi',
            'bill_type'      => 1,
            'payment_source' => 1,
            'target_month'   => 12,
            'target_year'    => 2026,
            'total_amount'   => 12000,
            'due_date'       => '2026-12-05',
        ])->assertCreated();

        $rentId = $rentResponse->json('data.id');
        $rasoiId = $rasoiResponse->json('data.id');

        $this->postJson("/api/fixed-bills/{$rentId}/pay", [
            'payment_source' => 1,
            'payment_mode'   => 2,
            'paid_by'        => $this->admin->id,
            'paid_at'        => '2026-12-03',
        ])->assertOk()->assertJsonPath('data.bill.bill_status', FixedBill::BILL_STATUS_PAID);

        $this->postJson("/api/fixed-bills/{$rasoiId}/pay", [
            'payment_source' => 1,
            'payment_mode'   => 2,
            'paid_by'        => $this->admin->id,
            'paid_at'        => '2026-12-05',
        ])->assertOk();

        $financial = $poolService->getPoolFinancialSummary($pool->fresh());
        $this->assertEquals(48000.00, $financial['total_collected']);
        $this->assertEquals(31300.00, $financial['direct_pool_spend']);
        $this->assertEquals(16700.00, $financial['closing_balance']);
        $this->assertEquals(2, Expense::where('monthly_pool_id', $pool->id)->where('status', Expense::STATUS_ACTIVE)->count());

        $this->assertEquals(
            8,
            FixedBillShare::where('fixed_bill_id', $rentId)
                ->where('payment_status', FixedBillShare::PAYMENT_STATUS_COVERED_BY_POOL)
                ->count()
        );

        $this->postJson("/api/fixed-bills/delete/{$rasoiId}")->assertOk();
        $financialAfterDelete = $poolService->getPoolFinancialSummary($pool->fresh());
        $this->assertEquals(28700.00, $financialAfterDelete['closing_balance']);
    }

    public function test_shortfall_warning_when_pool_cash_is_low_on_early_date(): void
    {
        Sanctum::actingAs($this->admin);

        $poolService = app(MonthlyPoolService::class);
        $pool = $poolService->storeMonthlyPool([
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 6000,
        ], $this->admin->id);

        foreach (array_slice($this->members, 0, 2) as $member) {
            $contribution = MonthlyPoolContribution::where('monthly_pool_id', $pool->id)
                ->where('user_id', $member->id)
                ->firstOrFail();

            $poolService->recordContributionPayment($contribution->id, [
                'paid_amount'  => 6000,
                'payment_mode' => 2,
                'payment_date' => '2026-12-02',
            ], $this->admin->id);
        }

        $billId = $this->postJson('/api/fixed-bills/store', [
            'bill_name'      => 'Room Rent',
            'bill_type'      => 1,
            'payment_source' => 1,
            'target_month'   => 12,
            'target_year'    => 2026,
            'total_amount'   => 19300,
            'due_date'       => '2026-12-03',
        ])->assertCreated()->json('data.id');

        $payResponse = $this->postJson("/api/fixed-bills/{$billId}/pay", [
            'payment_source' => 1,
            'payment_mode'   => 2,
        ])->assertOk();

        $this->assertNotNull($payResponse->json('data.pool_shortfall_warning'));
        $this->assertStringContainsString('7,300.00', $payResponse->json('data.pool_shortfall_warning'));
    }

    public function test_metered_electricity_calculation_and_previous_reading_carry_forward(): void
    {
        Sanctum::actingAs($this->admin);

        $templateId = $this->postJson('/api/fixed-bills/templates/store', [
            'bill_name'              => 'Electricity Bill',
            'bill_type'              => 2,
            'default_payment_source' => 1,
            'default_per_unit_rate'  => 8,
            'due_day'                => 10,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/fixed-bills/store', [
            'template_id'            => $templateId,
            'bill_name'              => 'Electricity Bill',
            'bill_type'              => 2,
            'payment_source'         => 1,
            'target_month'           => 11,
            'target_year'            => 2026,
            'meter_previous_reading' => 1000,
            'meter_current_reading'  => 1250,
            'per_unit_rate'          => 8,
            'due_date'               => '2026-11-10',
        ])->assertCreated()
            ->assertJsonPath('data.units_consumed', 250)
            ->assertJsonPath('data.total_amount', 2000);

        $this->postJson('/api/fixed-bills/generate-monthly', [
            'target_month' => 12,
            'target_year'  => 2026,
        ])->assertOk()->assertJsonPath('data.created_count', 1);

        $decBill = FixedBill::where('template_id', $templateId)
            ->where('target_month', 12)
            ->where('target_year', 2026)
            ->firstOrFail();

        $this->assertEquals(1250.00, (float) $decBill->meter_previous_reading);
        $this->assertEquals(FixedBill::BILL_STATUS_DRAFT, (int) $decBill->bill_status);
    }

    public function test_direct_member_shares_collection_does_not_create_expense_and_updates_status(): void
    {
        Sanctum::actingAs($this->admin);

        $billData = $this->postJson('/api/fixed-bills/store', [
            'bill_name'      => 'AC Repair Extra',
            'bill_type'      => 3,
            'payment_source' => 3,
            'target_month'   => 12,
            'target_year'    => 2026,
            'total_amount'   => 1000,
            'due_date'       => '2026-12-15',
        ])->assertCreated()->json('data');

        $this->assertEquals(0, Expense::count());
        $shares = $billData['shares'];
        $this->assertCount(8, $shares);
        $this->assertEquals(1000.00, round(array_sum(array_column($shares, 'expected_amount')), 2));

        $firstShare = $shares[0];
        $this->postJson("/api/fixed-bills/shares/{$firstShare['id']}/payment", [
            'paid_amount'  => $firstShare['expected_amount'],
            'payment_mode' => 2,
        ])->assertOk()->assertJsonPath('data.payment_status', FixedBillShare::PAYMENT_STATUS_PAID);

        $this->assertEquals(FixedBill::BILL_STATUS_PARTIAL, (int) FixedBill::findOrFail($billData['id'])->bill_status);

        foreach (array_slice($shares, 1) as $share) {
            $this->postJson("/api/fixed-bills/shares/{$share['id']}/payment", [
                'paid_amount'  => $share['expected_amount'],
                'payment_mode' => 2,
            ])->assertOk();
        }

        $this->assertEquals(FixedBill::BILL_STATUS_PAID, (int) FixedBill::findOrFail($billData['id'])->bill_status);
        $this->assertEquals(0, Expense::count());
    }

    public function test_receipt_upload_rejects_webp_and_cleans_up_physical_file_on_delete(): void
    {
        Sanctum::actingAs($this->admin);

        $this->post('/api/fixed-bills/store', [
            'bill_name'      => 'WiFi Bill',
            'bill_type'      => 1,
            'payment_source' => 1,
            'target_month'   => 12,
            'target_year'    => 2026,
            'total_amount'   => 999,
            'due_date'       => '2026-12-12',
            'bill_image'     => UploadedFile::fake()->create('receipt.webp', 50, 'image/webp'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $response = $this->post('/api/fixed-bills/store', [
            'bill_name'      => 'WiFi Bill',
            'bill_type'      => 1,
            'payment_source' => 1,
            'target_month'   => 12,
            'target_year'    => 2026,
            'total_amount'   => 999,
            'due_date'       => '2026-12-12',
            'bill_image'     => UploadedFile::fake()->create('receipt.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $fileName = $response->json('data.bill_image');
        $billId = $response->json('data.id');
        $this->assertFileExists(public_path("uploads/fixed-bills/{$fileName}"));

        $this->postJson("/api/fixed-bills/delete/{$billId}")->assertOk();
        $this->assertFileDoesNotExist(public_path("uploads/fixed-bills/{$fileName}"));
    }

    public function test_member_can_view_fixed_bills_but_cannot_mutate(): void
    {
        $member = $this->members[1];
        Sanctum::actingAs($member);

        $this->postJson('/api/fixed-bills')->assertOk();

        $this->postJson('/api/fixed-bills/store', [
            'bill_name'      => 'Blocked Bill',
            'bill_type'      => 1,
            'payment_source' => 1,
            'target_month'   => 12,
            'target_year'    => 2026,
            'total_amount'   => 500,
            'due_date'       => '2026-12-10',
        ])->assertStatus(403);
    }

    public function test_artisan_commands_run_cleanly(): void
    {
        FixedBillTemplate::create([
            'bill_name'              => 'Room Rent',
            'bill_type'              => FixedBillTemplate::BILL_TYPE_FIXED,
            'default_payment_source' => FixedBillTemplate::PAYMENT_SOURCE_MONTHLY_POOL,
            'default_amount'         => 19300,
            'due_day'                => 3,
            'status'                 => FixedBillTemplate::STATUS_ACTIVE,
            'added_by'               => $this->admin->id,
            'updated_by'             => $this->admin->id,
        ]);

        $this->artisan('bills:generate-monthly', ['--month' => 12, '--year' => 2026])
            ->assertExitCode(0);

        $this->artisan('bills:remind', ['--date' => '2026-12-02'])
            ->assertExitCode(0);

        $this->assertDatabaseHas('app_notifications', [
            'user_id'    => $this->admin->id,
            'action_url' => '/fixed-bills',
        ]);
    }
}
