<?php

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\MonthlyPool;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class CashAdvanceService
{
    public function getPaginatedAdvances(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));
        $search = trim((string) ($filters['search'] ?? ''));
        $advanceStatus = (int) ($filters['advance_status'] ?? 0);
        $monthlyPoolId = (int) ($filters['monthly_pool_id'] ?? 0);

        $query = CashAdvance::with(['user', 'monthlyPool', 'approver'])
            ->where('status', '!=', CashAdvance::STATUS_DELETED);

        if ($advanceStatus >= CashAdvance::ADVANCE_STATUS_ISSUED && $advanceStatus <= CashAdvance::ADVANCE_STATUS_FULLY_SETTLED) {
            $query->where('advance_status', $advanceStatus);
        }

        if ($monthlyPoolId > 0) {
            $query->where('monthly_pool_id', $monthlyPoolId);
        }

        if ($search !== '') {
            $query->where(function ($searchQuery) use ($search) {
                $searchQuery->where('advance_code', 'like', "%{$search}%")
                    ->orWhere('purpose', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    public function findAdvanceById(int $advanceId): ?CashAdvance
    {
        return CashAdvance::with(['user', 'monthlyPool', 'approver'])
            ->where('status', '!=', CashAdvance::STATUS_DELETED)
            ->find($advanceId);
    }

    public function getActiveMembers(): Collection
    {
        return User::where('status', 1)
            ->where('is_active', 1)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'phone']);
    }

    public function getAvailablePools(): Collection
    {
        return MonthlyPool::where('status', 1)
            ->orderByDesc('id')
            ->get(['id', 'pool_code', 'target_month', 'target_year', 'pool_status']);
    }

    public function issueAdvance(array $data, int $actorUserId): CashAdvance
    {
        $memberId = (int) ($data['user_id'] ?? 0);
        $advanceAmount = round((float) ($data['advance_amount'] ?? 0), 2);
        $purpose = trim((string) ($data['purpose'] ?? ''));
        $issuedDate = !empty($data['issued_date'])
            ? Carbon::parse($data['issued_date'])
            : Carbon::now();
        $monthlyPoolId = !empty($data['monthly_pool_id']) ? (int) $data['monthly_pool_id'] : null;
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
            ? trim((string) $data['notes'])
            : null;

        if ($advanceAmount <= 0) {
            throw new Exception('Advance amount must be greater than zero.');
        }

        if ($purpose === '') {
            throw new Exception('Please provide a purpose for the cash advance.');
        }

        $member = User::where('status', 1)->where('is_active', 1)->find($memberId);
        if (!$member) {
            throw new Exception('Selected flatmate is not active or does not exist.');
        }

        if ($monthlyPoolId !== null) {
            $pool = MonthlyPool::where('status', 1)->find($monthlyPoolId);
            if (!$pool) {
                throw new Exception('Selected monthly pool cycle was not found.');
            }
        }

        DB::beginTransaction();
        try {
            $advance = CashAdvance::create([
                'user_id'                 => $member->id,
                'monthly_pool_id'         => $monthlyPoolId,
                'advance_amount'          => $advanceAmount,
                'purpose'                 => $purpose,
                'issued_date'             => $issuedDate->toDateString(),
                'settled_spend_amount'    => 0.00,
                'unspent_returned_amount' => 0.00,
                'reimbursement_due'       => 0.00,
                'settled_date'            => null,
                'advance_status'          => CashAdvance::ADVANCE_STATUS_ISSUED,
                'approved_by'             => $actorUserId,
                'notes'                   => $notes,
                'status'                  => CashAdvance::STATUS_ACTIVE,
                'added_by'                => $actorUserId,
                'updated_by'              => $actorUserId,
            ]);

            DB::commit();
            return $advance->load(['user', 'monthlyPool', 'approver']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function updateAdvance(int $advanceId, array $data, int $actorUserId): CashAdvance
    {
        DB::beginTransaction();
        try {
            $advance = CashAdvance::where('status', '!=', CashAdvance::STATUS_DELETED)->findOrFail($advanceId);

            $memberId = isset($data['user_id']) ? (int) $data['user_id'] : (int) $advance->user_id;
            $advanceAmount = isset($data['advance_amount'])
                ? round((float) $data['advance_amount'], 2)
                : (float) $advance->advance_amount;
            $purpose = isset($data['purpose'])
                ? trim((string) $data['purpose'])
                : (string) $advance->purpose;
            $issuedDate = !empty($data['issued_date'])
                ? Carbon::parse($data['issued_date'])->toDateString()
                : $advance->issued_date?->format('Y-m-d');
            $monthlyPoolId = array_key_exists('monthly_pool_id', $data)
                ? (!empty($data['monthly_pool_id']) ? (int) $data['monthly_pool_id'] : null)
                : $advance->monthly_pool_id;
            $notes = array_key_exists('notes', $data)
                ? (trim((string) ($data['notes'] ?? '')) !== '' ? trim((string) $data['notes']) : null)
                : $advance->notes;

            if ($advanceAmount <= 0) {
                throw new Exception('Advance amount must be greater than zero.');
            }

            if ($purpose === '') {
                throw new Exception('Please provide a purpose for the cash advance.');
            }

            if ($memberId !== (int) $advance->user_id) {
                $member = User::where('status', 1)->where('is_active', 1)->find($memberId);
                if (!$member) {
                    throw new Exception('Selected flatmate is not active or does not exist.');
                }
            }

            if ($monthlyPoolId !== null && $monthlyPoolId !== $advance->monthly_pool_id) {
                $pool = MonthlyPool::where('status', 1)->find($monthlyPoolId);
                if (!$pool) {
                    throw new Exception('Selected monthly pool cycle was not found.');
                }
            }

            $reconciliation = $this->calculateReconciliation(
                $advanceAmount,
                (float) $advance->settled_spend_amount,
                (float) $advance->unspent_returned_amount
            );

            $advance->update([
                'user_id'                 => $memberId,
                'monthly_pool_id'         => $monthlyPoolId,
                'advance_amount'          => $advanceAmount,
                'purpose'                 => $purpose,
                'issued_date'             => $issuedDate,
                'unspent_returned_amount' => $reconciliation['unspent_returned_amount'],
                'reimbursement_due'       => $reconciliation['reimbursement_due'],
                'advance_status'          => $reconciliation['advance_status'],
                'notes'                   => $notes,
                'updated_by'              => $actorUserId,
            ]);

            DB::commit();
            return $advance->fresh(['user', 'monthlyPool', 'approver']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function settleAdvance(int $advanceId, array $data, int $actorUserId): CashAdvance
    {
        DB::beginTransaction();
        try {
            $advance = CashAdvance::where('status', '!=', CashAdvance::STATUS_DELETED)->findOrFail($advanceId);

            $spendAmount = round((float) ($data['settled_spend_amount'] ?? 0), 2);
            $returnedAmount = round((float) ($data['unspent_returned_amount'] ?? 0), 2);
            $settledDate = !empty($data['settled_date'])
                ? Carbon::parse($data['settled_date'])->toDateString()
                : Carbon::now()->toDateString();
            $notes = array_key_exists('notes', $data)
                ? (trim((string) ($data['notes'] ?? '')) !== '' ? trim((string) $data['notes']) : null)
                : $advance->notes;

            if ($spendAmount < 0 || $returnedAmount < 0) {
                throw new Exception('Spend and returned cash amounts cannot be negative.');
            }

            $advanceAmount = (float) $advance->advance_amount;
            $expectedReturnedAmount = max(0.00, round($advanceAmount - $spendAmount, 2));

            if ($spendAmount >= $advanceAmount && $returnedAmount > 0) {
                throw new Exception('Returned cash must be zero when actual spend covers or exceeds the advance.');
            }

            if ($spendAmount < $advanceAmount && $returnedAmount > $expectedReturnedAmount) {
                throw new Exception('Returned cash cannot exceed the unspent balance of ₹' . number_format($expectedReturnedAmount, 2) . '.');
            }

            $reconciliation = $this->calculateReconciliation($advanceAmount, $spendAmount, $returnedAmount);

            $advance->update([
                'settled_spend_amount'    => $spendAmount,
                'unspent_returned_amount' => $reconciliation['unspent_returned_amount'],
                'reimbursement_due'       => $reconciliation['reimbursement_due'],
                'settled_date'            => $reconciliation['advance_status'] === CashAdvance::ADVANCE_STATUS_ISSUED ? null : $settledDate,
                'advance_status'          => $reconciliation['advance_status'],
                'notes'                   => $notes,
                'updated_by'              => $actorUserId,
            ]);

            DB::commit();
            return $advance->fresh(['user', 'monthlyPool', 'approver']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function deleteAdvance(int $advanceId, int $actorUserId): bool
    {
        DB::beginTransaction();
        try {
            $advance = CashAdvance::where('status', '!=', CashAdvance::STATUS_DELETED)->findOrFail($advanceId);
            $advance->update([
                'status'     => CashAdvance::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            DB::commit();
            return true;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function syncFromLinkedExpenses(int $cashAdvanceId, int $actorUserId): ?CashAdvance
    {
        $advance = CashAdvance::where('status', CashAdvance::STATUS_ACTIVE)->find($cashAdvanceId);
        if (!$advance) {
            return null;
        }

        $linkedSpendAmount = round((float) Expense::where('cash_advance_id', $advance->id)
            ->where('payment_source', Expense::PAYMENT_SOURCE_CASH_ADVANCE)
            ->where('status', Expense::STATUS_ACTIVE)
            ->sum('total_amount'), 2);

        $advanceAmount = (float) $advance->advance_amount;
        $currentReturnedAmount = (float) $advance->unspent_returned_amount;
        $reconciliation = $this->calculateReconciliation($advanceAmount, $linkedSpendAmount, $currentReturnedAmount);

        $settledDate = $reconciliation['advance_status'] === CashAdvance::ADVANCE_STATUS_ISSUED
            ? null
            : ($advance->settled_date?->format('Y-m-d') ?? Carbon::now()->toDateString());

        $advance->update([
            'settled_spend_amount'    => $linkedSpendAmount,
            'unspent_returned_amount' => $reconciliation['unspent_returned_amount'],
            'reimbursement_due'       => $reconciliation['reimbursement_due'],
            'settled_date'            => $settledDate,
            'advance_status'          => $reconciliation['advance_status'],
            'updated_by'              => $actorUserId,
        ]);

        return $advance->fresh(['user', 'monthlyPool', 'approver']);
    }

    public function getDrawerSummary(?int $poolId = null): array
    {
        $query = CashAdvance::where('status', CashAdvance::STATUS_ACTIVE);
        if ($poolId !== null) {
            $query->where('monthly_pool_id', $poolId);
        }

        $records = $query->get();

        $totalIssued = round((float) $records->sum('advance_amount'), 2);
        $totalSpend = round((float) $records->sum('settled_spend_amount'), 2);
        $totalReturned = round((float) $records->sum('unspent_returned_amount'), 2);
        $totalReimbursementDue = round((float) $records->sum('reimbursement_due'), 2);

        $pendingWithMembers = 0.00;
        $openAdvancesCount = 0;

        foreach ($records as $record) {
            if ((int) $record->advance_status !== CashAdvance::ADVANCE_STATUS_FULLY_SETTLED) {
                $openAdvancesCount++;
            }
            $pendingWithMembers += $record->remaining_to_account;
        }

        return [
            'total_records'           => $records->count(),
            'open_advances_count'     => $openAdvancesCount,
            'total_issued_amount'     => $totalIssued,
            'total_spend_amount'      => $totalSpend,
            'total_returned_amount'   => $totalReturned,
            'total_reimbursement_due' => $totalReimbursementDue,
            'pending_with_members'    => round($pendingWithMembers, 2),
        ];
    }

    private function calculateReconciliation(float $advanceAmount, float $spendAmount, float $returnedAmount): array
    {
        if ($spendAmount >= $advanceAmount) {
            return [
                'unspent_returned_amount' => 0.00,
                'reimbursement_due'       => round(max(0.00, $spendAmount - $advanceAmount), 2),
                'advance_status'          => CashAdvance::ADVANCE_STATUS_FULLY_SETTLED,
            ];
        }

        $cappedReturnedAmount = min($returnedAmount, round($advanceAmount - $spendAmount, 2));
        $totalAccountedAmount = round($spendAmount + $cappedReturnedAmount, 2);

        if ($totalAccountedAmount >= $advanceAmount) {
            $advanceStatus = CashAdvance::ADVANCE_STATUS_FULLY_SETTLED;
        } elseif ($totalAccountedAmount > 0) {
            $advanceStatus = CashAdvance::ADVANCE_STATUS_PARTIALLY_SETTLED;
        } else {
            $advanceStatus = CashAdvance::ADVANCE_STATUS_ISSUED;
        }

        return [
            'unspent_returned_amount' => round($cappedReturnedAmount, 2),
            'reimbursement_due'       => 0.00,
            'advance_status'          => $advanceStatus,
        ];
    }
}
