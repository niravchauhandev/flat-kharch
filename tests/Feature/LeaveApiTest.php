<?php

namespace Tests\Feature;

use App\Models\Chore;
use App\Models\ChoreLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FixedBill;
use App\Models\FixedBillShare;
use App\Models\Leave;
use App\Models\MealPoll;
use App\Models\Penalty;
use App\Models\User;
use App\Services\ChoreService;
use App\Services\FixedBillService;
use App\Services\MealPollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeaveApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected array $members = [];

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'leave list',
            'leave add',
            'leave edit',
            'leave delete',
            'expense list',
            'expense add',
            'meal-poll list',
            'meal-poll add',
            'chore list',
            'chore add',
            'fixed-bill list',
            'fixed-bill add',
        ];

        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        $memberRole = Role::firstOrCreate(['name' => 'Member', 'guard_name' => 'web']);
        $memberRole->syncPermissions([
            'leave list',
            'leave add',
            'expense list',
            'expense add',
            'meal-poll list',
            'meal-poll add',
            'chore list',
            'chore add',
            'fixed-bill list',
        ]);

        $this->admin = User::factory()->create([
            'name'         => 'Admin User',
            'phone'        => '9800000001',
            'role'         => 1,
            'status'       => 1,
            'is_active'    => 1,
            'karma_points' => 100,
        ]);
        $this->admin->assignRole($adminRole);
        $this->members[] = $this->admin;

        for ($i = 2; $i <= 8; $i++) {
            $member = User::factory()->create([
                'name'         => "Student {$i}",
                'phone'        => '980000000' . $i,
                'role'         => 2,
                'status'       => 1,
                'is_active'    => 1,
                'karma_points' => 100,
            ]);
            $member->assignRole($memberRole);
            $this->members[] = $member;
        }
    }

    public function test_crud_overlap_validation_and_member_permissions(): void
    {
        $student = $this->members[1];
        $otherStudent = $this->members[2];

        Sanctum::actingAs($student);

        $createResponse = $this->postJson('/api/leaves/store', [
            'start_date'  => '2026-05-01',
            'end_date'    => '2026-05-30',
            'destination' => 'Home',
            'reason'      => 'College Vacation',
        ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.user_id', $student->id)
            ->assertJsonPath('data.total_days', 30)
            ->assertJsonPath('data.approval_status', Leave::APPROVAL_APPROVED);

        $leaveId = $createResponse->json('data.id');

        $this->postJson('/api/leaves/store', [
            'start_date' => '2026-05-15',
            'end_date'   => '2026-06-02',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        Sanctum::actingAs($otherStudent);
        $this->postJson("/api/leaves/update/{$leaveId}", [
            'start_date' => '2026-05-01',
            'end_date'   => '2026-05-20',
        ])->assertStatus(422);

        $this->postJson("/api/leaves/{$leaveId}/approve")
            ->assertStatus(403);

        Sanctum::actingAs($student);
        $this->postJson("/api/leaves/update/{$leaveId}", [
            'start_date'  => '2026-05-01',
            'end_date'    => '2026-05-20',
            'destination' => 'Home',
            'reason'      => 'Returning early',
        ])->assertStatus(200)
            ->assertJsonPath('data.total_days', 20);

        $this->postJson("/api/leaves/{$leaveId}/cancel")
            ->assertStatus(200)
            ->assertJsonPath('data.status', Leave::STATUS_CANCELLED);

        $this->postJson("/api/leaves/delete/{$leaveId}")
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }

    public function test_occupancy_calendar_shows_three_present_and_five_away(): void
    {
        $this->putFiveStudentsOnMayVacation();

        Sanctum::actingAs($this->admin);

        $response = $this->postJson('/api/leaves/calendar', ['month' => 5, 'year' => 2026]);
        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.total_members', 8);

        $dayTen = collect($response->json('data.days'))->firstWhere('day', 10);
        $this->assertNotNull($dayTen);
        $this->assertSame(3, $dayTen['present_count']);
        $this->assertSame(5, $dayTen['away_count']);
    }

    public function test_fixed_rent_stays_6000_for_all_eight_even_when_five_are_away(): void
    {
        $this->putFiveStudentsOnMayVacation();

        $fixedBillService = app(FixedBillService::class);
        $bill = $fixedBillService->createBill([
            'bill_name'      => 'Flat Rent',
            'bill_type'      => 1,
            'payment_source' => 1,
            'target_month'   => 5,
            'target_year'    => 2026,
            'total_amount'   => 48000,
            'due_date'       => '2026-05-05',
        ], null, $this->admin->id);

        $this->assertInstanceOf(FixedBill::class, $bill);
        $shares = FixedBillShare::active()->where('fixed_bill_id', $bill->id)->get();
        $this->assertCount(8, $shares);
        foreach ($shares as $share) {
            $this->assertEquals(6000.00, (float) $share->expected_amount);
        }
    }

    public function test_expenses_auto_exclude_away_members_only_for_variable_categories(): void
    {
        $this->putFiveStudentsOnMayVacation();

        $variableCategory = ExpenseCategory::create([
            'name'          => 'Milk & Vegetables',
            'category_type' => ExpenseCategory::CATEGORY_TYPE_VARIABLE,
            'status'        => ExpenseCategory::STATUS_ACTIVE,
            'added_by'      => $this->admin->id,
            'updated_by'    => $this->admin->id,
        ]);

        $fixedCategory = ExpenseCategory::create([
            'name'          => 'WiFi Broadband',
            'category_type' => ExpenseCategory::CATEGORY_TYPE_FIXED,
            'status'        => ExpenseCategory::STATUS_ACTIVE,
            'added_by'      => $this->admin->id,
            'updated_by'    => $this->admin->id,
        ]);

        Sanctum::actingAs($this->admin);

        $varResponse = $this->postJson('/api/expenses/store', [
            'title'          => 'Daily Milk & Veg',
            'category_id'    => $variableCategory->id,
            'total_amount'   => 300,
            'paid_by'        => $this->admin->id,
            'expense_date'   => '2026-05-10',
            'payment_source' => Expense::PAYMENT_SOURCE_PERSONAL,
            'payment_mode'   => Expense::PAYMENT_MODE_CASH,
            'split_type'     => Expense::SPLIT_TYPE_EQUAL,
        ]);

        $varResponse->assertStatus(201);
        $varSplits = $varResponse->json('data.splits');
        $this->assertCount(3, $varSplits);
        foreach ($varSplits as $split) {
            $this->assertEquals(100.00, (float) $split['share_amount']);
        }

        $fixedResponse = $this->postJson('/api/expenses/store', [
            'title'          => 'Monthly WiFi',
            'category_id'    => $fixedCategory->id,
            'total_amount'   => 800,
            'paid_by'        => $this->admin->id,
            'expense_date'   => '2026-05-10',
            'payment_source' => Expense::PAYMENT_SOURCE_PERSONAL,
            'payment_mode'   => Expense::PAYMENT_MODE_UPI,
            'split_type'     => Expense::SPLIT_TYPE_EQUAL,
        ]);

        $fixedResponse->assertStatus(201);
        $fixedSplits = $fixedResponse->json('data.splits');
        $this->assertCount(8, $fixedSplits);
        foreach ($fixedSplits as $split) {
            $this->assertEquals(100.00, (float) $split['share_amount']);
        }
    }

    public function test_meal_poll_marks_away_members_as_auto_out(): void
    {
        $this->putFiveStudentsOnMayVacation();

        $mealPollService = app(MealPollService::class);
        $board = $mealPollService->getLivePollBoard('2026-05-10', $this->admin->id);

        $dinner = $board['slots']['dinner'];
        $this->assertSame(8, $dinner['counts']['total_members']);
        $this->assertSame(5, $dinner['counts']['out']);
        $this->assertSame(3, $dinner['counts']['pending']);

        $lockSummary = $mealPollService->lockMealPoll('2026-05-10', MealPoll::MEAL_TYPE_DINNER, $this->admin->id);
        $this->assertSame(5, $lockSummary['out']);
        $this->assertSame(3, $lockSummary['pending']);
    }

    public function test_chore_rotation_skips_away_members_and_prevents_false_fines(): void
    {
        $this->putFiveStudentsOnMayVacation();

        $chore = Chore::create([
            'chore_name'          => 'Dishes',
            'frequency'           => Chore::FREQUENCY_DAILY,
            'default_fine_amount' => 50,
            'order_seq'           => 1,
            'status'              => Chore::STATUS_ACTIVE,
            'added_by'            => $this->admin->id,
            'updated_by'          => $this->admin->id,
        ]);

        $awayUserIds = collect(array_slice($this->members, 3, 5))->pluck('id')->all();
        $choreService = app(ChoreService::class);

        $choreService->rotateWheelForDate('2026-05-10', $this->admin->id);
        $assignedLog = ChoreLog::active()
            ->where('chore_id', $chore->id)
            ->whereDate('duty_date', '2026-05-10')
            ->first();

        $this->assertNotNull($assignedLog);
        $this->assertNotContains((int) $assignedLog->assigned_user_id, $awayUserIds);

        $awayMember = $this->members[3];
        $manualAwayLog = ChoreLog::create([
            'chore_id'         => $chore->id,
            'assigned_user_id' => $awayMember->id,
            'duty_date'        => '2026-05-11',
            'duty_status'      => ChoreLog::DUTY_STATUS_PENDING,
            'karma_awarded'    => 0,
            'status'           => ChoreLog::STATUS_ACTIVE,
            'added_by'         => $this->admin->id,
            'updated_by'       => $this->admin->id,
        ]);

        $fineResult = $choreService->enforceDailyFines('2026-05-11', $this->admin->id);
        $this->assertSame(0, $fineResult['fined_count']);
        $this->assertSame(1, $fineResult['skipped_away']);
        $this->assertEquals(0, Penalty::active()->where('chore_log_id', $manualAwayLog->id)->count());
        $this->assertSame(100, (int) $awayMember->fresh()->karma_points);
    }

    private function putFiveStudentsOnMayVacation(): void
    {
        for ($i = 3; $i <= 7; $i++) {
            Leave::create([
                'user_id'         => $this->members[$i]->id,
                'start_date'      => '2026-05-01',
                'end_date'        => '2026-05-30',
                'destination'     => 'Home',
                'reason'          => 'College Vacation',
                'approval_status' => Leave::APPROVAL_APPROVED,
                'approved_by'     => $this->admin->id,
                'approved_at'     => now(),
                'status'          => Leave::STATUS_ACTIVE,
                'added_by'        => $this->members[$i]->id,
                'updated_by'      => $this->members[$i]->id,
            ]);
        }
    }
}
