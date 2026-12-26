<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Leave;
use App\Models\TiffinOrder;
use App\Models\TiffinPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TiffinPlanApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $assignedMember;
    private User $otherMember;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2026-12-28 20:05 IST — inside planning window for Tuesday 2026-12-29 tiffin
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 20, 5, 0, 'Asia/Kolkata'));

        $permissions = [
            'meal-poll list',
            'meal-poll add',
            'meal-poll edit',
            'meal-poll delete',
        ];
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions(['meal-poll list', 'meal-poll add']);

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

        $this->assignedMember = User::create([
            'name'      => 'Assigned Member',
            'email'     => 'assigned@flat.com',
            'phone'     => '9876543211',
            'role'      => 2,
            'password'  => Hash::make('password'),
            'is_active' => 1,
            'status'    => 1,
        ]);
        $this->assignedMember->assignRole($memberRole);

        $this->otherMember = User::create([
            'name'      => 'Other Member',
            'email'     => 'other@flat.com',
            'phone'     => '9876543212',
            'role'      => 2,
            'password'  => Hash::make('password'),
            'is_active' => 1,
            'status'    => 1,
        ]);
        $this->otherMember->assignRole($memberRole);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_tiffin_plan_with_soaking_notifies_assigned_member_and_resolves_when_soaked(): void
    {
        Sanctum::actingAs($this->admin);

        // Missing soak item name fails validation
        $this->postJson('/api/tiffin-plans/store', [
            'plan_date'     => '2026-12-29',
            'menu_name'     => 'Chole Paratha',
            'ready_by_time' => '08:00',
            'needs_soaking' => TiffinPlan::NEEDS_SOAKING_YES,
        ])->assertStatus(422);

        $createRes = $this->postJson('/api/tiffin-plans/store', [
            'plan_date'             => '2026-12-29',
            'menu_name'             => 'Chole Paratha',
            'ready_by_time'         => '08:00',
            'needs_soaking'         => TiffinPlan::NEEDS_SOAKING_YES,
            'soak_item_name'        => 'Kabuli Chana',
            'soak_assigned_user_id' => $this->assignedMember->id,
        ])->assertOk()
            ->assertJsonPath('data.soak_status', TiffinPlan::SOAK_STATUS_PENDING)
            ->assertJsonPath('data.soak_assigned_user_name', 'Assigned Member');

        $planId = $createRes->json('data.id');

        // Only the assigned member receives the soak reminder
        Sanctum::actingAs($this->assignedMember);
        $notifRes = $this->postJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.notifications.0.reference_id', $planId);

        $this->assertStringContainsString('Kabuli Chana', $notifRes->json('data.notifications.0.title'));

        Sanctum::actingAs($this->otherMember);
        $this->postJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        // Urgent reminder command notifies the assigned member without duplicating standard reminder
        $this->artisan('tiffin:remind', [
            '--date'   => '2026-12-29',
            '--urgent' => true,
        ])->assertExitCode(0);

        Sanctum::actingAs($this->assignedMember);
        $this->postJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2);

        // Marking soaked resolves all unread soak reminders for this plan
        $this->postJson("/api/tiffin-plans/{$planId}/soaked")
            ->assertOk()
            ->assertJsonPath('data.soak_status', TiffinPlan::SOAK_STATUS_SOAKED)
            ->assertJsonPath('data.soaked_by_name', 'Assigned Member');

        $this->postJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_tiffin_orders_previous_night_lock_and_admin_override(): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/tiffin-plans/store', [
            'plan_date'     => '2026-12-29',
            'menu_name'     => 'Mag Roti',
            'ready_by_time' => '08:00',
            'needs_soaking' => TiffinPlan::NEEDS_SOAKING_NO,
        ])->assertOk();

        // Members opt in before 09:00 PM IST
        Sanctum::actingAs($this->assignedMember);
        $this->postJson('/api/tiffin-plans/order', [
            'plan_date'    => '2026-12-29',
            'order_status' => TiffinOrder::ORDER_STATUS_NEEDED,
        ])->assertOk();

        Sanctum::actingAs($this->otherMember);
        $this->postJson('/api/tiffin-plans/order', [
            'plan_date'    => '2026-12-29',
            'order_status' => TiffinOrder::ORDER_STATUS_NEEDED,
        ])->assertOk();

        $this->postJson('/api/tiffin-plans', ['plan_date' => '2026-12-29'])
            ->assertOk()
            ->assertJsonPath('data.board.counts.needed', 2)
            ->assertJsonPath('data.board.lock_status', TiffinPlan::LOCK_STATUS_OPEN);

        // Run 09:00 PM lock command
        $this->artisan('tiffin:lock', [
            '--date' => '2026-12-29',
        ])->assertExitCode(0);

        // Member cannot change order or plan after lock
        $this->postJson('/api/tiffin-plans/order', [
            'plan_date'    => '2026-12-29',
            'order_status' => TiffinOrder::ORDER_STATUS_SKIP,
        ])->assertStatus(422);

        $this->postJson('/api/tiffin-plans/store', [
            'plan_date'     => '2026-12-29',
            'menu_name'     => 'Blocked Edit',
            'needs_soaking' => TiffinPlan::NEEDS_SOAKING_NO,
        ])->assertStatus(422);

        // Admin can override member order after lock
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/tiffin-plans/override-order', [
            'user_id'      => $this->otherMember->id,
            'plan_date'    => '2026-12-29',
            'order_status' => TiffinOrder::ORDER_STATUS_SKIP,
            'notes'        => 'Working from home',
        ])->assertOk()
            ->assertJsonPath('data.override_flag', TiffinOrder::OVERRIDE_ADMIN);

        $this->postJson('/api/tiffin-plans', ['plan_date' => '2026-12-29'])
            ->assertOk()
            ->assertJsonPath('data.board.counts.needed', 1)
            ->assertJsonPath('data.board.counts.skip', 1);
    }

    public function test_menu_reminder_sent_when_next_day_plan_missing_and_reassign_clears_old_reminder(): void
    {
        // No plan for Tuesday 2026-12-29 -> all 3 active users get menu reminder
        $this->artisan('tiffin:remind', [
            '--date' => '2026-12-29',
        ])->assertExitCode(0);

        $this->assertEquals(
            3,
            AppNotification::where('notification_type', AppNotification::TYPE_TIFFIN_MENU_REMINDER)->count()
        );

        // Running again does not duplicate unread menu reminders
        $this->artisan('tiffin:remind', [
            '--date' => '2026-12-29',
        ])->assertExitCode(0);

        $this->assertEquals(
            3,
            AppNotification::where('notification_type', AppNotification::TYPE_TIFFIN_MENU_REMINDER)->count()
        );

        // Assign soak turn to assignedMember, then reassign to otherMember
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/tiffin-plans/store', [
            'plan_date'             => '2026-12-29',
            'menu_name'             => 'Rajma Chawal',
            'needs_soaking'         => TiffinPlan::NEEDS_SOAKING_YES,
            'soak_item_name'        => 'Rajma',
            'soak_assigned_user_id' => $this->assignedMember->id,
        ])->assertOk();

        $this->postJson('/api/tiffin-plans/store', [
            'plan_date'             => '2026-12-29',
            'menu_name'             => 'Rajma Chawal',
            'needs_soaking'         => TiffinPlan::NEEDS_SOAKING_YES,
            'soak_item_name'        => 'Rajma',
            'soak_assigned_user_id' => $this->otherMember->id,
        ])->assertOk();

        // Old member's soak reminder is resolved; new member has 1 unread soak reminder
        $this->assertEquals(
            0,
            AppNotification::active()->unread()
                ->where('user_id', $this->assignedMember->id)
                ->where('notification_type', AppNotification::TYPE_KATHOL_SOAK_REMINDER)
                ->count()
        );

        $this->assertEquals(
            1,
            AppNotification::active()->unread()
                ->where('user_id', $this->otherMember->id)
                ->where('notification_type', AppNotification::TYPE_KATHOL_SOAK_REMINDER)
                ->count()
        );

        // Mark-all-read endpoint clears user's inbox
        Sanctum::actingAs($this->otherMember);
        $this->postJson('/api/notifications/read-all')->assertOk();
        $this->postJson('/api/notifications')->assertOk()->assertJsonPath('data.unread_count', 0);
    }

    public function test_cutoff_time_enforcement_history_desc_and_soft_delete(): void
    {
        Sanctum::actingAs($this->admin);
        $planOneId = $this->postJson('/api/tiffin-plans/store', [
            'plan_date'     => '2026-12-29',
            'menu_name'     => 'Poha',
            'needs_soaking' => TiffinPlan::NEEDS_SOAKING_NO,
        ])->assertOk()->json('data.id');

        $this->postJson('/api/tiffin-plans/store', [
            'plan_date'     => '2026-12-30',
            'menu_name'     => 'Desi Chana',
            'needs_soaking' => TiffinPlan::NEEDS_SOAKING_YES,
            'soak_item_name' => 'Desi Chana',
        ])->assertOk();

        // DESC order: 2026-12-30 appears first
        $this->postJson('/api/tiffin-plans', ['plan_date' => '2026-12-29'])
            ->assertOk()
            ->assertJsonPath('data.history.0.plan_date', '2026-12-30')
            ->assertJsonPath('data.history.1.plan_date', '2026-12-29');

        // After 09:00 PM IST, member cannot save even if cron hasn't run
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 21, 5, 0, 'Asia/Kolkata'));
        Sanctum::actingAs($this->assignedMember);
        $this->postJson('/api/tiffin-plans/store', [
            'plan_date'     => '2026-12-29',
            'menu_name'     => 'Late Change',
            'needs_soaking' => TiffinPlan::NEEDS_SOAKING_NO,
        ])->assertStatus(422);

        // Member cannot delete plan
        $this->postJson("/api/tiffin-plans/delete/{$planOneId}")->assertStatus(403);

        // Admin deletes plan
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/tiffin-plans/delete/{$planOneId}")->assertOk();
        $this->assertEquals(TiffinPlan::STATUS_DELETED, TiffinPlan::find($planOneId)->status);
    }

    public function test_away_member_is_auto_skipped_on_tiffin_board_lock_and_reminders(): void
    {
        Leave::create([
            'user_id'         => $this->otherMember->id,
            'start_date'      => '2026-12-28',
            'end_date'        => '2026-12-30',
            'reason'          => 'Home trip',
            'destination'     => 'Rajkot',
            'approval_status' => Leave::APPROVAL_APPROVED,
            'approved_by'     => $this->admin->id,
            'approved_at'     => Carbon::now('Asia/Kolkata'),
            'status'          => Leave::STATUS_ACTIVE,
            'added_by'        => $this->otherMember->id,
            'updated_by'      => $this->admin->id,
        ]);

        // Menu reminder skips away member when no plan exists yet
        $this->artisan('tiffin:remind', ['--date' => '2026-12-29'])->assertExitCode(0);
        $this->assertSame(
            0,
            AppNotification::where('user_id', $this->otherMember->id)
                ->where('notification_type', AppNotification::TYPE_TIFFIN_MENU_REMINDER)
                ->count()
        );
        $this->assertSame(
            1,
            AppNotification::where('user_id', $this->assignedMember->id)
                ->where('notification_type', AppNotification::TYPE_TIFFIN_MENU_REMINDER)
                ->count()
        );

        // Save plan & verify away member appears as auto-skipped on board
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/tiffin-plans/store', [
            'plan_date'     => '2026-12-29',
            'menu_name'     => 'Poha',
            'needs_soaking' => TiffinPlan::NEEDS_SOAKING_NO,
        ])->assertOk();

        Sanctum::actingAs($this->otherMember);
        $boardRes = $this->postJson('/api/tiffin-plans', ['plan_date' => '2026-12-29'])
            ->assertOk()
            ->assertJsonPath('data.board.counts.needed', 0)
            ->assertJsonPath('data.board.counts.skip', 1)
            ->assertJsonPath('data.board.members.skip.0.user_id', $this->otherMember->id)
            ->assertJsonPath('data.board.members.skip.0.is_away', true)
            ->assertJsonPath('data.board.members.skip.0.order_status_label', 'Away (Auto-Skip)')
            ->assertJsonPath('data.board.my_order.is_away', true)
            ->assertJsonPath('data.board.my_order.order_status_label', 'Away (Auto-Skip)');

        $this->assertCount(1, $boardRes->json('data.board.members.skip'));

        // Lock command includes unvoted away member in skip count
        $this->artisan('tiffin:lock', ['--date' => '2026-12-29'])
            ->expectsOutputToContain('Skip: 1')
            ->assertExitCode(0);

        // Admin can still override away member to Tiffin Needed
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/tiffin-plans/override-order', [
            'user_id'      => $this->otherMember->id,
            'plan_date'    => '2026-12-29',
            'order_status' => TiffinOrder::ORDER_STATUS_NEEDED,
            'notes'        => 'Returning early',
        ])->assertOk();

        $this->postJson('/api/tiffin-plans', ['plan_date' => '2026-12-29'])
            ->assertOk()
            ->assertJsonPath('data.board.counts.needed', 1)
            ->assertJsonPath('data.board.counts.skip', 0)
            ->assertJsonPath('data.board.members.needed.0.user_id', $this->otherMember->id)
            ->assertJsonPath('data.board.members.needed.0.is_away', true);
    }
}
