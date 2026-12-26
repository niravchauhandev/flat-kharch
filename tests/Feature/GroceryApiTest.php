<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryItem;
use App\Models\Leave;
use App\Models\MonthlyPool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GroceryApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $member;
    protected User $awayMember;
    protected ExpenseCategory $groceryCategory;
    protected MonthlyPool $pool;

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'grocery list',
            'grocery add',
            'grocery edit',
            'grocery delete',
            'expense list',
            'expense add',
            'expense edit',
            'expense delete',
        ];

        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions(['grocery list', 'grocery add', 'expense list', 'expense add']);

        $this->admin = User::factory()->create([
            'name'      => 'Admin User',
            'phone'     => '9900000001',
            'role'      => 1,
            'status'    => 1,
            'is_active' => 1,
        ]);
        $this->admin->assignRole($adminRole);

        $this->member = User::factory()->create([
            'name'      => 'Member Two',
            'phone'     => '9900000002',
            'role'      => 2,
            'status'    => 1,
            'is_active' => 1,
        ]);
        $this->member->assignRole($memberRole);

        $this->awayMember = User::factory()->create([
            'name'      => 'Member Three',
            'phone'     => '9900000003',
            'role'      => 2,
            'status'    => 1,
            'is_active' => 1,
        ]);
        $this->awayMember->assignRole($memberRole);

        $this->groceryCategory = ExpenseCategory::create([
            'name'          => 'Grocery & Provisions',
            'category_type' => ExpenseCategory::CATEGORY_TYPE_VARIABLE,
            'color_code'    => '#10B981',
            'status'        => ExpenseCategory::STATUS_ACTIVE,
            'added_by'      => $this->admin->id,
            'updated_by'    => $this->admin->id,
        ]);

        $this->pool = MonthlyPool::create([
            'pool_code'                => 'POOL-2026-12',
            'target_month'             => 12,
            'target_year'              => 2026,
            'target_amount_per_member' => 5000,
            'total_members'            => 3,
            'total_target_amount'      => 15000,
            'opening_balance'          => 0,
            'pool_status'              => 1,
            'status'                   => 1,
            'added_by'                 => $this->admin->id,
            'updated_by'               => $this->admin->id,
        ]);
    }

    public function test_admin_can_create_update_list_in_desc_order_and_soft_delete_item(): void
    {
        Sanctum::actingAs($this->admin);

        $first = $this->postJson('/api/grocery/store', [
            'item_name'          => 'Sugar',
            'category_id'        => $this->groceryCategory->id,
            'suggested_quantity' => '2 kg',
            'estimated_cost'     => 100,
            'stock_status'       => InventoryItem::STOCK_AVAILABLE,
            'priority'           => InventoryItem::PRIORITY_NORMAL,
        ])->assertCreated()->json('data');

        $second = $this->postJson('/api/grocery/store', [
            'item_name'          => 'Cooking Oil',
            'category_id'        => $this->groceryCategory->id,
            'suggested_quantity' => '5 L',
            'estimated_cost'     => 850,
            'stock_status'       => InventoryItem::STOCK_AVAILABLE,
            'priority'           => InventoryItem::PRIORITY_URGENT,
        ])->assertCreated()->json('data');

        $listResponse = $this->postJson('/api/grocery')->assertOk();
        $listIds = collect($listResponse->json('data.items'))->pluck('id')->all();
        $this->assertSame([$second['id'], $first['id']], $listIds);
        $this->assertSame(2, $listResponse->json('data.summary.total_items'));

        $this->postJson("/api/grocery/update/{$first['id']}", [
            'item_name'          => 'Organic Sugar',
            'category_id'        => $this->groceryCategory->id,
            'suggested_quantity' => '3 kg',
            'estimated_cost'     => 160,
            'stock_status'       => InventoryItem::STOCK_RUNNING_LOW,
            'priority'           => InventoryItem::PRIORITY_URGENT,
        ])->assertOk()->assertJsonPath('data.item_name', 'Organic Sugar');

        $this->postJson("/api/grocery/delete/{$second['id']}")->assertOk();
        $this->assertDatabaseHas('inventory_items', [
            'id'     => $second['id'],
            'status' => InventoryItem::STATUS_DELETED,
        ]);

        $this->postJson('/api/grocery/store', [
            'item_name' => 'organic sugar',
        ])->assertStatus(422);
    }

    public function test_flagging_running_low_notifies_other_members_and_populates_shopping_list(): void
    {
        $item = InventoryItem::create([
            'item_name'          => 'Tea Powder',
            'category_id'        => $this->groceryCategory->id,
            'suggested_quantity' => '500 g',
            'estimated_cost'     => 260,
            'stock_status'       => InventoryItem::STOCK_AVAILABLE,
            'priority'           => InventoryItem::PRIORITY_NORMAL,
            'status'             => InventoryItem::STATUS_ACTIVE,
            'added_by'           => $this->admin->id,
            'updated_by'         => $this->admin->id,
        ]);

        Sanctum::actingAs($this->member);

        $this->postJson("/api/grocery/{$item->id}/stock-status", [
            'stock_status' => InventoryItem::STOCK_RUNNING_LOW,
            'priority'     => InventoryItem::PRIORITY_URGENT,
        ])->assertOk()
            ->assertJsonPath('data.stock_status', InventoryItem::STOCK_RUNNING_LOW)
            ->assertJsonPath('data.priority', InventoryItem::PRIORITY_URGENT);

        // Other two flatmates get notified, actor does not
        $this->assertDatabaseHas('app_notifications', [
            'user_id'           => $this->admin->id,
            'notification_type' => AppNotification::TYPE_GROCERY_LOW_STOCK,
            'reference_id'      => $item->id,
            'read_status'       => AppNotification::READ_STATUS_UNREAD,
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'user_id'           => $this->awayMember->id,
            'notification_type' => AppNotification::TYPE_GROCERY_LOW_STOCK,
            'reference_id'      => $item->id,
        ]);
        $this->assertDatabaseMissing('app_notifications', [
            'user_id'           => $this->member->id,
            'notification_type' => AppNotification::TYPE_GROCERY_LOW_STOCK,
            'reference_id'      => $item->id,
        ]);

        // Shopping list filter returns item and WhatsApp URL includes item
        $shoppingList = $this->postJson('/api/grocery', ['view' => 'shopping_list'])->assertOk();
        $this->assertCount(1, $shoppingList->json('data.items'));
        $this->assertEquals(260, $shoppingList->json('data.summary.estimated_shopping_cost'));

        $whatsappListResponse = $this->postJson('/api/grocery/whatsapp-list')->assertOk();
        $this->assertStringContainsString('Tea Powder', $whatsappListResponse->json('data.message'));
        $this->assertStringContainsString('https://wa.me/?text=', $whatsappListResponse->json('data.whatsapp_url'));
    }

    public function test_bulk_mark_bought_converts_to_expense_and_respects_leave_mode_exclusion(): void
    {
        $oil = InventoryItem::create([
            'item_name'      => 'Cooking Oil',
            'category_id'    => $this->groceryCategory->id,
            'estimated_cost' => 850,
            'stock_status'   => InventoryItem::STOCK_RUNNING_LOW,
            'priority'       => InventoryItem::PRIORITY_URGENT,
            'status'         => InventoryItem::STATUS_ACTIVE,
            'added_by'       => $this->admin->id,
            'updated_by'     => $this->admin->id,
        ]);

        $salt = InventoryItem::create([
            'item_name'      => 'Salt',
            'category_id'    => $this->groceryCategory->id,
            'estimated_cost' => 50,
            'stock_status'   => InventoryItem::STOCK_OUT_OF_STOCK,
            'priority'       => InventoryItem::PRIORITY_NORMAL,
            'status'         => InventoryItem::STATUS_ACTIVE,
            'added_by'       => $this->admin->id,
            'updated_by'     => $this->admin->id,
        ]);

        Leave::create([
            'user_id'         => $this->awayMember->id,
            'start_date'      => '2026-12-20',
            'end_date'        => '2026-12-28',
            'destination'     => 'Home',
            'approval_status' => Leave::APPROVAL_APPROVED,
            'status'          => Leave::STATUS_ACTIVE,
            'added_by'        => $this->awayMember->id,
            'updated_by'      => $this->awayMember->id,
        ]);

        Sanctum::actingAs($this->member);

        $response = $this->postJson('/api/grocery/mark-bought', [
            'item_ids'           => [$oil->id, $salt->id],
            'convert_to_expense' => true,
            'title'              => 'DMart Grocery Run',
            'category_id'        => $this->groceryCategory->id,
            'total_amount'       => 900,
            'paid_by'            => $this->member->id,
            'expense_date'       => '2026-12-25',
            'payment_source'     => Expense::PAYMENT_SOURCE_MONTHLY_POOL,
            'payment_mode'       => Expense::PAYMENT_MODE_UPI,
            'monthly_pool_id'    => $this->pool->id,
            'split_type'         => Expense::SPLIT_TYPE_EQUAL,
        ])->assertOk();

        $expenseId = $response->json('data.expense.id');
        $this->assertNotNull($expenseId);

        // Both items reset to Available and linked to expense
        $this->assertDatabaseHas('inventory_items', [
            'id'              => $oil->id,
            'stock_status'    => InventoryItem::STOCK_AVAILABLE,
            'priority'        => InventoryItem::PRIORITY_NORMAL,
            'last_bought_by'  => $this->member->id,
            'last_expense_id' => $expenseId,
        ]);
        $this->assertDatabaseHas('inventory_items', [
            'id'              => $salt->id,
            'stock_status'    => InventoryItem::STOCK_AVAILABLE,
            'last_expense_id' => $expenseId,
        ]);

        // Leave member excluded from perishable grocery split (900 / 2 = 450 each)
        $this->assertDatabaseHas('expense_splits', [
            'expense_id'   => $expenseId,
            'user_id'      => $this->admin->id,
            'share_amount' => 450.00,
        ]);
        $this->assertDatabaseHas('expense_splits', [
            'expense_id'   => $expenseId,
            'user_id'      => $this->member->id,
            'share_amount' => 450.00,
        ]);
        $this->assertDatabaseMissing('expense_splits', [
            'expense_id' => $expenseId,
            'user_id'    => $this->awayMember->id,
        ]);
    }

    public function test_mark_bought_rejects_webp_receipt_and_syncs_cash_advance(): void
    {
        $item = InventoryItem::create([
            'item_name'    => 'Detergent',
            'category_id'  => $this->groceryCategory->id,
            'stock_status' => InventoryItem::STOCK_RUNNING_LOW,
            'priority'     => InventoryItem::PRIORITY_NORMAL,
            'status'       => InventoryItem::STATUS_ACTIVE,
            'added_by'     => $this->admin->id,
            'updated_by'   => $this->admin->id,
        ]);

        $advance = CashAdvance::create([
            'advance_code'            => 'ADV-2026-0001',
            'user_id'                 => $this->member->id,
            'advance_amount'          => 500,
            'purpose'                 => 'Grocery run',
            'issued_date'             => '2026-12-25',
            'source_pool_id'          => $this->pool->id,
            'settled_spend_amount'    => 0,
            'unspent_returned_amount' => 0,
            'reimbursement_due'       => 0,
            'advance_status'          => 1,
            'approved_by'             => $this->admin->id,
            'status'                  => 1,
            'added_by'                => $this->admin->id,
            'updated_by'              => $this->admin->id,
        ]);

        Sanctum::actingAs($this->member);

        // WebP rejected
        $webpFile = UploadedFile::fake()->create('receipt.webp', 100, 'image/webp');
        $this->post('/api/grocery/mark-bought', [
            'item_ids'           => [$item->id],
            'convert_to_expense' => '1',
            'category_id'        => $this->groceryCategory->id,
            'total_amount'       => 300,
            'paid_by'            => $this->member->id,
            'expense_date'       => '2026-12-25',
            'payment_source'     => Expense::PAYMENT_SOURCE_CASH_ADVANCE,
            'payment_mode'       => Expense::PAYMENT_MODE_CASH,
            'cash_advance_id'    => $advance->id,
            'split_type'         => Expense::SPLIT_TYPE_EQUAL,
            'bill_image'         => $webpFile,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Valid purchase via cash advance auto-syncs spent amount
        $this->postJson('/api/grocery/mark-bought', [
            'item_ids'           => [$item->id],
            'convert_to_expense' => true,
            'category_id'        => $this->groceryCategory->id,
            'total_amount'       => 320,
            'paid_by'            => $this->member->id,
            'expense_date'       => '2026-12-25',
            'payment_source'     => Expense::PAYMENT_SOURCE_CASH_ADVANCE,
            'payment_mode'       => Expense::PAYMENT_MODE_CASH,
            'cash_advance_id'    => $advance->id,
            'split_type'         => Expense::SPLIT_TYPE_EQUAL,
        ])->assertOk();

        $this->assertDatabaseHas('cash_advances', [
            'id'                   => $advance->id,
            'settled_spend_amount' => 320.00,
        ]);
    }

    public function test_member_permissions_and_default_staples_seeding(): void
    {
        Sanctum::actingAs($this->member);

        $item = $this->postJson('/api/grocery/store', [
            'item_name' => 'Garbage Bags',
        ])->assertCreated()->json('data');

        // Member lacks grocery edit & delete
        $this->postJson("/api/grocery/update/{$item['id']}", [
            'item_name' => 'Big Garbage Bags',
        ])->assertStatus(403);

        $this->postJson("/api/grocery/delete/{$item['id']}")->assertStatus(403);

        // Default staples skips duplicate Garbage Bags and adds the remaining 7
        $this->postJson('/api/grocery/seed-defaults')
            ->assertOk()
            ->assertJsonPath('data.created_count', 7);

        $this->postJson('/api/grocery/seed-defaults')
            ->assertOk()
            ->assertJsonPath('data.created_count', 0);
    }
}
