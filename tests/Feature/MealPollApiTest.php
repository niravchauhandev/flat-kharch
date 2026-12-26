<?php

namespace Tests\Feature;

use App\Models\MealPoll;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MealPollApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $memberOne;
    private User $memberTwo;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 25, 9, 0, 0, 'Asia/Kolkata'));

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
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->postJson('/api/meal-polls')->assertStatus(401);
        $this->postJson('/api/meal-polls/vote', [
            'meal_type'   => 1,
            'meal_status' => 1,
        ])->assertStatus(401);
    }

    public function test_members_can_vote_update_before_cutoff_and_view_headcount(): void
    {
        Sanctum::actingAs($this->memberOne);

        $this->postJson('/api/meal-polls/vote', [
            'poll_date'   => '2026-12-25',
            'meal_type'   => MealPoll::MEAL_TYPE_LUNCH,
            'meal_status' => MealPoll::MEAL_STATUS_EATING,
        ])->assertOk()->assertJsonPath('data.meal_status_label', 'Eating');

        // Member updates own vote before 10:00 AM IST
        $this->postJson('/api/meal-polls/vote', [
            'poll_date'   => '2026-12-25',
            'meal_type'   => MealPoll::MEAL_TYPE_LUNCH,
            'meal_status' => MealPoll::MEAL_STATUS_FASTING,
        ])->assertOk()->assertJsonPath('data.meal_status', MealPoll::MEAL_STATUS_FASTING);

        Sanctum::actingAs($this->memberTwo);
        $this->postJson('/api/meal-polls/vote', [
            'poll_date'   => '2026-12-25',
            'meal_type'   => MealPoll::MEAL_TYPE_LUNCH,
            'meal_status' => MealPoll::MEAL_STATUS_OUT,
        ])->assertOk();

        $boardRes = $this->postJson('/api/meal-polls', ['poll_date' => '2026-12-25'])
            ->assertOk()
            ->assertJsonPath('data.board.slots.lunch.counts.total_members', 3)
            ->assertJsonPath('data.board.slots.lunch.counts.eating', 0)
            ->assertJsonPath('data.board.slots.lunch.counts.out', 1)
            ->assertJsonPath('data.board.slots.lunch.counts.fasting', 1)
            ->assertJsonPath('data.board.slots.lunch.counts.pending', 1)
            ->assertJsonPath('data.board.slots.lunch.lock_status', MealPoll::LOCK_STATUS_OPEN)
            ->assertJsonPath('data.history.0.user_id', $this->memberTwo->id);

        $this->assertEquals(2, $boardRes->json('data.pagination.total'));

        $summaryRes = $this->postJson('/api/meal-polls/cook-summary', ['poll_date' => '2026-12-25', 'meal_type' => 1])
            ->assertOk();

        $this->assertStringContainsString('Member One', $summaryRes->json('data.message'));
        $this->assertStringContainsString('Member Two', $summaryRes->json('data.message'));
        $this->assertStringStartsWith('https://wa.me/?text=', $summaryRes->json('data.whatsapp_url'));
    }

    public function test_cutoff_blocks_member_votes_and_allows_admin_override(): void
    {
        // Move time to 10:05 AM IST (after Lunch cutoff, before Dinner cutoff)
        Carbon::setTestNow(Carbon::create(2026, 12, 25, 10, 5, 0, 'Asia/Kolkata'));

        Sanctum::actingAs($this->memberOne);

        $this->postJson('/api/meal-polls/vote', [
            'poll_date'   => '2026-12-25',
            'meal_type'   => MealPoll::MEAL_TYPE_LUNCH,
            'meal_status' => MealPoll::MEAL_STATUS_EATING,
        ])->assertStatus(422);

        // Dinner is still open until 06:00 PM IST
        $this->postJson('/api/meal-polls/vote', [
            'poll_date'   => '2026-12-25',
            'meal_type'   => MealPoll::MEAL_TYPE_DINNER,
            'meal_status' => MealPoll::MEAL_STATUS_EATING,
        ])->assertOk();

        // Member forbidden from admin actions
        $this->postJson('/api/meal-polls/override', [
            'user_id'     => $this->memberTwo->id,
            'poll_date'   => '2026-12-25',
            'meal_type'   => MealPoll::MEAL_TYPE_LUNCH,
            'meal_status' => MealPoll::MEAL_STATUS_EATING,
        ])->assertStatus(403);

        $this->postJson('/api/meal-polls/lock', [
            'poll_date' => '2026-12-25',
            'meal_type' => MealPoll::MEAL_TYPE_DINNER,
        ])->assertStatus(403);

        // Admin overrides locked lunch entry
        Sanctum::actingAs($this->admin);
        $overrideRes = $this->postJson('/api/meal-polls/override', [
            'user_id'     => $this->memberOne->id,
            'poll_date'   => '2026-12-25',
            'meal_type'   => MealPoll::MEAL_TYPE_LUNCH,
            'meal_status' => MealPoll::MEAL_STATUS_EATING,
            'notes'       => 'Called cook directly',
        ])->assertOk()
            ->assertJsonPath('data.override_flag', MealPoll::OVERRIDE_ADMIN)
            ->assertJsonPath('data.lock_status', MealPoll::LOCK_STATUS_LOCKED)
            ->assertJsonPath('data.notes', 'Called cook directly');

        $pollId = $overrideRes->json('data.id');

        // Member cannot delete
        Sanctum::actingAs($this->memberOne);
        $this->postJson("/api/meal-polls/delete/{$pollId}")->assertStatus(403);

        // Admin soft deletes
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/meal-polls/delete/{$pollId}")->assertOk();
        $this->assertEquals(MealPoll::STATUS_DELETED, MealPoll::find($pollId)->status);
        $this->postJson('/api/meal-polls/delete/99999')->assertStatus(404);
    }

    public function test_lock_command_locks_open_polls_and_validates_meal_type(): void
    {
        Sanctum::actingAs($this->memberOne);
        $this->postJson('/api/meal-polls/vote', [
            'poll_date'   => '2026-12-25',
            'meal_type'   => MealPoll::MEAL_TYPE_LUNCH,
            'meal_status' => MealPoll::MEAL_STATUS_EATING,
        ])->assertOk();

        $this->artisan('meal:lock', [
            'meal_type' => 'lunch',
            '--date'    => '2026-12-25',
        ])->assertExitCode(0);

        $poll = MealPoll::where('user_id', $this->memberOne->id)
            ->where('meal_type', MealPoll::MEAL_TYPE_LUNCH)
            ->first();

        $this->assertEquals(MealPoll::LOCK_STATUS_LOCKED, (int) $poll->lock_status);
        $this->assertNotNull($poll->locked_at);

        // Even before cutoff time, locked poll rejects member changes
        $this->postJson('/api/meal-polls/vote', [
            'poll_date'   => '2026-12-25',
            'meal_type'   => MealPoll::MEAL_TYPE_LUNCH,
            'meal_status' => MealPoll::MEAL_STATUS_OUT,
        ])->assertStatus(422);

        $this->artisan('meal:lock', [
            'meal_type' => 'breakfast',
        ])->assertExitCode(2);
    }

    public function test_history_filters_search_and_invalid_date_validation(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/meal-polls', ['poll_date' => 'not-a-date'])->assertStatus(422);

        $this->postJson('/api/meal-polls/override', [
            'user_id'     => $this->memberOne->id,
            'poll_date'   => '2026-12-24',
            'meal_type'   => MealPoll::MEAL_TYPE_DINNER,
            'meal_status' => MealPoll::MEAL_STATUS_OUT,
            'notes'       => 'Travelling home',
        ])->assertOk();

        $this->postJson('/api/meal-polls/override', [
            'user_id'     => $this->memberTwo->id,
            'poll_date'   => '2026-12-25',
            'meal_type'   => MealPoll::MEAL_TYPE_LUNCH,
            'meal_status' => MealPoll::MEAL_STATUS_EATING,
            'notes'       => 'Regular lunch',
        ])->assertOk();

        // Latest date appears first (DESC)
        $this->postJson('/api/meal-polls', ['poll_date' => '2026-12-25'])
            ->assertOk()
            ->assertJsonPath('data.history.0.poll_date', '2026-12-25')
            ->assertJsonPath('data.history.1.poll_date', '2026-12-24');

        // Filter by meal_status + search
        $filtered = $this->postJson('/api/meal-polls', ['meal_status' => 2, 'search' => 'Travelling'])
            ->assertOk();

        $this->assertEquals(1, $filtered->json('data.pagination.total'));
        $this->assertEquals('Member One', $filtered->json('data.history.0.member_name'));
    }
}
