<?php

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\InventoryItem;
use App\Models\Leave;
use App\Models\MealPoll;
use App\Models\MonthlyPool;
use App\Models\MonthlyPoolContribution;
use App\Models\Penalty;
use App\Models\TiffinPlan;
use App\Models\User;
use Carbon\Carbon;

class DashboardService
{
    private const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        protected MonthlyPoolService $monthlyPoolService,
        protected CashAdvanceService $cashAdvanceService,
        protected MealPollService $mealPollService,
        protected TiffinPlanService $tiffinPlanService,
        protected ChoreService $choreService,
        protected FixedBillService $fixedBillService,
        protected LeaveService $leaveService,
        protected GroceryService $groceryService,
        protected RoomRuleService $roomRuleService
    ) {
    }

    public function getCommandCenterData(User $authUser, array $filters = []): array
    {
        $referenceDate = $filters['date'] ?? null;
        $now = $referenceDate
            ? Carbon::parse($referenceDate, self::TIMEZONE)->setTimeFrom(Carbon::now(self::TIMEZONE))
            : Carbon::now(self::TIMEZONE);
        $today = $now->toDateString();
        $tomorrow = $now->copy()->addDay()->toDateString();
        $isAdmin = $authUser->isAdmin();

        $activeMembers = User::active()
            ->orderBy('role')
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'avatar', 'status']);

        $totalMembersCount = User::notDeleted()->count();
        $activeMembersCount = $activeMembers->count();
        $adminCount = $activeMembers->where('role', 1)->count();

        $activePool = MonthlyPool::where('status', 1)
            ->where('pool_status', 1)
            ->latest('id')
            ->first()
            ?? MonthlyPool::where('status', '!=', 3)->latest('id')->first();

        $targetMonth = $activePool ? (int) $activePool->target_month : (int) $now->month;
        $targetYear = $activePool ? (int) $activePool->target_year : (int) $now->year;

        $poolSummary = null;
        $myContribution = null;
        $poolContributions = collect();

        if ($activePool) {
            $details = $this->monthlyPoolService->getPoolDetails($activePool->id);
            $financial = $details['financial_summary'];
            $pool = $details['pool'];

            $totalInflow = round((float) $financial['opening_balance'] + (float) $financial['total_collected'], 2);
            $totalOutflow = round((float) $financial['total_pool_outflow'], 2);
            $burnRate = $totalInflow > 0
                ? round(min(100.0, max(0.0, ($totalOutflow / $totalInflow) * 100)), 1)
                : 0.0;

            $poolSummary = [
                'id'                       => $pool->id,
                'pool_code'                => $pool->pool_code,
                'month_name'               => $pool->month_name,
                'target_month'             => (int) $pool->target_month,
                'target_year'              => (int) $pool->target_year,
                'pool_status'              => (int) $pool->pool_status,
                'target_amount_per_member' => (float) $pool->target_amount_per_member,
                'opening_balance'          => (float) $financial['opening_balance'],
                'total_target'             => (float) $details['total_target'],
                'total_collected'          => (float) $financial['total_collected'],
                'remaining_target'         => (float) $details['remaining_target'],
                'percentage'               => (float) $details['percentage'],
                'direct_pool_spend'        => (float) $financial['direct_pool_spend'],
                'net_advance_outflow'      => (float) $financial['net_advance_outflow'],
                'total_inflow'             => $totalInflow,
                'total_pool_outflow'       => $totalOutflow,
                'available_balance'        => (float) $financial['closing_balance'],
                'burn_rate_percentage'     => $burnRate,
                'total_members'            => (int) $details['total_members'],
                'paid_count'               => (int) $details['paid_count'],
                'partial_count'            => (int) $details['partial_count'],
                'pending_count'            => (int) $details['pending_count'],
            ];

            $userContribution = $details['contributions']->firstWhere('user_id', $authUser->id);
            if ($userContribution) {
                $myContribution = [
                    'id'              => $userContribution->id,
                    'expected_amount' => (float) $userContribution->expected_amount,
                    'paid_amount'     => (float) $userContribution->paid_amount,
                    'pending_amount'  => round(max(0.0, (float) $userContribution->expected_amount - (float) $userContribution->paid_amount), 2),
                    'payment_status'  => (int) $userContribution->payment_status,
                    'status_label'    => $userContribution->payment_status_name,
                ];
            }

            $poolContributions = MonthlyPoolContribution::with('user')
                ->where('status', 1)
                ->where('monthly_pool_id', $activePool->id)
                ->where('paid_amount', '>', 0)
                ->orderByRaw('CASE WHEN payment_date IS NULL THEN 1 ELSE 0 END, payment_date DESC, updated_at DESC, id DESC')
                ->take(100)
                ->get();
        }

        $monthExpenses = $this->buildMonthExpensesSummary($targetMonth, $targetYear);
        $cashDrawer = $this->cashAdvanceService->getDrawerSummary($activePool?->id);
        $myStatus = $this->buildMyStatus($authUser, $myContribution, $today);
        $mealAndTiffin = $this->buildMealAndTiffin($today, $tomorrow, $now, (int) $authUser->id);
        $choresToday = $this->buildChoresToday($today, (int) $authUser->id);
        $leaveSummary = $this->leaveService->getSummary($today);
        $occupancy = $this->buildOccupancy($today, $leaveSummary);
        $alertsStrip = $this->buildAlertsStrip($authUser, $targetMonth, $targetYear, $leaveSummary, $isAdmin);
        $activityData = $this->buildRecentActivity($targetMonth, $targetYear, $poolContributions, $filters);

        $whatsappSummary = $this->buildWhatsappSummary(
            $poolSummary,
            $monthExpenses,
            $mealAndTiffin,
            $alertsStrip,
            $occupancy,
            $now
        );

        return [
            'today_date'      => $today,
            'server_time_iso' => $now->toIso8601String(),
            'stats'           => [
                'active_members' => $activeMembersCount,
                'total_members'  => $totalMembersCount,
                'admin_count'    => $adminCount,
            ],
            'members_preview' => $activeMembers->take(6)->map(fn (User $member) => [
                'id'         => $member->id,
                'name'       => $member->name ?: '-',
                'role'       => (int) $member->role,
                'avatar_url' => $member->avatar_url,
            ])->values(),
            'active_pool'           => $poolSummary,
            'my_status'             => $myStatus,
            'month_expenses'        => $monthExpenses,
            'cash_drawer'           => [
                'open_advances_count'     => (int) $cashDrawer['open_advances_count'],
                'pending_with_members'    => (float) $cashDrawer['pending_with_members'],
                'total_reimbursement_due' => (float) $cashDrawer['total_reimbursement_due'],
            ],
            'meal_and_tiffin'       => $mealAndTiffin,
            'chores_today'          => $choresToday,
            'occupancy'             => $occupancy,
            'alerts_strip'          => $alertsStrip,
            'recent_activity'       => $activityData['items'],
            'activity_pagination'   => $activityData['pagination'],
            'whatsapp_summary_text' => $whatsappSummary,
        ];
    }

    private function buildMonthExpensesSummary(int $targetMonth, int $targetYear): array
    {
        $expenses = Expense::active()
            ->whereMonth('expense_date', $targetMonth)
            ->whereYear('expense_date', $targetYear)
            ->get(['total_amount', 'payment_source']);

        $totalAmount = 0.0;
        $poolSpend = 0.0;
        $personalSpend = 0.0;
        $advanceSpend = 0.0;

        foreach ($expenses as $expense) {
            $amount = (float) $expense->total_amount;
            $totalAmount += $amount;

            match ((int) $expense->payment_source) {
                Expense::PAYMENT_SOURCE_MONTHLY_POOL => $poolSpend += $amount,
                Expense::PAYMENT_SOURCE_PERSONAL     => $personalSpend += $amount,
                Expense::PAYMENT_SOURCE_CASH_ADVANCE => $advanceSpend += $amount,
                default                              => null,
            };
        }

        return [
            'target_month'   => $targetMonth,
            'target_year'    => $targetYear,
            'expense_count'  => $expenses->count(),
            'total_amount'   => round($totalAmount, 2),
            'pool_spend'     => round($poolSpend, 2),
            'personal_spend' => round($personalSpend, 2),
            'advance_spend'  => round($advanceSpend, 2),
        ];
    }

    private function buildMyStatus(User $authUser, ?array $myContribution, string $today): array
    {
        $openAdvances = CashAdvance::where('status', CashAdvance::STATUS_ACTIVE)
            ->where('user_id', $authUser->id)
            ->get();

        $pendingAdvanceReturn = 0.0;
        $reimbursementDue = 0.0;

        foreach ($openAdvances as $advance) {
            if ((int) $advance->advance_status !== CashAdvance::ADVANCE_STATUS_FULLY_SETTLED) {
                $pendingAdvanceReturn += (float) $advance->remaining_to_account;
            }
            $reimbursementDue += (float) $advance->reimbursement_due;
        }

        $unpaidPenaltiesQuery = Penalty::active()
            ->where('user_id', $authUser->id)
            ->where('penalty_status', Penalty::PENALTY_STATUS_UNPAID);

        $unpaidFinesCount = (clone $unpaidPenaltiesQuery)->count();
        $unpaidFinesAmount = (float) (clone $unpaidPenaltiesQuery)->sum('amount');

        return [
            'pool_contribution'      => $myContribution,
            'pending_advance_return' => round($pendingAdvanceReturn, 2),
            'reimbursement_due'      => round($reimbursementDue, 2),
            'unpaid_fines_count'     => $unpaidFinesCount,
            'unpaid_fines_amount'    => round($unpaidFinesAmount, 2),
            'is_away_today'          => $this->leaveService->isUserOnLeave((int) $authUser->id, $today),
            'permissions'            => [
                'can_vote_meal'      => $authUser->can('meal-poll add'),
                'can_complete_chore' => $authUser->can('chore add'),
                'can_add_expense'    => $authUser->can('expense add'),
                'can_view_grocery'   => $authUser->can('grocery list'),
            ],
        ];
    }

    private function buildMealAndTiffin(string $today, string $tomorrow, Carbon $now, int $authUserId): array
    {
        $activeMealType = $now->hour < 14
            ? MealPoll::MEAL_TYPE_LUNCH
            : MealPoll::MEAL_TYPE_DINNER;

        $mealBoard = $this->mealPollService->getLivePollBoard($today, $authUserId);
        $lunchBoard = $mealBoard['slots']['lunch'];
        $dinnerBoard = $mealBoard['slots']['dinner'];
        $tiffinBoard = $this->tiffinPlanService->getBoard($tomorrow, $authUserId);
        $tiffinPlan = $tiffinBoard['plan'];

        $formatSlot = fn (array $board) => [
            'meal_type'         => $board['meal_type'],
            'meal_type_label'   => $board['meal_type_label'],
            'cutoff_label'      => $board['cutoff_label'],
            'cutoff_at_iso'     => $board['cutoff_at_iso'],
            'lock_status'       => $board['lock_status'],
            'lock_status_label' => $board['lock_status_label'],
            'counts'            => $board['counts'],
            'my_vote'           => $board['my_vote'],
            'eating_names'      => collect($board['members']['eating'])
                ->pluck('member_name')
                ->filter()
                ->values()
                ->all(),
        ];

        return [
            'active_meal_type' => $activeMealType,
            'lunch'            => $formatSlot($lunchBoard),
            'dinner'           => $formatSlot($dinnerBoard),
            'tiffin'           => [
                'plan_date'               => $tiffinBoard['plan_date'],
                'has_plan'                => $tiffinPlan !== null,
                'menu_name'               => $tiffinPlan['menu_name'] ?? '-',
                'ready_by_time'           => $tiffinPlan['ready_by_time'] ?? '-',
                'cutoff_label'            => $tiffinBoard['cutoff_label'],
                'lock_status'             => $tiffinBoard['lock_status'],
                'lock_status_label'       => $tiffinBoard['lock_status_label'],
                'needed_count'            => (int) $tiffinBoard['counts']['needed'],
                'skip_count'              => (int) $tiffinBoard['counts']['skip'],
                'soak_required'           => $tiffinPlan ? ((int) $tiffinPlan['needs_soaking'] === TiffinPlan::NEEDS_SOAKING_YES) : false,
                'soak_item_name'          => $tiffinPlan['soak_item_name'] ?? '-',
                'soak_status'             => $tiffinPlan ? (int) $tiffinPlan['soak_status'] : TiffinPlan::SOAK_STATUS_NOT_REQUIRED,
                'soak_status_label'       => $tiffinPlan['soak_status_label'] ?? '-',
                'soak_assigned_user_name' => $tiffinPlan['soak_assigned_user_name'] ?? '-',
                'my_order_status'         => $tiffinBoard['my_order']['order_status'] ?? null,
                'my_order_label'          => $tiffinBoard['my_order']['order_status_label'] ?? '-',
            ],
        ];
    }

    private function buildChoresToday(string $today, int $authUserId): array
    {
        $board = $this->choreService->getBoardData($today, $authUserId);
        $todayLogs = collect($board['today_logs']);
        $myDuties = $todayLogs
            ->filter(fn (array $log) => $log['is_mine'] === true)
            ->values()
            ->all();

        return [
            'duty_date'        => $board['duty_date'],
            'cutoff_iso'       => $board['cutoff_iso'],
            'is_past_cutoff'   => (bool) $board['is_past_cutoff'],
            'today_logs_count' => $todayLogs->count(),
            'pending_today'    => (int) $board['kpis']['pending_today'],
            'completed_today'  => (int) $board['kpis']['completed_today'],
            'fined_today'      => (int) $board['kpis']['fined_today'],
            'open_swaps_count' => collect($board['open_swaps'])->count(),
            'my_duties'        => $myDuties,
        ];
    }

    private function buildOccupancy(string $today, array $leaveSummary): array
    {
        $awayMembers = $this->leaveService->getAwayLeavesForDate($today)
            ->map(fn (Leave $leave) => [
                'id'       => $leave->id,
                'user_id'  => (int) $leave->user_id,
                'name'     => $leave->user?->name ?? '-',
                'end_date' => $leave->end_date?->format('Y-m-d') ?? '-',
            ])
            ->values()
            ->all();

        return [
            'total_members'  => (int) $leaveSummary['total_members'],
            'present_today'  => (int) $leaveSummary['present_today'],
            'away_today'     => (int) $leaveSummary['away_today'],
            'upcoming_count' => (int) $leaveSummary['upcoming_count'],
            'away_members'   => $awayMembers,
        ];
    }

    private function buildAlertsStrip(
        User $authUser,
        int $targetMonth,
        int $targetYear,
        array $leaveSummary,
        bool $isAdmin
    ): array {
        $grocerySummary = $this->groceryService->getSummary();
        $lowItems = InventoryItem::active()
            ->shoppingList()
            ->orderByDesc('priority')
            ->orderByDesc('stock_status')
            ->orderByDesc('id')
            ->take(5)
            ->get(['id', 'item_name', 'stock_status', 'priority'])
            ->map(fn (InventoryItem $item) => [
                'id'                 => $item->id,
                'item_name'          => $item->item_name ?: '-',
                'stock_status'       => (int) $item->stock_status,
                'stock_status_label' => $item->stock_status_label,
                'priority'           => (int) $item->priority,
            ])
            ->values()
            ->all();

        $fixedBillSummary = $this->fixedBillService->getSummary($targetMonth, $targetYear);
        $roomRuleSummary = $this->roomRuleService->getSummary($authUser);

        return [
            'grocery' => [
                'running_low_count'       => (int) $grocerySummary['running_low_count'],
                'out_of_stock_count'      => (int) $grocerySummary['out_of_stock_count'],
                'shopping_list_count'     => (int) $grocerySummary['shopping_list_count'],
                'urgent_count'            => (int) $grocerySummary['urgent_count'],
                'estimated_shopping_cost' => (float) $grocerySummary['estimated_shopping_cost'],
                'items'                   => $lowItems,
            ],
            'fixed_bills' => [
                'total_bills'   => (int) $fixedBillSummary['total_bills'],
                'total_due'     => (float) $fixedBillSummary['total_due'],
                'pending_count' => (int) $fixedBillSummary['pending_count'],
                'draft_count'   => (int) $fixedBillSummary['draft_count'],
            ],
            'pending_leaves_count'     => $isAdmin ? (int) $leaveSummary['pending_count'] : 0,
            'pending_room_rules_count' => $isAdmin ? (int) $roomRuleSummary['pending_count'] : 0,
            'accepted_room_rules'      => (int) $roomRuleSummary['accepted_count'],
        ];
    }

    private function buildRecentActivity(
        int $targetMonth,
        int $targetYear,
        $poolContributions,
        array $filters
    ): array {
        $activityType = $filters['activity_type'] ?? 'all';
        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 6)));
        $requestedPage = max(1, (int) ($filters['page'] ?? 1));

        $entries = collect();

        if ($activityType === 'all' || $activityType === 'expense') {
            $recentExpenses = Expense::active()
                ->with(['category', 'payer'])
                ->whereMonth('expense_date', $targetMonth)
                ->whereYear('expense_date', $targetYear)
                ->orderByDesc('expense_date')
                ->orderByDesc('id')
                ->take(100)
                ->get();

            foreach ($recentExpenses as $expense) {
                $payerName = $expense->payer?->name ?? '-';
                $categoryName = $expense->category?->name ?? '-';
                $date = $expense->expense_date?->format('Y-m-d') ?? '-';
                $sortTimestamp = ($expense->expense_date?->timestamp ?? 0) + (($expense->created_at?->timestamp ?? 0) % 86400);

                $entries->push([
                    'key'            => "expense-{$expense->id}",
                    'id'             => $expense->id,
                    'type'           => 'expense',
                    'title'          => $expense->title ?: '-',
                    'subtitle'       => "{$categoryName} • Paid by {$payerName}",
                    'amount'         => (float) $expense->total_amount,
                    'date'           => $date,
                    'sort_timestamp' => $sortTimestamp,
                    'badge_label'    => 'Expense',
                    'badge_tone'     => 'dmg',
                    'route'          => '/expenses',
                ]);
            }
        }

        if ($activityType === 'all' || $activityType === 'pool_payment') {
            foreach ($poolContributions as $contribution) {
                $paymentDate = $contribution->payment_date?->format('Y-m-d') ?? $contribution->updated_at?->format('Y-m-d') ?? '-';
                $sortTimestamp = ($contribution->payment_date?->timestamp ?? $contribution->updated_at?->timestamp ?? 0)
                    + (($contribution->updated_at?->timestamp ?? 0) % 86400);
                $modeLabel = $contribution->payment_mode_name;
                $tone = (int) $contribution->payment_status === 1 ? 'ok' : ((int) $contribution->payment_status === 3 ? 'warn' : 'dmg');

                $entries->push([
                    'key'            => "pool-{$contribution->id}",
                    'id'             => $contribution->id,
                    'type'           => 'pool_payment',
                    'title'          => $contribution->user?->name ?? '-',
                    'subtitle'       => "Pool Payment • {$modeLabel}",
                    'amount'         => (float) $contribution->paid_amount,
                    'date'           => $paymentDate,
                    'sort_timestamp' => $sortTimestamp,
                    'badge_label'    => $contribution->payment_status_name,
                    'badge_tone'     => $tone,
                    'route'          => '/pool',
                ]);
            }
        }

        if ($search !== '') {
            $entries = $entries->filter(function (array $entry) use ($search) {
                return str_contains(strtolower($entry['title']), $search)
                    || str_contains(strtolower($entry['subtitle']), $search)
                    || str_contains(strtolower($entry['badge_label']), $search)
                    || str_contains(strtolower($entry['date']), $search);
            });
        }

        $sorted = $entries->sortByDesc('sort_timestamp')->values();
        $total = $sorted->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min($requestedPage, $lastPage);
        $offset = ($currentPage - 1) * $perPage;

        $items = $sorted
            ->slice($offset, $perPage)
            ->map(function (array $entry) {
                unset($entry['sort_timestamp']);
                return $entry;
            })
            ->values()
            ->all();

        return [
            'items'      => $items,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page'    => $lastPage,
                'per_page'     => $perPage,
                'total'        => $total,
                'from'         => $total > 0 ? $offset + 1 : 0,
                'to'           => $total > 0 ? min($offset + $perPage, $total) : 0,
            ],
        ];
    }

    private function buildWhatsappSummary(
        ?array $poolSummary,
        array $monthExpenses,
        array $mealAndTiffin,
        array $alertsStrip,
        array $occupancy,
        Carbon $now
    ): string {
        $periodLabel = $poolSummary
            ? "{$poolSummary['month_name']} {$poolSummary['target_year']} ({$poolSummary['pool_code']})"
            : $now->format('F Y');

        $lines = ["Flat-Kharch Live Summary - {$periodLabel}"];

        if ($poolSummary) {
            $lines[] = 'Pool Balance: Rs ' . number_format($poolSummary['available_balance'], 2)
                . ' (Burn ' . $poolSummary['burn_rate_percentage'] . '%)';
            $lines[] = 'Collected: Rs ' . number_format($poolSummary['total_collected'], 2)
                . ' / Rs ' . number_format($poolSummary['total_target'], 2);
            $lines[] = 'Pending Collection: Rs ' . number_format($poolSummary['remaining_target'], 2);
        }

        $lines[] = 'Month Expenses: Rs ' . number_format($monthExpenses['total_amount'], 2)
            . " ({$monthExpenses['expense_count']} entries)";

        $activeSlot = $mealAndTiffin['active_meal_type'] === MealPoll::MEAL_TYPE_LUNCH
            ? $mealAndTiffin['lunch']
            : $mealAndTiffin['dinner'];

        $lines[] = "Today's {$activeSlot['meal_type_label']}: {$activeSlot['counts']['eating']} Eating / {$activeSlot['counts']['out']} Out";
        $lines[] = "Occupancy: {$occupancy['present_today']} Present / {$occupancy['away_today']} Away";

        if ($alertsStrip['grocery']['shopping_list_count'] > 0) {
            $lines[] = "Shopping List Alert: {$alertsStrip['grocery']['shopping_list_count']} item(s) low/out";
        }

        if ($alertsStrip['fixed_bills']['pending_count'] > 0) {
            $lines[] = 'Due Fixed Bills: Rs ' . number_format($alertsStrip['fixed_bills']['total_due'], 2)
                . " ({$alertsStrip['fixed_bills']['pending_count']} bill(s))";
        }

        return implode("\n", $lines);
    }
}
