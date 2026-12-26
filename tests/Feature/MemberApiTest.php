<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MemberApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'user list', 'user add', 'user edit', 'user delete', 'user status',
        ];
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);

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
            'name'      => 'Rahul Patel',
            'email'     => 'rahul@flat.com',
            'phone'     => '9876543211',
            'role'      => 2,
            'password'  => Hash::make('password'),
            'is_active' => 1,
            'status'    => 1,
        ]);
        $this->member->assignRole($memberRole);
    }

    public function test_admin_can_list_and_search_members(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/members', ['search' => 'Rahul'])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Rahul Patel');
    }

    public function test_admin_can_create_update_toggle_and_delete_member(): void
    {
        Sanctum::actingAs($this->admin);

        // Create
        $createRes = $this->postJson('/api/members/store', [
            'name'     => 'Amit Shah',
            'email'    => 'amit@flat.com',
            'phone'    => '9876543212',
            'role'     => 2,
            'password' => 'secret123',
            'status'   => 1,
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.email', 'amit@flat.com');

        $newId = $createRes->json('data.id');
        $this->assertTrue(User::find($newId)->hasRole('Member'));

        // Show
        $this->postJson("/api/members/details/{$newId}")
            ->assertOk()
            ->assertJsonPath('data.phone', '9876543212');

        // Update
        $this->postJson("/api/members/update/{$newId}", [
            'name'   => 'Amit Kumar',
            'email'  => 'amit@flat.com',
            'phone'  => '9876543212',
            'role'   => 1,
            'status' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Amit Kumar')
            ->assertJsonPath('data.is_admin', true);

        $this->assertTrue(User::find($newId)->hasRole('Admin'));

        // Toggle status
        $this->postJson("/api/members/{$newId}/toggle-status")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.member_status', 2);

        $this->assertDatabaseHas('users', ['id' => $newId, 'status' => 2, 'is_active' => 2]);

        // Delete (soft delete status = 3)
        $this->postJson("/api/members/delete/{$newId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('users', ['id' => $newId, 'status' => 3]);
    }

    public function test_admin_cannot_demote_deactivate_or_delete_self(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/members/update/{$this->admin->id}", [
            'name'   => 'Admin User',
            'email'  => 'admin@flat.com',
            'phone'  => '9876543210',
            'role'   => 2,
            'status' => 1,
        ])->assertStatus(422);

        $this->postJson("/api/members/{$this->admin->id}/toggle-status")
            ->assertStatus(422);

        $this->postJson("/api/members/delete/{$this->admin->id}")
            ->assertStatus(422);
    }

    public function test_member_without_permissions_cannot_manage_members(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/members/store', [
            'name'     => 'Unauthorized',
            'email'    => 'unauth@flat.com',
            'phone'    => '9876543299',
            'role'     => 2,
            'password' => 'secret123',
            'status'   => 1,
        ])->assertStatus(403);

        $this->postJson("/api/members/delete/{$this->admin->id}")
            ->assertStatus(403);

        $this->postJson("/api/members/{$this->admin->id}/toggle-status")
            ->assertStatus(403);
    }
}
