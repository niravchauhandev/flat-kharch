<?php

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\CommonFund;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseSplit;
use App\Models\FixedBill;
use App\Models\MonthlyPool;
use App\Models\MonthlyPoolContribution;
use App\Models\Penalty;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReportService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(protected MonthlyPoolService $monthlyPoolService) {}

    public function getReportData(array $filters = []): array
    {
        $period = $this->resolvePeriod($filters);
        $summary = $this->buildSummary($period);
        $categories = $this->buildCategoryBreakdown($period, $filters);
        $memberSummary = $this->buildMemberSummary($period);
        $fixedBills = $this->buildFixedBillsReport($period);
        $penalties = $this->buildPenaltiesReport($period);
        $ledgerData = $this->buildItemizedLedger($period, $filters, true);

        return [
            'period'          => $period['meta'],
            'summary'         => $summary,
            'categories'      => $categories,
            'member_summary'  => $memberSummary,
            'fixed_bills'     => $fixedBills,
            'penalties'       => $penalties,
            'ledger'          => $ledgerData['items'],
            'ledger_totals'   => $ledgerData['totals'],
            'pagination'      => $ledgerData['pagination'],
            'filter_options'  => $this->getFilterOptions(),
            'whatsapp_text'   => $this->buildWhatsappSummary($period['meta'], $summary, $fixedBills, $penalties),
        ];
    }

    public function getPdfStatementData(array $filters, User $generatedBy): array
    {
        $period = $this->resolvePeriod($filters);
        $summary = $this->buildSummary($period);
        $categories = $this->buildCategoryBreakdown($period, $filters);
        $memberSummary = $this->buildMemberSummary($period);
        $fixedBills = $this->buildFixedBillsReport($period);
        $penalties = $this->buildPenaltiesReport($period);
        $ledgerData = $this->buildItemizedLedger($period, $filters, false);

        $entryTypeLabels = [
            'all'          => 'All Entries',
            'expense'      => 'Expenses Only',
            'pool_payment' => 'Pool Payments Only',
            'cash_advance' => 'Cash Advances Only',
            'penalty'      => 'Penalties Only',
        ];

        $entryType = (string) ($filters['entry_type'] ?? 'all');
        $appliedFilters = [
            'entry_type_label' => $entryTypeLabels[$entryType] ?? 'All Entries',
            'category_name'    => '-',
            'source_label'     => '-',
            'member_name'      => '-',
            'search'           => trim((string) ($filters['search'] ?? '')) ?: '-',
        ];

        if (!empty($filters['category_id'])) {
            $category = ExpenseCategory::find((int) $filters['category_id']);
            $appliedFilters['category_name'] = $category?->name ?: '-';
        }

        if (!empty($filters['payment_source'])) {
            $appliedFilters['source_label'] = match ((int) $filters['payment_source']) {
                Expense::PAYMENT_SOURCE_MONTHLY_POOL => 'Monthly Pool',
                Expense::PAYMENT_SOURCE_PERSONAL     => 'Personal Out-of-Pocket',
                Expense::PAYMENT_SOURCE_CASH_ADVANCE => 'Cash Advance',
                default                              => '-',
            };
        }

        if (!empty($filters['paid_by'])) {
            $member = User::find((int) $filters['paid_by']);
            $appliedFilters['member_name'] = $member?->name ?: '-';
        }

        $now = Carbon::now(self::TIMEZONE);
        $fileName = sprintf(
            'Flat-Kharch-Statement-%04d-%02d.pdf',
            $period['target_year'],
            $period['target_month']
        );

        return [
            'file_name'          => $fileName,
            'project_name'       => get_project_name(),
            'generated_at_label' => date_time_formate($now) . ' IST',
            'generated_by_name'  => $generatedBy->name ?: '-',
            'period'             => $period['meta'],
            'applied_filters'    => $appliedFilters,
            'summary'            => $summary,
            'categories'         => $categories,
            'member_summary'     => $memberSummary,
            'fixed_bills'        => $fixedBills,
            'penalties'          => $penalties,
            'ledger'             => $ledgerData['items'],
            'ledger_totals'      => $ledgerData['totals'],
        ];
    }

    public function getFilterOptions(): array
    {
        $pools = MonthlyPool::where('status', '!=', 3)
            ->orderByDesc('target_year')
            ->orderByDesc('target_month')
            ->orderByDesc('id')
            ->get()
            ->map(fn(MonthlyPool $pool) => [
                'id'           => $pool->id,
                'target_month' => (int) $pool->target_month,
                'target_year'  => (int) $pool->target_year,
                'label'        => "{$pool->month_name} {$pool->target_year} ({$pool->pool_code})",
            ])
            ->values()
            ->all();

        $categories = ExpenseCategory::active()
            ->orderBy('name')
            ->get(['id', 'name', 'category_type'])
            ->map(fn(ExpenseCategory $category) => [
                'id'            => $category->id,
                'name'          => $category->name ?: '-',
                'category_type' => (int) $category->category_type,
            ])
            ->values()
            ->all();

        $members = User::notDeleted()
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'status'])
            ->map(fn(User $member) => [
                'id'     => $member->id,
                'name'   => $member->name ?: '-',
                'role'   => (int) $member->role,
                'status' => (int) $member->status,
            ])
            ->values()
            ->all();

        $years = collect([Carbon::now(self::TIMEZONE)->year])
            ->merge(collect($pools)->pluck('target_year'))
            ->merge(
                Expense::active()
                    ->select('expense_date')
                    ->get()
                    ->map(fn(Expense $expense) => $expense->expense_date?->year)
                    ->filter()
            )
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $monthsConfig = config('constants.MONTHS', []);
        $months = collect($monthsConfig)
            ->map(fn(string $label, int $value) => [
                'value' => $value,
                'label' => $label,
            ])
            ->values()
            ->all();

        return [
            'pools'      => $pools,
            'categories' => $categories,
            'members'    => $members,
            'months'     => $months,
            'years'      => $years,
        ];
    }

    protected function resolvePeriod(array $filters): array
    {
        $now = Carbon::now(self::TIMEZONE);
        $pool = null;

        if (!empty($filters['monthly_pool_id'])) {
            $pool = MonthlyPool::where('status', '!=', 3)->find((int) $filters['monthly_pool_id']);
        }

        $targetMonth = !empty($filters['month']) ? (int) $filters['month'] : null;
        $targetYear = !empty($filters['year']) ? (int) $filters['year'] : null;

        if ($pool && !$targetMonth && !$targetYear) {
            $targetMonth = (int) $pool->target_month;
            $targetYear = (int) $pool->target_year;
        }

        if (!$pool && ($targetMonth && $targetYear)) {
            $pool = MonthlyPool::where('status', '!=', 3)
                ->where('target_month', $targetMonth)
                ->where('target_year', $targetYear)
                ->latest('id')
                ->first();
        }

        if (!$pool && !$targetMonth && !$targetYear) {
            $pool = MonthlyPool::where('status', 1)
                ->where('pool_status', 1)
                ->latest('id')
                ->first()
                ?? MonthlyPool::where('status', '!=', 3)->latest('id')->first();

            if ($pool) {
                $targetMonth = (int) $pool->target_month;
                $targetYear = (int) $pool->target_year;
            }
        }

        $targetMonth = $targetMonth && $targetMonth >= 1 && $targetMonth <= 12
            ? $targetMonth
            : (int) $now->month;
        $targetYear = $targetYear && $targetYear >= 2000 && $targetYear <= 2100
            ? $targetYear
            : (int) $now->year;

        $monthName = config("constants.MONTHS.{$targetMonth}", Carbon::create($targetYear, $targetMonth, 1)->format('F'));
        $label = "{$monthName} {$targetYear}";

        return [
            'pool'         => $pool,
            'target_month' => $targetMonth,
            'target_year'  => $targetYear,
            'meta'         => [
                'monthly_pool_id'   => $pool?->id,
                'pool_code'         => $pool?->pool_code ?: '-',
                'pool_status_label' => $pool ? ((int) $pool->pool_status === 1 ? 'Ongoing' : 'Closed') : '-',
                'target_month'      => $targetMonth,
                'target_year'       => $targetYear,
                'period_label'      => $label,
            ],
        ];
    }

    protected function buildSummary(array $period): array
    {
        $pool = $period['pool'];
        $month = $period['target_month'];
        $year = $period['target_year'];

        $poolFinancial = $pool
            ? $this->monthlyPoolService->getPoolFinancialSummary($pool)
            : [
                'opening_balance'       => 0.00,
                'total_collected'       => 0.00,
                'direct_pool_spend'     => 0.00,
                'cash_advance_issued'   => 0.00,
                'cash_advance_returned' => 0.00,
                'cash_advance_spend'    => 0.00,
                'reimbursement_due'     => 0.00,
                'net_advance_outflow'   => 0.00,
                'total_pool_outflow'    => 0.00,
                'closing_balance'       => 0.00,
                'rollover_amount'       => 0.00,
            ];

        $totalTarget = $pool ? round((float) $pool->total_target_amount, 2) : 0.00;
        $totalInflow = round((float) $poolFinancial['opening_balance'] + (float) $poolFinancial['total_collected'], 2);
        $remainingTarget = round(max(0.00, $totalTarget - (float) $poolFinancial['total_collected']), 2);
        $burnRate = $totalInflow > 0
            ? round(min(100.0, max(0.0, ((float) $poolFinancial['total_pool_outflow'] / $totalInflow) * 100)), 1)
            : 0.0;

        $expenses = Expense::active()
            ->whereMonth('expense_date', $month)
            ->whereYear('expense_date', $year)
            ->get(['total_amount', 'payment_source']);

        $totalExpenses = 0.00;
        $poolSpend = 0.00;
        $personalSpend = 0.00;
        $advanceSpend = 0.00;

        foreach ($expenses as $expense) {
            $amount = (float) $expense->total_amount;
            $totalExpenses += $amount;

            match ((int) $expense->payment_source) {
                Expense::PAYMENT_SOURCE_MONTHLY_POOL => $poolSpend += $amount,
                Expense::PAYMENT_SOURCE_PERSONAL     => $personalSpend += $amount,
                Expense::PAYMENT_SOURCE_CASH_ADVANCE => $advanceSpend += $amount,
                default                              => null,
            };
        }

        $fixedBillsQuery = FixedBill::active()
            ->where('target_month', $month)
            ->where('target_year', $year);

        $fixedBillsTotal = round((float) (clone $fixedBillsQuery)->sum('total_amount'), 2);
        $fixedBillsPaid = round((float) (clone $fixedBillsQuery)->where('bill_status', FixedBill::BILL_STATUS_PAID)->sum('total_amount'), 2);
        $fixedBillsDue = round(max(0.00, $fixedBillsTotal - $fixedBillsPaid), 2);

        $penaltiesQuery = Penalty::active()
            ->whereMonth('fine_date', $month)
            ->whereYear('fine_date', $year);

        $finesTotal = round((float) (clone $penaltiesQuery)->sum('amount'), 2);
        $finesUnpaid = round((float) (clone $penaltiesQuery)->where('penalty_status', Penalty::PENALTY_STATUS_UNPAID)->sum('amount'), 2);
        $finesSettled = round((float) (clone $penaltiesQuery)->where('penalty_status', Penalty::PENALTY_STATUS_SETTLED)->sum('amount'), 2);

        $commonFundInflow = round((float) CommonFund::active()
            ->whereMonth('transaction_date', $month)
            ->whereYear('transaction_date', $year)
            ->where('transaction_type', CommonFund::TYPE_PENALTY_INFLOW)
            ->sum('amount'), 2);

        $commonFundSpend = round((float) CommonFund::active()
            ->whereMonth('transaction_date', $month)
            ->whereYear('transaction_date', $year)
            ->whereIn('transaction_type', [CommonFund::TYPE_PARTY_SPEND, CommonFund::TYPE_DEEP_CLEANING])
            ->sum('amount'), 2);

        return [
            'has_pool'               => $pool !== null,
            'opening_balance'        => (float) $poolFinancial['opening_balance'],
            'total_target'           => $totalTarget,
            'total_collected'        => (float) $poolFinancial['total_collected'],
            'remaining_target'       => $remainingTarget,
            'total_inflow'           => $totalInflow,
            'direct_pool_spend'      => (float) $poolFinancial['direct_pool_spend'],
            'cash_advance_issued'    => (float) $poolFinancial['cash_advance_issued'],
            'cash_advance_returned'  => (float) $poolFinancial['cash_advance_returned'],
            'cash_advance_spend'     => (float) $poolFinancial['cash_advance_spend'],
            'net_advance_outflow'    => (float) $poolFinancial['net_advance_outflow'],
            'total_pool_outflow'     => (float) $poolFinancial['total_pool_outflow'],
            'closing_balance'        => (float) $poolFinancial['closing_balance'],
            'reimbursement_due'      => (float) $poolFinancial['reimbursement_due'],
            'burn_rate_percentage'   => $burnRate,
            'expense_count'          => $expenses->count(),
            'total_expenses'         => round($totalExpenses, 2),
            'expense_pool_spend'     => round($poolSpend, 2),
            'expense_personal_spend' => round($personalSpend, 2),
            'expense_advance_spend'  => round($advanceSpend, 2),
            'fixed_bills_total'      => $fixedBillsTotal,
            'fixed_bills_paid'       => $fixedBillsPaid,
            'fixed_bills_due'        => $fixedBillsDue,
            'fines_total'            => $finesTotal,
            'fines_unpaid'           => $finesUnpaid,
            'fines_settled'          => $finesSettled,
            'common_fund_inflow'     => $commonFundInflow,
            'common_fund_spend'      => $commonFundSpend,
            'common_fund_net'        => round($commonFundInflow - $commonFundSpend, 2),
        ];
    }

    protected function buildCategoryBreakdown(array $period, array $filters): array
    {
        $query = Expense::active()
            ->with('category:id,name,color_code,category_type')
            ->whereMonth('expense_date', $period['target_month'])
            ->whereYear('expense_date', $period['target_year']);

        if (!empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (!empty($filters['payment_source'])) {
            $query->where('payment_source', (int) $filters['payment_source']);
        }

        if (!empty($filters['paid_by'])) {
            $query->where('paid_by', (int) $filters['paid_by']);
        }

        $expenses = $query->get(['id', 'category_id', 'total_amount']);
        $grandTotal = (float) $expenses->sum('total_amount');

        return $expenses
            ->groupBy('category_id')
            ->map(function (Collection $group, $categoryId) use ($grandTotal) {
                $firstExpense = $group->first();
                $category = $firstExpense?->category;
                $amount = round((float) $group->sum('total_amount'), 2);
                $percentage = $grandTotal > 0 ? round(($amount / $grandTotal) * 100, 1) : 0.0;

                return [
                    'category_id'         => (int) $categoryId,
                    'category_name'       => $category?->name ?: '-',
                    'category_type_label' => $category?->category_type_label ?: '-',
                    'color_code'          => $category?->color_code ?: '#0284C7',
                    'entry_count'         => $group->count(),
                    'total_amount'        => $amount,
                    'percentage'          => $percentage,
                ];
            })
            ->sortByDesc('total_amount')
            ->values()
            ->all();
    }

    protected function buildMemberSummary(array $period): array
    {
        $pool = $period['pool'];
        $month = $period['target_month'];
        $year = $period['target_year'];

        $contributions = $pool
            ? MonthlyPoolContribution::where('monthly_pool_id', $pool->id)
            ->where('status', 1)
            ->get()
            ->keyBy('user_id')
            : collect();

        $personalExpenses = Expense::active()
            ->whereMonth('expense_date', $month)
            ->whereYear('expense_date', $year)
            ->where('payment_source', Expense::PAYMENT_SOURCE_PERSONAL)
            ->get(['paid_by', 'total_amount'])
            ->groupBy('paid_by');

        $expenseShares = ExpenseSplit::active()
            ->whereHas('expense', function ($expenseQuery) use ($month, $year) {
                $expenseQuery->active()
                    ->whereMonth('expense_date', $month)
                    ->whereYear('expense_date', $year);
            })
            ->get(['user_id', 'share_amount'])
            ->groupBy('user_id');

        $advancesQuery = CashAdvance::where('status', CashAdvance::STATUS_ACTIVE);
        if ($pool) {
            $advancesQuery->where('monthly_pool_id', $pool->id);
        } else {
            $advancesQuery->whereMonth('issued_date', $month)->whereYear('issued_date', $year);
        }
        $advances = $advancesQuery->get()->groupBy('user_id');

        $penalties = Penalty::active()
            ->whereMonth('fine_date', $month)
            ->whereYear('fine_date', $year)
            ->get()
            ->groupBy('user_id');

        $involvedUserIds = collect()
            ->merge(User::active()->pluck('id'))
            ->merge($contributions->keys())
            ->merge($personalExpenses->keys())
            ->merge($expenseShares->keys())
            ->merge($advances->keys())
            ->merge($penalties->keys())
            ->filter()
            ->unique()
            ->values();

        if ($involvedUserIds->isEmpty()) {
            return [];
        }

        return User::whereIn('id', $involvedUserIds)
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'phone'])
            ->map(function (User $member) use ($contributions, $personalExpenses, $expenseShares, $advances, $penalties) {
                $contribution = $contributions->get($member->id);
                $poolExpected = $contribution ? round((float) $contribution->expected_amount, 2) : 0.00;
                $poolPaid = $contribution ? round((float) $contribution->paid_amount, 2) : 0.00;
                $poolPending = round(max(0.00, $poolExpected - $poolPaid), 2);
                $poolStatusLabel = $contribution ? $contribution->payment_status_name : '-';

                $personalPaid = round((float) ($personalExpenses->get($member->id)?->sum('total_amount') ?? 0), 2);
                $shareAmount = round((float) ($expenseShares->get($member->id)?->sum('share_amount') ?? 0), 2);

                $memberAdvances = $advances->get($member->id, collect());
                $advanceIssued = round((float) $memberAdvances->sum('advance_amount'), 2);
                $advanceSpend = round((float) $memberAdvances->sum('settled_spend_amount'), 2);
                $advanceReturned = round((float) $memberAdvances->sum('unspent_returned_amount'), 2);
                $reimbursementDue = round((float) $memberAdvances->sum('reimbursement_due'), 2);

                $memberPenalties = $penalties->get($member->id, collect());
                $finesUnpaid = round((float) $memberPenalties->where('penalty_status', Penalty::PENALTY_STATUS_UNPAID)->sum('amount'), 2);
                $finesSettled = round((float) $memberPenalties->where('penalty_status', Penalty::PENALTY_STATUS_SETTLED)->sum('amount'), 2);

                $netPosition = round(($personalPaid + $reimbursementDue) - ($poolPending + $finesUnpaid), 2);

                return [
                    'user_id'           => $member->id,
                    'member_name'       => $member->name ?: '-',
                    'role_label'        => (int) $member->role === 1 ? 'Admin' : 'Member',
                    'phone'             => $member->phone ?: '-',
                    'pool_expected'     => $poolExpected,
                    'pool_paid'         => $poolPaid,
                    'pool_pending'      => $poolPending,
                    'pool_status_label' => $poolStatusLabel,
                    'personal_paid'     => $personalPaid,
                    'expense_share'     => $shareAmount,
                    'advance_issued'    => $advanceIssued,
                    'advance_spend'     => $advanceSpend,
                    'advance_returned'  => $advanceReturned,
                    'reimbursement_due' => $reimbursementDue,
                    'fines_unpaid'      => $finesUnpaid,
                    'fines_settled'     => $finesSettled,
                    'net_position'      => $netPosition,
                ];
            })
            ->values()
            ->all();
    }

    protected function buildFixedBillsReport(array $period): array
    {
        return FixedBill::active()
            ->with('payer:id,name')
            ->where('target_month', $period['target_month'])
            ->where('target_year', $period['target_year'])
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn(FixedBill $bill) => [
                'id'                   => $bill->id,
                'bill_code'            => $bill->bill_code ?: '-',
                'bill_name'            => $bill->bill_name ?: '-',
                'bill_type_label'      => $bill->bill_type_label,
                'payment_source_label' => $bill->payment_source_label,
                'bill_status'          => (int) $bill->bill_status,
                'bill_status_label'    => $bill->bill_status_label,
                'total_amount'         => round((float) $bill->total_amount, 2),
                'per_head_share'       => round((float) $bill->per_head_share, 2),
                'member_count'         => (int) $bill->member_count,
                'units_consumed'       => $bill->units_consumed !== null ? round((float) $bill->units_consumed, 2) : null,
                'due_date'             => date_formate($bill->due_date),
                'paid_by_name'         => $bill->payer?->name ?: '-',
            ])
            ->values()
            ->all();
    }

    protected function buildPenaltiesReport(array $period): array
    {
        return Penalty::active()
            ->with(['user:id,name', 'choreLog.chore:id,chore_name'])
            ->whereMonth('fine_date', $period['target_month'])
            ->whereYear('fine_date', $period['target_year'])
            ->orderByDesc('fine_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn(Penalty $penalty) => [
                'id'                   => $penalty->id,
                'member_name'          => $penalty->user?->name ?: '-',
                'chore_name'           => $penalty->choreLog?->chore?->chore_name ?: '-',
                'reason'               => $penalty->reason ?: '-',
                'amount'               => round((float) $penalty->amount, 2),
                'fine_date'            => date_formate($penalty->fine_date),
                'penalty_status'       => (int) $penalty->penalty_status,
                'penalty_status_label' => $penalty->penalty_status_label,
            ])
            ->values()
            ->all();
    }

    protected function buildItemizedLedger(array $period, array $filters, bool $paginate): array
    {
        $pool = $period['pool'];
        $month = $period['target_month'];
        $year = $period['target_year'];

        $entryType = (string) ($filters['entry_type'] ?? 'all');
        $categoryId = !empty($filters['category_id']) ? (int) $filters['category_id'] : 0;
        $paymentSource = !empty($filters['payment_source']) ? (int) $filters['payment_source'] : 0;
        $paidBy = !empty($filters['paid_by']) ? (int) $filters['paid_by'] : 0;
        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));
        $requestedPage = max(1, (int) ($filters['page'] ?? 1));

        $expenseOnlyFilter = $categoryId > 0 || $paymentSource > 0;
        $entries = collect();

        if ($entryType === 'all' || $entryType === 'expense') {
            $expenseQuery = Expense::active()
                ->with(['category:id,name', 'payer:id,name'])
                ->withCount(['splits as active_splits_count' => fn($query) => $query->active()])
                ->whereMonth('expense_date', $month)
                ->whereYear('expense_date', $year);

            if ($categoryId > 0) {
                $expenseQuery->where('category_id', $categoryId);
            }
            if ($paymentSource > 0) {
                $expenseQuery->where('payment_source', $paymentSource);
            }
            if ($paidBy > 0) {
                $expenseQuery->where('paid_by', $paidBy);
            }

            foreach ($expenseQuery->get() as $expense) {
                $sortDate = $expense->expense_date?->format('Y-m-d') ?? '0000-00-00';
                $formattedDate = date_formate($expense->expense_date);
                $entries->push([
                    'key'                  => "expense-{$expense->id}",
                    'id'                   => $expense->id,
                    'entry_type'           => 'expense',
                    'entry_type_label'     => 'Expense',
                    'code'                 => $expense->expense_code ?: '-',
                    'date'                 => $formattedDate,
                    'title'                => $expense->title ?: '-',
                    'category_name'        => $expense->category?->name ?: '-',
                    'member_name'          => $expense->payer?->name ?: '-',
                    'payment_source_label' => $expense->payment_source_label,
                    'payment_mode_label'   => $expense->payment_mode_label,
                    'amount'               => round((float) $expense->total_amount, 2),
                    'split_count'          => (int) $expense->active_splits_count,
                    'receipt_url'          => $expense->bill_image_url,
                    'notes'                => $expense->notes ?: '-',
                    'search_text'          => strtolower(implode(' ', [$expense->title, $expense->expense_code, $expense->category?->name, $expense->payer?->name, 'Expense', $expense->payment_source_label, $expense->notes, $sortDate, $formattedDate])),
                    'sort_key'             => "{$sortDate}-" . str_pad((string) ($expense->created_at?->timestamp ?? 0), 12, '0', STR_PAD_LEFT) . '-' . str_pad((string) $expense->id, 8, '0', STR_PAD_LEFT),
                ]);
            }
        }

        if (!$expenseOnlyFilter && ($entryType === 'all' || $entryType === 'pool_payment') && $pool) {
            $contributionsQuery = MonthlyPoolContribution::with('user:id,name')
                ->where('monthly_pool_id', $pool->id)
                ->where('status', 1)
                ->where('paid_amount', '>', 0);

            if ($paidBy > 0) {
                $contributionsQuery->where('user_id', $paidBy);
            }

            foreach ($contributionsQuery->get() as $contribution) {
                $dateObject = $contribution->payment_date ?? $contribution->updated_at;
                $sortDate = $dateObject?->format('Y-m-d') ?? '0000-00-00';
                $formattedDate = date_formate($dateObject);
                $title = "Pool Contribution ({$contribution->payment_status_name})";
                $notes = $contribution->transaction_reference ?: ($contribution->notes ?: '-');
                $entries->push([
                    'key'                  => "pool-{$contribution->id}",
                    'id'                   => $contribution->id,
                    'entry_type'           => 'pool_payment',
                    'entry_type_label'     => 'Pool Payment',
                    'code'                 => $pool->pool_code ?: '-',
                    'date'                 => $formattedDate,
                    'title'                => $title,
                    'category_name'        => 'Monthly Pool',
                    'member_name'          => $contribution->user?->name ?: '-',
                    'payment_source_label' => 'Member Contribution',
                    'payment_mode_label'   => $contribution->payment_mode_name,
                    'amount'               => round((float) $contribution->paid_amount, 2),
                    'split_count'          => 1,
                    'receipt_url'          => '',
                    'notes'                => $notes,
                    'search_text'          => strtolower(implode(' ', [$title, $pool->pool_code, 'Monthly Pool', $contribution->user?->name, 'Pool Payment', 'Member Contribution', $notes, $sortDate, $formattedDate])),
                    'sort_key'             => "{$sortDate}-" . str_pad((string) ($contribution->updated_at?->timestamp ?? 0), 12, '0', STR_PAD_LEFT) . '-' . str_pad((string) $contribution->id, 8, '0', STR_PAD_LEFT),
                ]);
            }
        }

        if (!$expenseOnlyFilter && ($entryType === 'all' || $entryType === 'cash_advance')) {
            $advanceQuery = CashAdvance::with('user:id,name')
                ->where('status', CashAdvance::STATUS_ACTIVE);

            if ($pool) {
                $advanceQuery->where('monthly_pool_id', $pool->id);
            } else {
                $advanceQuery->whereMonth('issued_date', $month)->whereYear('issued_date', $year);
            }

            if ($paidBy > 0) {
                $advanceQuery->where('user_id', $paidBy);
            }

            foreach ($advanceQuery->get() as $advance) {
                $sortDate = $advance->issued_date?->format('Y-m-d') ?? '0000-00-00';
                $formattedDate = date_formate($advance->issued_date);
                $entries->push([
                    'key'                  => "advance-{$advance->id}",
                    'id'                   => $advance->id,
                    'entry_type'           => 'cash_advance',
                    'entry_type_label'     => 'Cash Advance',
                    'code'                 => $advance->advance_code ?: '-',
                    'date'                 => $formattedDate,
                    'title'                => $advance->purpose ?: '-',
                    'category_name'        => 'Petty Cash Drawer',
                    'member_name'          => $advance->user?->name ?: '-',
                    'payment_source_label' => $advance->advance_status_label,
                    'payment_mode_label'   => 'Cash',
                    'amount'               => round((float) $advance->advance_amount, 2),
                    'split_count'          => 1,
                    'receipt_url'          => '',
                    'notes'                => $advance->notes ?: '-',
                    'search_text'          => strtolower(implode(' ', [$advance->purpose, $advance->advance_code, 'Petty Cash Drawer', $advance->user?->name, 'Cash Advance', $advance->advance_status_label, $advance->notes, $sortDate, $formattedDate])),
                    'sort_key'             => "{$sortDate}-" . str_pad((string) ($advance->created_at?->timestamp ?? 0), 12, '0', STR_PAD_LEFT) . '-' . str_pad((string) $advance->id, 8, '0', STR_PAD_LEFT),
                ]);
            }
        }

        if (!$expenseOnlyFilter && ($entryType === 'all' || $entryType === 'penalty')) {
            $penaltyQuery = Penalty::active()
                ->with(['user:id,name', 'choreLog.chore:id,chore_name'])
                ->whereMonth('fine_date', $month)
                ->whereYear('fine_date', $year);

            if ($paidBy > 0) {
                $penaltyQuery->where('user_id', $paidBy);
            }

            foreach ($penaltyQuery->get() as $penalty) {
                $sortDate = $penalty->fine_date?->format('Y-m-d') ?? '0000-00-00';
                $formattedDate = date_formate($penalty->fine_date);
                $choreName = $penalty->choreLog?->chore?->chore_name;
                $title = $choreName ? "{$choreName} - {$penalty->reason}" : ($penalty->reason ?: '-');
                $code = 'FIN-' . str_pad((string) $penalty->id, 3, '0', STR_PAD_LEFT);
                $entries->push([
                    'key'                  => "penalty-{$penalty->id}",
                    'id'                   => $penalty->id,
                    'entry_type'           => 'penalty',
                    'entry_type_label'     => 'Penalty',
                    'code'                 => $code,
                    'date'                 => $formattedDate,
                    'title'                => $title,
                    'category_name'        => 'Chore Penalty',
                    'member_name'          => $penalty->user?->name ?: '-',
                    'payment_source_label' => $penalty->penalty_status_label,
                    'payment_mode_label'   => '-',
                    'amount'               => round((float) $penalty->amount, 2),
                    'split_count'          => 1,
                    'receipt_url'          => '',
                    'notes'                => '-',
                    'search_text'          => strtolower(implode(' ', [$title, $code, 'Chore Penalty', $penalty->user?->name, 'Penalty', $penalty->penalty_status_label, $sortDate, $formattedDate])),
                    'sort_key'             => "{$sortDate}-" . str_pad((string) ($penalty->created_at?->timestamp ?? 0), 12, '0', STR_PAD_LEFT) . '-' . str_pad((string) $penalty->id, 8, '0', STR_PAD_LEFT),
                ]);
            }
        }

        if ($search !== '') {
            $entries = $entries->filter(fn(array $entry) => str_contains($entry['search_text'], $search));
        }

        $sorted = $entries->sortByDesc('sort_key')->values();

        $totals = [
            'entry_count'    => $sorted->count(),
            'expense_total'  => round((float) $sorted->where('entry_type', 'expense')->sum('amount'), 2),
            'pool_total'     => round((float) $sorted->where('entry_type', 'pool_payment')->sum('amount'), 2),
            'advance_total'  => round((float) $sorted->where('entry_type', 'cash_advance')->sum('amount'), 2),
            'penalty_total'  => round((float) $sorted->where('entry_type', 'penalty')->sum('amount'), 2),
        ];

        $total = $sorted->count();
        if (!$paginate) {
            return [
                'items'      => $sorted->map(function (array $entry) {
                    unset($entry['sort_key'], $entry['search_text']);
                    return $entry;
                })->values()->all(),
                'totals'     => $totals,
                'pagination' => [
                    'current_page' => 1,
                    'last_page'    => 1,
                    'per_page'     => max(1, $total),
                    'total'        => $total,
                    'from'         => $total > 0 ? 1 : 0,
                    'to'           => $total,
                ],
            ];
        }

        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min($requestedPage, $lastPage);
        $offset = ($currentPage - 1) * $perPage;

        $items = $sorted
            ->slice($offset, $perPage)
            ->map(function (array $entry) {
                unset($entry['sort_key'], $entry['search_text']);
                return $entry;
            })
            ->values()
            ->all();

        return [
            'items'      => $items,
            'totals'     => $totals,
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

    protected function buildWhatsappSummary(array $periodMeta, array $summary, array $fixedBills, array $penalties): string
    {
        $poolText = $periodMeta['pool_code'] !== '-'
            ? "{$periodMeta['period_label']} ({$periodMeta['pool_code']})"
            : $periodMeta['period_label'];

        $lines = [
            "Flat-Kharch Financial Statement - {$poolText}",
            'Opening Balance: Rs ' . ind_money_format($summary['opening_balance']),
            'Pool Collected: Rs ' . ind_money_format($summary['total_collected']) . ' / Rs ' . ind_money_format($summary['total_target']),
            'Total Pool Outflow: Rs ' . ind_money_format($summary['total_pool_outflow']),
            'Closing Balance: Rs ' . ind_money_format($summary['closing_balance']),
            'Total Month Expenses: Rs ' . ind_money_format($summary['total_expenses']) . " ({$summary['expense_count']} entries)",
        ];

        if (count($fixedBills) > 0) {
            $lines[] = 'Fixed Bills: Rs ' . ind_money_format($summary['fixed_bills_total'])
                . ' (Due: Rs ' . ind_money_format($summary['fixed_bills_due']) . ')';
        }

        if (count($penalties) > 0) {
            $lines[] = 'Penalties: Rs ' . ind_money_format($summary['fines_total'])
                . ' (Unpaid: Rs ' . ind_money_format($summary['fines_unpaid']) . ')';
        }

        return implode("\n", $lines);
    }
}
