<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $permission = Permission::firstOrCreate(['name' => 'dashboard view', 'guard_name' => 'web']);
        $role->givePermissionTo($permission);

        $this->admin = User::create([
            'name'      => 'Flat Admin',
            'email'     => 'admin@flat.com',
            'phone'     => '9876543210',
            'role'      => 1,
            'password'  => Hash::make('secret123'),
            'is_active' => 1,
            'status'    => 1,
        ]);
        $this->admin->assignRole($role);
    }

    public function test_user_can_login_with_email(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'login'    => 'admin@flat.com',
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.user.email', 'admin@flat.com')
            ->assertJsonPath('data.user.is_admin', true)
            ->assertJsonStructure([
                'data' => ['token', 'token_type', 'user' => ['id', 'name', 'email', 'phone', 'roles', 'permissions']],
            ]);
    }

    public function test_user_can_login_with_phone_number(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'login'    => '9876543210',
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.user.phone', '9876543210');
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'login'    => 'admin@flat.com',
            'password' => 'wrongpass',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('status', 'error');
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::create([
            'name'      => 'Inactive Member',
            'email'     => 'inactive@flat.com',
            'phone'     => '9999988888',
            'role'      => 2,
            'password'  => Hash::make('secret123'),
            'is_active' => 2,
            'status'    => 2,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'login'    => 'inactive@flat.com',
            'password' => 'secret123',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('status', 'error');
    }

    public function test_authenticated_user_can_fetch_profile_and_logout(): void
    {
        $token = $this->admin->createToken('test-token')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/user')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.email', 'admin@flat.com');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
