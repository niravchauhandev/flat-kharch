<?php

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\MonthlyPool;
use App\Models\MonthlyPoolContribution;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Throwable;

class MonthlyPoolService
{
    public function getPaginatedPools(array $filters = []): array
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));
        $search = trim((string) ($filters['search'] ?? ''));

        $query = MonthlyPool::with('contributions')->where('status', '!=', 3);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('pool_code', 'like', "%{$search}%")
                    ->orWhere('target_year', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $activePool = MonthlyPool::where('pool_status', 1)
            ->where('status', 1)
            ->latest('id')
            ->first();

        $activePoolDetails = $activePool ? $this->getPoolDetails($activePool->id) : null;

        return [
            'paginator'           => $paginator,
            'active_pool_details' => $activePoolDetails,
        ];
    }

    public function generatePoolCode(int $year, int $month): string
    {
        $monthPadded = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $baseCode = "POL-{$year}-{$monthPadded}";

        $existingCount = MonthlyPool::where('pool_code', 'like', "{$baseCode}%")->count();
        if ($existingCount === 0) {
            return $baseCode;
        }

        $sequence = str_pad((string) ($existingCount + 1), 2, '0', STR_PAD_LEFT);
        return "{$baseCode}-{$sequence}";
    }

    public function storeMonthlyPool(array $data, int $userId): MonthlyPool
    {
        $targetMonth = (int) ($data['target_month'] ?? Carbon::now()->month);
        $targetYear = (int) ($data['target_year'] ?? Carbon::now()->year);
        $targetAmountPerMember = (float) ($data['target_amount_per_member'] ?? 0.00);
        $openingBalance = (float) ($data['opening_balance'] ?? 0.00);
        $notes = !empty($data['notes']) ? trim($data['notes']) : null;

        if ($targetAmountPerMember <= 0) {
            throw new Exception('Target contribution amount per flatmate must be greater than zero.');
        }

        // Prevent duplicate ongoing pool for the same month and year
        $existingPool = MonthlyPool::where('target_month', $targetMonth)
            ->where('target_year', $targetYear)
            ->where('status', '!=', 3)
            ->first();

        if ($existingPool) {
            $monthName = config("constants.MONTHS.{$targetMonth}") ?? '-';
            throw new Exception("A monthly pool cycle for {$monthName} {$targetYear} already exists ({$existingPool->pool_code}).");
        }

        DB::beginTransaction();
        try {
            // Retrieve all currently active flatmates
            $activeMembers = User::where('status', 1)
                ->where('is_active', 1)
                ->orderBy('name', 'asc')
                ->get();

            if ($activeMembers->isEmpty()) {
                throw new Exception('No active flatmates found to assign pool contributions.');
            }

            $totalTargetAmount = (float) ($activeMembers->count() * $targetAmountPerMember);
            $poolCode = $this->generatePoolCode($targetYear, $targetMonth);

            $pool = MonthlyPool::create([
                'pool_code'                => $poolCode,
                'target_month'             => $targetMonth,
                'target_year'              => $targetYear,
                'target_amount_per_member' => $targetAmountPerMember,
                'total_target_amount'      => $totalTargetAmount,
                'opening_balance'          => $openingBalance,
                'notes'                    => $notes,
                'pool_status'              => 1, // Ongoing
                'status'                   => 1, // Active
                'added_by'                 => $userId,
                'updated_by'               => $userId,
            ]);

            // Assign individual contribution ledger rows for each roommate
            foreach ($activeMembers as $member) {
                MonthlyPoolContribution::create([
                    'monthly_pool_id'       => $pool->id,
                    'user_id'               => $member->id,
                    'expected_amount'       => $targetAmountPerMember,
                    'paid_amount'           => 0.00,
                    'payment_status'        => 2, // Pending
                    'payment_mode'          => null,
                    'transaction_reference' => null,
                    'payment_date'          => null,
                    'notes'                 => null,
                    'status'                => 1, // Active
                    'added_by'              => $userId,
                    'updated_by'            => $userId,
                ]);
            }

            DB::commit();
            return $pool;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function updateMonthlyPool(int $poolId, array $data, int $userId): MonthlyPool
    {
        DB::beginTransaction();
        try {
            $pool = MonthlyPool::where('status', '!=', 3)->findOrFail($poolId);

            $targetAmountPerMember = isset($data['target_amount_per_member'])
                ? (float) $data['target_amount_per_member']
                : (float) $pool->target_amount_per_member;

            $openingBalance = isset($data['opening_balance'])
                ? (float) $data['opening_balance']
                : (float) $pool->opening_balance;

            $notes = isset($data['notes']) ? trim($data['notes']) : $pool->notes;
            $poolStatus = isset($data['pool_status']) ? (int) $data['pool_status'] : $pool->pool_status;

            // If per-member target changed, recalculate expected amount for pending/unpaid members
            if ($targetAmountPerMember > 0 && $targetAmountPerMember !== (float) $pool->target_amount_per_member) {
                $contributions = MonthlyPoolContribution::where('monthly_pool_id', $pool->id)
                    ->where('status', 1)
                    ->get();

                foreach ($contributions as $contribution) {
                    $contribution->expected_amount = $targetAmountPerMember;
                    if ((float) $contribution->paid_amount >= $targetAmountPerMember) {
                        $contribution->payment_status = 1; // Paid
                    } elseif ((float) $contribution->paid_amount > 0) {
                        $contribution->payment_status = 3; // Partial
                    } else {
                        $contribution->payment_status = 2; // Pending
                    }
                    $contribution->updated_by = $userId;
                    $contribution->save();
                }

                $activeMembersCount = $contributions->count();
                $pool->total_target_amount = (float) ($activeMembersCount * $targetAmountPerMember);
            }

            $pool->target_amount_per_member = $targetAmountPerMember;
            $pool->opening_balance = $openingBalance;
            $pool->notes = $notes;
            $pool->pool_status = $poolStatus;
            $pool->updated_by = $userId;
            $pool->save();

            DB::commit();
            return $pool;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function recordContributionPayment(int $contributionId, array $data, int $userId): MonthlyPoolContribution
    {
        DB::beginTransaction();
        try {
            $contribution = MonthlyPoolContribution::with(['monthlyPool', 'user'])
                ->where('status', '!=', 3)
                ->findOrFail($contributionId);

            $paidAmount = isset($data['paid_amount']) ? (float) $data['paid_amount'] : 0.00;
            $paymentMode = isset($data['payment_mode']) ? (int) $data['payment_mode'] : 1; // 1: Cash, 2: UPI
            $transactionReference = !empty($data['transaction_reference']) ? trim($data['transaction_reference']) : null;
            $paymentDate = !empty($data['payment_date']) ? Carbon::parse($data['payment_date'])->toDateString() : Carbon::now()->toDateString();
            $notes = !empty($data['notes']) ? trim($data['notes']) : null;

            if ($paidAmount < 0) {
                throw new Exception('Paid amount cannot be negative.');
            }

            // Determine payment status
            $expectedAmount = (float) $contribution->expected_amount;
            if ($paidAmount >= $expectedAmount && $expectedAmount > 0) {
                $paymentStatus = 1; // Paid
            } elseif ($paidAmount > 0) {
                $paymentStatus = 3; // Partial
            } else {
                $paymentStatus = 2; // Pending
            }

            $contribution->update([
                'paid_amount'           => $paidAmount,
                'payment_status'        => $paymentStatus,
                'payment_mode'          => $paymentMode,
                'transaction_reference' => $transactionReference,
                'payment_date'          => $paymentDate,
                'notes'                 => $notes,
                'updated_by'            => $userId,
            ]);

            DB::commit();
            return $contribution;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function getPoolDetails(int $poolId): array
    {
        $pool = MonthlyPool::with([
            'contributions' => function ($q) {
                $q->where('status', 1)->with('user');
            },
            'creator',
            'updater'
        ])
            ->where('status', '!=', 3)
            ->findOrFail($poolId);

        $totalMembers = $pool->contributions->count();
        $totalCollected = (float) $pool->contributions->sum('paid_amount');
        $totalTarget = (float) $pool->total_target_amount;
        $remainingTarget = max(0.00, $totalTarget - $totalCollected);

        $paidCount = $pool->contributions->where('payment_status', 1)->count();
        $pendingCount = $pool->contributions->where('payment_status', 2)->count();
        $partialCount = $pool->contributions->where('payment_status', 3)->count();

        $percentage = $totalTarget > 0 ? (int) round(($totalCollected / $totalTarget) * 100) : 0;
        $financialSummary = $this->getPoolFinancialSummary($pool);

        return [
            'pool'              => $pool,
            'contributions'     => $pool->contributions,
            'total_members'     => $totalMembers,
            'total_target'      => $totalTarget,
            'total_collected'   => $totalCollected,
            'remaining_target'  => $remainingTarget,
            'paid_count'        => $paidCount,
            'pending_count'     => $pendingCount,
            'partial_count'     => $partialCount,
            'percentage'        => min(100, max(0, $percentage)),
            'financial_summary' => $financialSummary,
        ];
    }

    public function getPoolFinancialSummary(MonthlyPool $pool): array
    {
        $openingBalance = round((float) $pool->opening_balance, 2);
        $totalCollected = round((float) $pool->contributions()->where('status', 1)->sum('paid_amount'), 2);

        $directPoolSpend = round((float) Expense::where('monthly_pool_id', $pool->id)
            ->where('payment_source', Expense::PAYMENT_SOURCE_MONTHLY_POOL)
            ->where('status', Expense::STATUS_ACTIVE)
            ->sum('total_amount'), 2);

        $advancesQuery = CashAdvance::where('monthly_pool_id', $pool->id)
            ->where('status', CashAdvance::STATUS_ACTIVE);

        $cashAdvanceIssued = round((float) (clone $advancesQuery)->sum('advance_amount'), 2);
        $cashAdvanceReturned = round((float) (clone $advancesQuery)->sum('unspent_returned_amount'), 2);
        $cashAdvanceSpend = round((float) (clone $advancesQuery)->sum('settled_spend_amount'), 2);
        $reimbursementDue = round((float) (clone $advancesQuery)->sum('reimbursement_due'), 2);

        $netAdvanceOutflow = round(max(0.00, $cashAdvanceIssued - $cashAdvanceReturned), 2);
        $totalPoolOutflow = round($directPoolSpend + $netAdvanceOutflow, 2);
        $closingBalance = round($openingBalance + $totalCollected - $totalPoolOutflow, 2);
        $rolloverAmount = max(0.00, $closingBalance);

        return [
            'opening_balance'       => $openingBalance,
            'total_collected'       => $totalCollected,
            'direct_pool_spend'     => $directPoolSpend,
            'cash_advance_issued'   => $cashAdvanceIssued,
            'cash_advance_returned' => $cashAdvanceReturned,
            'cash_advance_spend'    => $cashAdvanceSpend,
            'reimbursement_due'     => $reimbursementDue,
            'net_advance_outflow'   => $netAdvanceOutflow,
            'total_pool_outflow'    => $totalPoolOutflow,
            'closing_balance'       => $closingBalance,
            'rollover_amount'       => $rolloverAmount,
        ];
    }

    public function closeMonthlyPool(int $poolId, array $data, int $actorUserId): array
    {
        $createNextPool = filter_var($data['create_next_pool'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $nextTargetAmount = isset($data['next_target_amount_per_member']) && (float) $data['next_target_amount_per_member'] > 0
            ? round((float) $data['next_target_amount_per_member'], 2)
            : null;
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
            ? trim((string) $data['notes'])
            : null;

        DB::beginTransaction();
        try {
            $pool = MonthlyPool::where('status', 1)->findOrFail($poolId);

            if ((int) $pool->pool_status === 2) {
                throw new Exception("Monthly pool cycle {$pool->pool_code} is already closed.");
            }

            $financialSummary = $this->getPoolFinancialSummary($pool);
            $rolloverAmount = $financialSummary['rollover_amount'];

            $pool->update([
                'pool_status' => 2,
                'notes'       => $notes ?? $pool->notes,
                'updated_by'  => $actorUserId,
            ]);

            $nextMonth = (int) $pool->target_month === 12 ? 1 : (int) $pool->target_month + 1;
            $nextYear = (int) $pool->target_month === 12 ? (int) $pool->target_year + 1 : (int) $pool->target_year;

            $nextPool = MonthlyPool::where('target_month', $nextMonth)
                ->where('target_year', $nextYear)
                ->where('status', '!=', 3)
                ->first();

            $rolloverAction = 'none';

            if ($nextPool) {
                $nextPool->update([
                    'opening_balance' => $rolloverAmount,
                    'updated_by'      => $actorUserId,
                ]);
                $rolloverAction = 'updated_existing';
            } elseif ($createNextPool) {
                $activeMembers = User::where('status', 1)
                    ->where('is_active', 1)
                    ->orderBy('name', 'asc')
                    ->get();

                if ($activeMembers->isEmpty()) {
                    throw new Exception('No active flatmates found to initialize the next monthly pool.');
                }

                $targetPerMember = $nextTargetAmount ?? (float) $pool->target_amount_per_member;
                if ($targetPerMember <= 0) {
                    throw new Exception('Target contribution amount per flatmate must be greater than zero.');
                }

                $nextPoolCode = $this->generatePoolCode($nextYear, $nextMonth);
                $nextPool = MonthlyPool::create([
                    'pool_code'                => $nextPoolCode,
                    'target_month'             => $nextMonth,
                    'target_year'              => $nextYear,
                    'target_amount_per_member' => $targetPerMember,
                    'total_target_amount'      => round($activeMembers->count() * $targetPerMember, 2),
                    'opening_balance'          => $rolloverAmount,
                    'notes'                    => "Opening rollover carried forward from {$pool->pool_code}.",
                    'pool_status'              => 1,
                    'status'                   => 1,
                    'added_by'                 => $actorUserId,
                    'updated_by'               => $actorUserId,
                ]);

                foreach ($activeMembers as $member) {
                    MonthlyPoolContribution::create([
                        'monthly_pool_id'       => $nextPool->id,
                        'user_id'               => $member->id,
                        'expected_amount'       => $targetPerMember,
                        'paid_amount'           => 0.00,
                        'payment_status'        => 2,
                        'payment_mode'          => null,
                        'transaction_reference' => null,
                        'payment_date'          => null,
                        'notes'                 => null,
                        'status'                => 1,
                        'added_by'              => $actorUserId,
                        'updated_by'            => $actorUserId,
                    ]);
                }

                $rolloverAction = 'created_next';
            }

            DB::commit();

            return [
                'closed_pool'       => $pool->fresh('contributions'),
                'next_pool'         => $nextPool?->fresh('contributions'),
                'rollover_action'   => $rolloverAction,
                'rollover_amount'   => $rolloverAmount,
                'financial_summary' => $financialSummary,
            ];
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function generateWhatsAppReminderUrl(int $contributionId): string
    {
        $contribution = MonthlyPoolContribution::with(['monthlyPool', 'user'])
            ->where('status', 1)
            ->findOrFail($contributionId);

        $user = $contribution->user;
        $pool = $contribution->monthlyPool;

        $phone = preg_replace('/[^0-9]/', '', $user->phone ?? '');
        // Prefix with India country code 91 if 10-digit number
        if (strlen($phone) === 10) {
            $phone = '91' . $phone;
        }

        $monthName = $pool->month_name;
        $year = $pool->target_year;
        $expected = number_format((float) $contribution->expected_amount, 2);
        $paid = number_format((float) $contribution->paid_amount, 2);
        $pending = number_format(max(0.00, (float) $contribution->expected_amount - (float) $contribution->paid_amount), 2);

        $message = "Hey {$user->name}! 👋\n\n"
            . "Friendly reminder regarding our flat's Monthly Pool for *{$monthName} {$year}* ({$pool->pool_code}).\n"
            . "• Share Assigned: ₹{$expected}\n"
            . "• Deposited: ₹{$paid}\n"
            . "• Pending Due: *₹{$pending}*\n\n"
            . "Please deposit your contribution via UPI / Cash into the flat pool drawer when convenient. Thank you! 🏠✨";

        return 'https://api.whatsapp.com/send?phone=' . urlencode($phone) . '&text=' . urlencode($message);
    }

    public function togglePoolStatus(int $poolId, int $newStatus, int $userId): bool
    {
        $pool = MonthlyPool::findOrFail($poolId);
        $result = $pool->update([
            'status'     => $newStatus,
            'updated_by' => $userId,
        ]);

        // If logically deleted (3), also soft delete associated contributions
        if ($result && $newStatus === 3) {
            MonthlyPoolContribution::where('monthly_pool_id', $poolId)->update([
                'status'     => 3,
                'updated_by' => $userId,
            ]);
        }

        return (bool) $result;
    }
}
