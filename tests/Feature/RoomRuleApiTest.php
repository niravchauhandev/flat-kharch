<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\RoomRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoomRuleApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $member;
    protected User $otherMember;

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'room-rule list',
            'room-rule add',
            'room-rule edit',
            'room-rule delete',
        ];

        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions(['room-rule list', 'room-rule add']);

        $this->admin = User::factory()->create([
            'name'      => 'Admin User',
            'phone'     => '9900001001',
            'role'      => 1,
            'status'    => 1,
            'is_active' => 1,
        ]);
        $this->admin->assignRole($adminRole);

        $this->member = User::factory()->create([
            'name'      => 'Member Two',
            'phone'     => '9900001002',
            'role'      => 2,
            'status'    => 1,
            'is_active' => 1,
        ]);
        $this->member->assignRole($memberRole);

        $this->otherMember = User::factory()->create([
            'name'      => 'Member Three',
            'phone'     => '9900001003',
            'role'      => 2,
            'status'    => 1,
            'is_active' => 1,
        ]);
        $this->otherMember->assignRole($memberRole);
    }

    public function test_admin_can_add_edit_and_delete_room_rule_directly(): void
    {
        Sanctum::actingAs($this->admin);

        $createResponse = $this->postJson('/api/room-rules/store', [
            'title'         => 'Morning Tea Duty',
            'description'   => '1st fetches milk, 2nd makes tea, 3rd sweeps and mops.',
            'display_order' => 1,
        ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.approval_status', RoomRule::APPROVAL_ACCEPTED)
            ->assertJsonPath('data.approval_status_label', 'Accepted');

        $ruleId = $createResponse->json('data.id');

        $this->assertDatabaseHas('app_notifications', [
            'user_id'           => $this->member->id,
            'notification_type' => AppNotification::TYPE_ROOM_RULE,
            'reference_id'      => $ruleId,
        ]);

        $updateResponse = $this->postJson("/api/room-rules/update/{$ruleId}", [
            'title'         => 'Morning Tea & Cleaning',
            'description'   => '1st milk, 2nd tea, 3rd floor cleaning.',
            'display_order' => 2,
        ]);

        $updateResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.title', 'Morning Tea & Cleaning')
            ->assertJsonPath('data.display_order', 2);

        $deleteResponse = $this->postJson("/api/room-rules/delete/{$ruleId}");
        $deleteResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('room_rules', [
            'id'     => $ruleId,
            'status' => RoomRule::STATUS_DELETED,
        ]);
    }

    public function test_member_suggestion_stays_pending_and_admin_can_accept(): void
    {
        Sanctum::actingAs($this->member);

        $suggestResponse = $this->postJson('/api/room-rules/store', [
            'title'       => 'Kitchen Gas Knob',
            'description' => 'Always turn off gas regulator after dinner.',
        ]);

        $suggestResponse->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.approval_status', RoomRule::APPROVAL_PENDING)
            ->assertJsonPath('data.approval_status_label', 'Pending');

        $ruleId = $suggestResponse->json('data.id');

        $this->assertDatabaseHas('app_notifications', [
            'user_id'           => $this->admin->id,
            'notification_type' => AppNotification::TYPE_ROOM_RULE,
            'reference_id'      => $ruleId,
        ]);

        // Member cannot edit, accept, or reject.
        $this->postJson("/api/room-rules/update/{$ruleId}", [
            'title'       => 'Updated',
            'description' => 'Updated text',
        ])->assertStatus(403);

        $this->postJson("/api/room-rules/{$ruleId}/accept")->assertStatus(403);
        $this->postJson("/api/room-rules/{$ruleId}/reject")->assertStatus(403);

        // Other member cannot see someone else's pending suggestion.
        Sanctum::actingAs($this->otherMember);
        $this->postJson('/api/room-rules', ['approval_status' => RoomRule::APPROVAL_PENDING])
            ->assertOk()
            ->assertJsonCount(0, 'data.rules');

        // Admin reviews and accepts.
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/room-rules', ['approval_status' => RoomRule::APPROVAL_PENDING])
            ->assertOk()
            ->assertJsonCount(1, 'data.rules');

        $this->postJson("/api/room-rules/{$ruleId}/accept")
            ->assertOk()
            ->assertJsonPath('data.approval_status', RoomRule::APPROVAL_ACCEPTED);

        // All members now see the accepted rule.
        Sanctum::actingAs($this->otherMember);
        $this->postJson('/api/room-rules', ['approval_status' => RoomRule::APPROVAL_ACCEPTED])
            ->assertOk()
            ->assertJsonCount(1, 'data.rules')
            ->assertJsonPath('data.rules.0.title', 'Kitchen Gas Knob');

        $this->assertDatabaseHas('app_notifications', [
            'user_id'           => $this->member->id,
            'notification_type' => AppNotification::TYPE_ROOM_RULE,
            'title'             => 'Room rule accepted',
            'reference_id'      => $ruleId,
        ]);
    }

    public function test_admin_can_reject_member_suggestion_with_reason(): void
    {
        Sanctum::actingAs($this->member);
        $suggestResponse = $this->postJson('/api/room-rules/store', [
            'title'       => 'No Lights After 10 PM',
            'description' => 'Switch off all room lights by 10 PM sharp.',
        ]);
        $ruleId = $suggestResponse->json('data.id');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/room-rules/{$ruleId}/reject", [
            'rejection_reason' => 'Too early for working flatmates.',
        ])->assertOk()
            ->assertJsonPath('data.approval_status', RoomRule::APPROVAL_REJECTED)
            ->assertJsonPath('data.rejection_reason', 'Too early for working flatmates.');

        // Rejected rule is not in active accepted list.
        $this->postJson('/api/room-rules', ['approval_status' => RoomRule::APPROVAL_ACCEPTED])
            ->assertOk()
            ->assertJsonCount(0, 'data.rules');

        // Suggesting member sees rejected rule with reason.
        Sanctum::actingAs($this->member);
        $this->postJson('/api/room-rules', ['approval_status' => RoomRule::APPROVAL_REJECTED])
            ->assertOk()
            ->assertJsonCount(1, 'data.rules')
            ->assertJsonPath('data.rules.0.rejection_reason', 'Too early for working flatmates.');

        // Other member does not see rejected suggestion.
        Sanctum::actingAs($this->otherMember);
        $this->postJson('/api/room-rules', ['approval_status' => RoomRule::APPROVAL_REJECTED])
            ->assertOk()
            ->assertJsonCount(0, 'data.rules');
    }

    public function test_member_can_delete_only_own_pending_suggestion(): void
    {
        Sanctum::actingAs($this->admin);
        $approvedId = $this->postJson('/api/room-rules/store', [
            'title'       => 'Keep Main Door Locked',
            'description' => 'Lock door at night.',
        ])->json('data.id');

        Sanctum::actingAs($this->member);
        $pendingId = $this->postJson('/api/room-rules/store', [
            'title'       => 'Balcony Shoes Rule',
            'description' => 'Keep footwear on rack.',
        ])->json('data.id');

        $this->postJson("/api/room-rules/delete/{$approvedId}")->assertStatus(403);
        $this->postJson("/api/room-rules/delete/{$pendingId}")->assertOk();

        $this->assertDatabaseHas('room_rules', [
            'id'     => $pendingId,
            'status' => RoomRule::STATUS_DELETED,
        ]);
    }

    public function test_listing_supports_search_and_pagination(): void
    {
        Sanctum::actingAs($this->admin);

        for ($i = 1; $i <= 3; $i++) {
            $this->postJson('/api/room-rules/store', [
                'title'       => "Rule Item {$i}",
                'description' => $i === 2 ? 'Special morning tea schedule' : "Routine detail {$i}",
            ])->assertStatus(201);
        }

        $this->postJson('/api/room-rules', ['approval_status' => 2, 'per_page' => 2, 'page' => 1])
            ->assertOk()
            ->assertJsonCount(2, 'data.rules')
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.rules.0.title', 'Rule Item 3');

        $this->postJson('/api/room-rules', ['approval_status' => 2, 'search' => 'morning tea'])
            ->assertOk()
            ->assertJsonCount(1, 'data.rules')
            ->assertJsonPath('data.rules.0.title', 'Rule Item 2');
    }
}
