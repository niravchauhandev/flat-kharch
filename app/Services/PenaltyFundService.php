<?php

namespace App\Services;

use App\Models\CommonFund;
use App\Models\Penalty;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Throwable;

class PenaltyFundService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function getPaginatedPenalties(array $filters = []): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 10), 1), 100);
        $penaltyStatus = (int) ($filters['penalty_status'] ?? 0);
        $userId = (int) ($filters['user_id'] ?? 0);
        $search = trim((string) ($filters['search'] ?? ''));

        $query = Penalty::active()
            ->with(['user', 'settledByUser', 'choreLog.chore'])
            ->orderByDesc('fine_date')
            ->orderByDesc('id');

        if ($penaltyStatus > 0) {
            $query->where('penalty_status', $penaltyStatus);
        }

        if ($userId > 0) {
            $query->where('user_id', $userId);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('reason', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%");
                    });
            });
        }

        return $query->paginate($perPage);
    }

    public function settlePenalty(int $penaltyId, int $actorUserId): Penalty
    {
        DB::beginTransaction();
        try {
            $penalty = Penalty::active()->findOrFail($penaltyId);

            if ((int) $penalty->penalty_status === Penalty::PENALTY_STATUS_SETTLED) {
                throw new Exception('Penalty is already settled.');
            }

            $penalty->update([
                'penalty_status' => Penalty::PENALTY_STATUS_SETTLED,
                'settled_at'     => Carbon::now(self::TIMEZONE),
                'settled_by'     => $actorUserId,
                'updated_by'     => $actorUserId,
            ]);

            DB::commit();
            return $penalty->fresh(['user', 'settledByUser', 'choreLog.chore']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function getCommonFundOverview(array $filters = []): array
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 10), 1), 100);
        $transactionType = (int) ($filters['transaction_type'] ?? 0);
        $search = trim((string) ($filters['search'] ?? ''));

        $totalInflow = (float) CommonFund::active()
            ->where('transaction_type', CommonFund::TYPE_PENALTY_INFLOW)
            ->sum('amount');

        $totalSpend = (float) CommonFund::active()
            ->whereIn('transaction_type', [CommonFund::TYPE_PARTY_SPEND, CommonFund::TYPE_DEEP_CLEANING])
            ->sum('amount');

        $unpaidAmount = (float) Penalty::active()
            ->where('penalty_status', Penalty::PENALTY_STATUS_UNPAID)
            ->sum('amount');

        $settledAmount = (float) Penalty::active()
            ->where('penalty_status', Penalty::PENALTY_STATUS_SETTLED)
            ->sum('amount');

        $query = CommonFund::active()
            ->with(['logger', 'penalty.user'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id');

        if ($transactionType > 0) {
            $query->where('transaction_type', $transactionType);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('notes', 'like', "%{$search}%")
                    ->orWhereHas('logger', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('penalty.user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $paginator = $query->paginate($perPage);

        return [
            'summary' => [
                'total_inflow'   => round($totalInflow, 2),
                'total_spend'    => round($totalSpend, 2),
                'balance'        => round($totalInflow - $totalSpend, 2),
                'unpaid_fines'   => round($unpaidAmount, 2),
                'settled_fines'  => round($settledAmount, 2),
            ],
            'entries' => collect($paginator->items())->map(fn(CommonFund $entry) => [
                'id'                     => $entry->id,
                'transaction_type'       => (int) $entry->transaction_type,
                'transaction_type_label' => $entry->transaction_type_label,
                'amount'                 => (float) $entry->amount,
                'transaction_date'       => $entry->transaction_date?->format('Y-m-d') ?? '-',
                'notes'                  => $entry->notes ?: '-',
                'logged_by_name'         => $entry->logger?->name ?? '-',
                'penalty_user_name'      => $entry->penalty?->user?->name ?? null,
            ])->values(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
                'from'         => $paginator->firstItem() ?? 0,
                'to'           => $paginator->lastItem() ?? 0,
            ],
        ];
    }

    public function recordFundSpend(array $data, int $actorUserId): CommonFund
    {
        DB::beginTransaction();
        try {
            $amount = round((float) $data['amount'], 2);
            $transactionType = (int) $data['transaction_type'];

            $totalInflow = (float) CommonFund::active()
                ->where('transaction_type', CommonFund::TYPE_PENALTY_INFLOW)
                ->sum('amount');

            $totalSpend = (float) CommonFund::active()
                ->whereIn('transaction_type', [CommonFund::TYPE_PARTY_SPEND, CommonFund::TYPE_DEEP_CLEANING])
                ->sum('amount');

            $available = round($totalInflow - $totalSpend, 2);
            if ($amount > $available) {
                throw new Exception('Spend amount exceeds available Common Fund balance (₹' . number_format($available, 2) . ').');
            }

            $entry = CommonFund::create([
                'transaction_type' => $transactionType,
                'amount'           => $amount,
                'transaction_date' => $data['transaction_date'] ?? Carbon::now(self::TIMEZONE)->toDateString(),
                'notes'            => trim((string) ($data['notes'] ?? '')) ?: null,
                'logged_by'        => $actorUserId,
                'status'           => CommonFund::STATUS_ACTIVE,
                'added_by'         => $actorUserId,
                'updated_by'       => $actorUserId,
            ]);

            DB::commit();
            return $entry->fresh('logger');
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function formatPenalty(Penalty $penalty): array
    {
        return [
            'id'                   => $penalty->id,
            'user_id'              => $penalty->user_id,
            'member_name'          => $penalty->user?->name ?? '-',
            'chore_log_id'         => $penalty->chore_log_id,
            'chore_name'           => $penalty->choreLog?->chore?->chore_name ?? '-',
            'reason'               => $penalty->reason,
            'amount'               => (float) $penalty->amount,
            'fine_date'            => $penalty->fine_date?->format('Y-m-d') ?? '-',
            'penalty_status'       => (int) $penalty->penalty_status,
            'penalty_status_label' => $penalty->penalty_status_label,
            'settled_at'           => $penalty->settled_at?->toIso8601String(),
            'settled_by_name'      => $penalty->settledByUser?->name ?? '-',
        ];
    }
}
