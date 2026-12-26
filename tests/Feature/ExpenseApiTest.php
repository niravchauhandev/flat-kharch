<?php

namespace Tests\Feature;

use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseSplit;
use App\Models\MonthlyPool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpenseApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $memberOne;
    private User $memberTwo;
    private MonthlyPool $pool;
    private ExpenseCategory $category;
    private CashAdvance $advance;

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'expense list', 'expense add', 'expense edit', 'expense delete',
        ];
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions(['expense list']);

        $this->admin = User::create([
            'name'      => 'Admin Flatmate',
            'email'     => 'admin@flat.com',
            'phone'     => '9876543210',
            'role'      => 1,
            'password'  => Hash::make('password'),
            'is_active' => 1,
            'status'    => 1,
        ]);
        $this->admin->assignRole($adminRole);

        $this->memberOne = User::create([
            'name'      => 'Member One',
            'email'     => 'member1@flat.com',
            'phone'     => '9876543211',
            'role'      => 2,
            'password'  => Hash::make('password'),
            'is_active' => 1,
            'status'    => 1,
        ]);
        $this->memberOne->assignRole($memberRole);

        $this->memberTwo = User::create([
            'name'      => 'Member Two',
            'email'     => 'member2@flat.com',
            'phone'     => '9876543212',
            'role'      => 2,
            'password'  => Hash::make('password'),
            'is_active' => 1,
            'status'    => 1,
        ]);
        $this->memberTwo->assignRole($memberRole);

        $this->pool = MonthlyPool::create([
            'pool_code'                => 'POL-2026-12',
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 5000,
            'total_target_amount'      => 15000,
            'opening_balance'          => 0,
            'pool_status'              => 1,
            'status'                   => 1,
            'added_by'                 => $this->admin->id,
            'updated_by'               => $this->admin->id,
        ]);

        $this->category = ExpenseCategory::create([
            'name'          => 'Dairy',
            'icon'          => '🥛',
            'color_code'    => '#0EA5E9',
            'category_type' => 1,
            'status'        => 1,
            'added_by'      => $this->admin->id,
            'updated_by'    => $this->admin->id,
        ]);

        $this->advance = CashAdvance::create([
            'advance_code'            => 'ADV-2026-12-01',
            'user_id'                 => $this->memberOne->id,
            'monthly_pool_id'         => $this->pool->id,
            'advance_amount'          => 1000,
            'purpose'                 => 'Vegetables',
            'issued_date'             => '2026-12-25',
            'settled_spend_amount'    => 0,
            'unspent_returned_amount' => 0,
            'reimbursement_due'       => 0,
            'advance_status'          => 1,
            'approved_by'             => $this->admin->id,
            'status'                  => 1,
            'added_by'                => $this->admin->id,
            'updated_by'              => $this->admin->id,
        ]);
    }

    public function test_admin_can_manage_expense_categories(): void
    {
        Sanctum::actingAs($this->admin);

        $createRes = $this->postJson('/api/expenses/categories/store', [
            'name'          => 'Vegetables',
            'icon'          => '🥬',
            'category_type' => 1,
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'Vegetables');

        $categoryId = $createRes->json('data.id');

        $this->postJson('/api/expenses/categories/store', [
            'name'          => 'vegetables',
            'category_type' => 1,
        ])->assertStatus(422);

        $this->postJson("/api/expenses/categories/update/{$categoryId}", [
            'name'          => 'Fresh Vegetables',
            'category_type' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Fresh Vegetables');

        $this->postJson("/api/expenses/categories/delete/{$categoryId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertEquals(3, ExpenseCategory::find($categoryId)->status);
    }

    public function test_equal_split_rounds_exact_paise_and_supports_desc_listing(): void
    {
        Sanctum::actingAs($this->admin);

        $first = $this->postJson('/api/expenses/store', [
            'title'           => 'Morning Milk',
            'category_id'     => $this->category->id,
            'monthly_pool_id' => $this->pool->id,
            'total_amount'    => 100.00,
            'paid_by'         => $this->admin->id,
            'expense_date'    => '2026-12-25',
            'payment_source'  => 1,
            'payment_mode'    => 2,
            'split_type'      => 1,
        ]);

        $first->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.expense_code', 'EXP-2026-12-01')
            ->assertJsonPath('data.split_count', 3);

        $splits = $first->json('data.splits');
        $splitSum = round(collect($splits)->sum('share_amount'), 2);
        $this->assertEquals(100.00, $splitSum);
        $this->assertEquals(33.34, $splits[0]['share_amount']);
        $this->assertEquals(33.33, $splits[1]['share_amount']);
        $this->assertEquals(33.33, $splits[2]['share_amount']);

        $this->postJson('/api/expenses/store', [
            'title'           => 'Evening Bread',
            'category_id'     => $this->category->id,
            'total_amount'    => 60.00,
            'paid_by'         => $this->memberOne->id,
            'expense_date'    => '2026-12-25',
            'payment_source'  => 2,
            'payment_mode'    => 1,
            'split_type'      => 1,
        ])->assertCreated()
            ->assertJsonPath('data.expense_code', 'EXP-2026-12-02');

        $list = $this->postJson('/api/expenses')
            ->assertOk()
            ->assertJsonPath('data.expenses.0.expense_code', 'EXP-2026-12-02')
            ->assertJsonPath('data.summary.total_amount', 160)
            ->assertJsonPath('data.summary.pool_spend', 100)
            ->assertJsonPath('data.summary.personal_spend', 60);

        $this->assertEquals(2, $list->json('data.pagination.total'));

        // Category linked to active expenses cannot be deleted
        $this->postJson("/api/expenses/categories/delete/{$this->category->id}")
            ->assertStatus(422);
    }

    public function test_selective_and_custom_splits_and_update_resync(): void
    {
        Sanctum::actingAs($this->admin);

        // Selective equal split between 2 members
        $createRes = $this->postJson('/api/expenses/store', [
            'title'            => 'Curd Pack',
            'category_id'      => $this->category->id,
            'total_amount'     => 100.00,
            'paid_by'          => $this->memberOne->id,
            'expense_date'     => '2026-12-25',
            'payment_source'   => 3,
            'cash_advance_id'  => $this->advance->id,
            'payment_mode'     => 1,
            'split_type'       => 2,
            'split_member_ids' => [$this->memberOne->id, $this->memberTwo->id],
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('data.split_count', 2)
            ->assertJsonPath('data.advance_code', 'ADV-2026-12-01')
            ->assertJsonPath('data.monthly_pool_id', $this->pool->id);

        $expenseId = $createRes->json('data.id');

        // Custom split mismatch rejected
        $this->postJson("/api/expenses/update/{$expenseId}", [
            'title'          => 'Curd Pack',
            'category_id'    => $this->category->id,
            'total_amount'   => 100.00,
            'paid_by'        => $this->memberOne->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 2,
            'split_type'     => 3,
            'custom_splits'  => [
                ['user_id' => $this->admin->id, 'share_amount' => 40],
                ['user_id' => $this->memberOne->id, 'share_amount' => 40],
            ],
        ])->assertStatus(422);

        // Valid custom split update reactivates / swaps splits cleanly
        $this->postJson("/api/expenses/update/{$expenseId}", [
            'title'          => 'Curd Pack Updated',
            'category_id'    => $this->category->id,
            'total_amount'   => 100.00,
            'paid_by'        => $this->memberOne->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 2,
            'split_type'     => 3,
            'custom_splits'  => [
                ['user_id' => $this->admin->id, 'share_amount' => 70],
                ['user_id' => $this->memberTwo->id, 'share_amount' => 30],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.split_count', 2)
            ->assertJsonPath('data.title', 'Curd Pack Updated');

        $this->assertEquals(
            3,
            ExpenseSplit::where('expense_id', $expenseId)
                ->where('user_id', $this->memberOne->id)
                ->value('status')
        );
    }

    public function test_receipt_upload_rejects_webp_and_cleans_up_on_delete(): void
    {
        Sanctum::actingAs($this->admin);

        $webpFile = UploadedFile::fake()->create('receipt.webp', 50, 'image/webp');
        $this->postJson('/api/expenses/store', [
            'title'          => 'Invalid WebP Bill',
            'category_id'    => $this->category->id,
            'total_amount'   => 120.00,
            'paid_by'        => $this->admin->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 2,
            'split_type'     => 1,
            'bill_image'     => $webpFile,
        ])->assertStatus(422);

        $validReceipt = UploadedFile::fake()->create('receipt.pdf', 50, 'application/pdf');
        $res = $this->postJson('/api/expenses/store', [
            'title'          => 'Valid PDF Bill',
            'category_id'    => $this->category->id,
            'total_amount'   => 250.00,
            'paid_by'        => $this->admin->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 2,
            'split_type'     => 1,
            'bill_image'     => $validReceipt,
        ]);

        $res->assertCreated()->assertJsonPath('data.is_bill_pdf', true);
        $expenseId = $res->json('data.id');
        $billName = $res->json('data.bill_image');
        $billPath = public_path('uploads/bills/' . $billName);
        $this->assertTrue(File::exists($billPath));

        $this->postJson("/api/expenses/delete/{$expenseId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertFalse(File::exists($billPath));
        $this->assertEquals(3, Expense::find($expenseId)->status);
    }

    public function test_member_can_list_but_cannot_create_expense(): void
    {
        Sanctum::actingAs($this->memberOne);

        $this->postJson('/api/expenses')->assertOk();

        $this->postJson('/api/expenses/store', [
            'title'          => 'Unauthorized Expense',
            'category_id'    => $this->category->id,
            'total_amount'   => 99.00,
            'paid_by'        => $this->memberOne->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 1,
            'split_type'     => 1,
        ])->assertStatus(403);

        $this->postJson('/api/expenses/categories/store', [
            'name'          => 'Blocked Category',
            'category_type' => 1,
        ])->assertStatus(403);

        $this->postJson("/api/expenses/categories/update/{$this->category->id}", [
            'name'          => 'Blocked Rename',
            'category_type' => 1,
        ])->assertStatus(403);

        $this->postJson("/api/expenses/categories/delete/{$this->category->id}")
            ->assertStatus(403);
    }

    public function test_odd_split_precision_for_seven_members_and_ten_rupees(): void
    {
        Sanctum::actingAs($this->admin);

        // ₹10.00 / 3 = 3.34 + 3.33 + 3.33
        $tenRes = $this->postJson('/api/expenses/store', [
            'title'          => 'Tea Cups',
            'category_id'    => $this->category->id,
            'total_amount'   => 10.00,
            'paid_by'        => $this->admin->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 1,
            'split_type'     => 1,
        ])->assertCreated();

        $tenSplits = $tenRes->json('data.splits');
        $this->assertEquals(10.00, round(collect($tenSplits)->sum('share_amount'), 2));
        $this->assertEquals(3.34, $tenSplits[0]['share_amount']);
        $this->assertEquals(3.33, $tenSplits[1]['share_amount']);
        $this->assertEquals(3.33, $tenSplits[2]['share_amount']);

        // Add 4 more members -> total 7 active members
        for ($index = 3; $index <= 6; $index++) {
            User::create([
                'name'      => "Flatmate {$index}",
                'email'     => "member{$index}@flat.com",
                'phone'     => "987654321{$index}",
                'role'      => 2,
                'password'  => Hash::make('password'),
                'is_active' => 1,
                'status'    => 1,
            ]);
        }

        // ₹100.01 / 7 = 5 * 14.29 + 2 * 14.28 = 100.01
        $sevenRes = $this->postJson('/api/expenses/store', [
            'title'          => 'Vegetable Basket 🥬',
            'category_id'    => $this->category->id,
            'total_amount'   => 100.01,
            'paid_by'        => $this->admin->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 2,
            'split_type'     => 1,
        ])->assertCreated()->assertJsonPath('data.split_count', 7);

        $sevenSplits = collect($sevenRes->json('data.splits'));
        $this->assertEquals(100.01, round($sevenSplits->sum('share_amount'), 2));
        $this->assertEquals(5, $sevenSplits->where('share_amount', 14.29)->count());
        $this->assertEquals(2, $sevenSplits->where('share_amount', 14.28)->count());
    }

    public function test_unauthenticated_not_found_overflow_and_category_reactivation(): void
    {
        $this->postJson('/api/expenses')->assertStatus(401);

        Sanctum::actingAs($this->admin);

        // Non-existent IDs return 404
        $this->postJson('/api/expenses/details/99999')->assertStatus(404);
        $this->postJson('/api/expenses/update/99999', [
            'title'          => 'Missing',
            'category_id'    => $this->category->id,
            'total_amount'   => 100,
            'paid_by'        => $this->admin->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 1,
            'split_type'     => 1,
        ])->assertStatus(404);
        $this->postJson('/api/expenses/delete/99999')->assertStatus(404);
        $this->postJson('/api/expenses/categories/update/99999', ['name' => 'Missing'])->assertStatus(404);
        $this->postJson('/api/expenses/categories/delete/99999')->assertStatus(404);

        // Boundary overflow rejected
        $this->postJson('/api/expenses/store', [
            'title'          => 'Overflow',
            'category_id'    => $this->category->id,
            'total_amount'   => 100000000.00,
            'paid_by'        => $this->admin->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 1,
            'split_type'     => 1,
        ])->assertStatus(422);

        // Soft-deleted category reactivates cleanly on re-create
        $catId = $this->postJson('/api/expenses/categories/store', [
            'name'          => 'Gas Cylinder',
            'icon'          => '🔥',
            'category_type' => 1,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/expenses/categories/delete/{$catId}")->assertOk();

        $reactivatedId = $this->postJson('/api/expenses/categories/store', [
            'name'          => 'gas cylinder',
            'icon'          => '🔥',
            'category_type' => 2,
        ])->assertCreated()->assertJsonPath('data.category_type', 2)->json('data.id');

        $this->assertEquals($catId, $reactivatedId);
    }

    public function test_receipt_replace_and_clearing_notes_and_pool_on_update(): void
    {
        Sanctum::actingAs($this->admin);

        // SVG upload rejected
        $svgFile = UploadedFile::fake()->create('receipt.svg', 20, 'image/svg+xml');
        $this->postJson('/api/expenses/store', [
            'title'          => 'SVG Bill',
            'category_id'    => $this->category->id,
            'total_amount'   => 50,
            'paid_by'        => $this->admin->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 1,
            'split_type'     => 1,
            'bill_image'     => $svgFile,
        ])->assertStatus(422);

        $firstFile = UploadedFile::fake()->create('bill-one.pdf', 30, 'application/pdf');
        $created = $this->postJson('/api/expenses/store', [
            'title'           => 'Initial Bill',
            'category_id'     => $this->category->id,
            'monthly_pool_id' => $this->pool->id,
            'total_amount'    => 150,
            'paid_by'         => $this->admin->id,
            'expense_date'    => '2026-12-25',
            'payment_source'  => 1,
            'payment_mode'    => 2,
            'split_type'      => 1,
            'notes'           => 'Original note',
            'bill_image'      => $firstFile,
        ])->assertCreated();

        $expenseId = $created->json('data.id');
        $firstBillPath = public_path('uploads/bills/' . $created->json('data.bill_image'));
        $this->assertTrue(File::exists($firstBillPath));

        // Replace receipt + clear notes & pool
        $secondFile = UploadedFile::fake()->create('bill-two.pdf', 30, 'application/pdf');
        $updated = $this->postJson("/api/expenses/update/{$expenseId}", [
            'title'           => 'Updated Bill',
            'category_id'     => $this->category->id,
            'monthly_pool_id' => '',
            'total_amount'    => 150,
            'paid_by'         => $this->admin->id,
            'expense_date'    => '2026-12-25',
            'payment_source'  => 2,
            'payment_mode'    => 2,
            'split_type'      => 1,
            'notes'           => '',
            'bill_image'      => $secondFile,
        ])->assertOk()
            ->assertJsonPath('data.notes', null)
            ->assertJsonPath('data.monthly_pool_id', null);

        $secondBillPath = public_path('uploads/bills/' . $updated->json('data.bill_image'));
        $this->assertFalse(File::exists($firstBillPath));
        $this->assertTrue(File::exists($secondBillPath));

        // Explicit remove_bill cleans up file
        $this->postJson("/api/expenses/update/{$expenseId}", [
            'title'          => 'Updated Bill',
            'category_id'    => $this->category->id,
            'total_amount'   => 150,
            'paid_by'        => $this->admin->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => 2,
            'payment_mode'   => 2,
            'split_type'     => 1,
            'remove_bill'    => '1',
        ])->assertOk()->assertJsonPath('data.bill_image', null);

        $this->assertFalse(File::exists($secondBillPath));
    }

    public function test_cash_advance_spend_auto_syncs_on_create_update_and_delete(): void
    {
        Sanctum::actingAs($this->admin);

        // First expense: 400 out of 1000 advance -> Partially Settled
        $firstExpenseId = $this->postJson('/api/expenses/store', [
            'title'           => 'Morning Veggies',
            'category_id'     => $this->category->id,
            'total_amount'    => 400.00,
            'paid_by'         => $this->memberOne->id,
            'expense_date'    => '2026-12-25',
            'payment_source'  => Expense::PAYMENT_SOURCE_CASH_ADVANCE,
            'cash_advance_id' => $this->advance->id,
            'payment_mode'    => Expense::PAYMENT_MODE_CASH,
            'split_type'      => Expense::SPLIT_TYPE_EQUAL,
        ])->assertCreated()->json('data.id');

        $this->advance->refresh();
        $this->assertEquals(400.00, (float) $this->advance->settled_spend_amount);
        $this->assertEquals(0.00, (float) $this->advance->reimbursement_due);
        $this->assertEquals(CashAdvance::ADVANCE_STATUS_PARTIALLY_SETTLED, (int) $this->advance->advance_status);

        // Second expense: 750 -> total 1150 -> Fully Settled with 150 reimbursement due
        $secondExpenseId = $this->postJson('/api/expenses/store', [
            'title'           => 'Bulk Grocery',
            'category_id'     => $this->category->id,
            'total_amount'    => 750.00,
            'paid_by'         => $this->memberOne->id,
            'expense_date'    => '2026-12-25',
            'payment_source'  => Expense::PAYMENT_SOURCE_CASH_ADVANCE,
            'cash_advance_id' => $this->advance->id,
            'payment_mode'    => Expense::PAYMENT_MODE_CASH,
            'split_type'      => Expense::SPLIT_TYPE_EQUAL,
        ])->assertCreated()->json('data.id');

        $this->advance->refresh();
        $this->assertEquals(1150.00, (float) $this->advance->settled_spend_amount);
        $this->assertEquals(150.00, (float) $this->advance->reimbursement_due);
        $this->assertEquals(CashAdvance::ADVANCE_STATUS_FULLY_SETTLED, (int) $this->advance->advance_status);

        // Deleting second expense reverts advance to 400 / Partially Settled
        $this->postJson("/api/expenses/delete/{$secondExpenseId}")->assertOk();

        $this->advance->refresh();
        $this->assertEquals(400.00, (float) $this->advance->settled_spend_amount);
        $this->assertEquals(0.00, (float) $this->advance->reimbursement_due);
        $this->assertEquals(CashAdvance::ADVANCE_STATUS_PARTIALLY_SETTLED, (int) $this->advance->advance_status);

        // Switching first expense to personal resets advance to Issued (0 spent)
        $this->postJson("/api/expenses/update/{$firstExpenseId}", [
            'title'          => 'Morning Veggies',
            'category_id'    => $this->category->id,
            'total_amount'   => 400.00,
            'paid_by'        => $this->memberOne->id,
            'expense_date'   => '2026-12-25',
            'payment_source' => Expense::PAYMENT_SOURCE_PERSONAL,
            'payment_mode'   => Expense::PAYMENT_MODE_CASH,
            'split_type'     => Expense::SPLIT_TYPE_EQUAL,
        ])->assertOk();

        $this->advance->refresh();
        $this->assertEquals(0.00, (float) $this->advance->settled_spend_amount);
        $this->assertEquals(CashAdvance::ADVANCE_STATUS_ISSUED, (int) $this->advance->advance_status);
        $this->assertNull($this->advance->settled_date);
    }
}
