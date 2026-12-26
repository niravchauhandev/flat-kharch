<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Chore;
use App\Models\ChoreLog;
use App\Models\CommonFund;
use App\Models\DutySwap;
use App\Models\Penalty;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use App\Services\CloudStorageService;
use Illuminate\Support\Str;
use Throwable;

class ChoreService
{
    public const TIMEZONE = 'Asia/Kolkata';
    public const EARLY_BONUS_HOUR = 20;
    public const FINE_CUTOFF_HOUR = 23;
    public const KARMA_EARLY_DONE = 15;
    public const KARMA_ON_TIME_DONE = 10;
    public const KARMA_SWAP_ACCEPTED = 20;
    public const KARMA_FINE_PENALTY = -30;

    public function __construct(
        protected AppNotificationService $notificationService,
        protected LeaveService $leaveService
    ) {}

    public function getTodayDate(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    public function getActiveMembers(): Collection
    {
        return User::active()
            ->orderBy('id')
            ->get(['id', 'name', 'phone', 'avatar', 'role', 'karma_points']);
    }

    public function getMasterChores(bool $includeInactive = false): Collection
    {
        $query = Chore::where('status', '!=', Chore::STATUS_DELETED)
            ->orderBy('order_seq')
            ->orderBy('id');

        if (!$includeInactive) {
            $query->where('status', Chore::STATUS_ACTIVE);
        }

        return $query->get();
    }

    public function createChore(array $data, int $actorUserId): Chore
    {
        DB::beginTransaction();
        try {
            $nextSeq = (int) Chore::where('status', '!=', Chore::STATUS_DELETED)->max('order_seq') + 1;

            $chore = Chore::create([
                'chore_name'          => trim((string) $data['chore_name']),
                'icon'                => trim((string) ($data['icon'] ?? '')) ?: null,
                'frequency'           => (int) ($data['frequency'] ?? Chore::FREQUENCY_DAILY),
                'default_fine_amount' => round((float) ($data['default_fine_amount'] ?? 50), 2),
                'order_seq'           => isset($data['order_seq']) && (int) $data['order_seq'] > 0
                    ? (int) $data['order_seq']
                    : $nextSeq,
                'description'         => trim((string) ($data['description'] ?? '')) ?: null,
                'status'              => (int) ($data['status'] ?? Chore::STATUS_ACTIVE),
                'added_by'            => $actorUserId,
                'updated_by'          => $actorUserId,
            ]);

            DB::commit();
            return $chore->fresh();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function updateChore(int $choreId, array $data, int $actorUserId): Chore
    {
        DB::beginTransaction();
        try {
            $chore = Chore::where('status', '!=', Chore::STATUS_DELETED)->findOrFail($choreId);

            $chore->update([
                'chore_name'          => isset($data['chore_name']) ? trim((string) $data['chore_name']) : $chore->chore_name,
                'icon'                => array_key_exists('icon', $data) ? (trim((string) $data['icon']) ?: null) : $chore->icon,
                'frequency'           => isset($data['frequency']) ? (int) $data['frequency'] : $chore->frequency,
                'default_fine_amount' => isset($data['default_fine_amount']) ? round((float) $data['default_fine_amount'], 2) : $chore->default_fine_amount,
                'order_seq'           => isset($data['order_seq']) && (int) $data['order_seq'] > 0 ? (int) $data['order_seq'] : $chore->order_seq,
                'description'         => array_key_exists('description', $data) ? (trim((string) $data['description']) ?: null) : $chore->description,
                'status'              => isset($data['status']) ? (int) $data['status'] : $chore->status,
                'updated_by'          => $actorUserId,
            ]);

            DB::commit();
            return $chore->fresh();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function deleteChore(int $choreId, int $actorUserId): void
    {
        DB::beginTransaction();
        try {
            $chore = Chore::where('status', '!=', Chore::STATUS_DELETED)->findOrFail($choreId);
            $chore->update([
                'status'     => Chore::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function seedDefaultChoresIfEmpty(?int $actorUserId = null): int
    {
        $exists = Chore::where('status', '!=', Chore::STATUS_DELETED)->exists();
        if ($exists) {
            return 0;
        }

        $defaults = [
            ['chore_name' => 'Morning & Night Dishes', 'icon' => '🍽️', 'order_seq' => 1, 'description' => 'Wash morning and night dishes and wipe kitchen sink.'],
            ['chore_name' => 'Sweeping, Mopping & Hall', 'icon' => '🧹', 'order_seq' => 2, 'description' => 'Sweep and mop kitchen and common living area.'],
            ['chore_name' => 'Milk, Curd & Essentials', 'icon' => '🥛', 'order_seq' => 3, 'description' => 'Fetch daily dairy, bread, and fresh vegetables.'],
            ['chore_name' => 'Trash Disposal', 'icon' => '🗑️', 'order_seq' => 4, 'description' => 'Empty dry and wet bins into the society garbage van.'],
        ];

        $created = 0;
        DB::beginTransaction();
        try {
            foreach ($defaults as $item) {
                Chore::create([
                    'chore_name'          => $item['chore_name'],
                    'icon'                => $item['icon'],
                    'frequency'           => Chore::FREQUENCY_DAILY,
                    'default_fine_amount' => 50.00,
                    'order_seq'           => $item['order_seq'],
                    'description'         => $item['description'],
                    'status'              => Chore::STATUS_ACTIVE,
                    'added_by'            => $actorUserId,
                    'updated_by'          => $actorUserId,
                ]);
                $created++;
            }

            DB::commit();
            return $created;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function rotateWheelForDate(string $dutyDate, ?int $actorUserId = null): array
    {
        $date = Carbon::parse($dutyDate, self::TIMEZONE)->startOfDay();
        $dateString = $date->toDateString();

        $allMembers = $this->getActiveMembers();
        if ($allMembers->isEmpty()) {
            return [
                'duty_date' => $dateString,
                'created'   => 0,
                'skipped'   => 0,
                'message'   => 'No active members available for rotation.',
            ];
        }

        $awayUserIds = $this->leaveService->getAwayUserIdsForDate($dateString);
        $members = $allMembers
            ->reject(fn(User $member) => in_array((int) $member->id, $awayUserIds, true))
            ->values();

        if ($members->isEmpty()) {
            return [
                'duty_date' => $dateString,
                'created'   => 0,
                'skipped'   => 0,
                'message'   => 'All active members are marked away on this date.',
            ];
        }

        $chores = Chore::active()
            ->orderBy('order_seq')
            ->orderBy('id')
            ->get();

        if ($chores->isEmpty()) {
            return [
                'duty_date' => $dateString,
                'created'   => 0,
                'skipped'   => 0,
                'message'   => 'No active chores configured.',
            ];
        }

        $anchor = Carbon::create(2026, 1, 1, 0, 0, 0, self::TIMEZONE);
        $dayOffset = (int) abs($anchor->diffInDays($date, false));
        $memberCount = $members->count();

        $created = 0;
        $skipped = 0;

        DB::beginTransaction();
        try {
            foreach ($chores->values() as $index => $chore) {
                if ((int) $chore->frequency === Chore::FREQUENCY_WEEKLY && $date->dayOfWeekIso !== 1) {
                    $skipped++;
                    continue;
                }

                $existing = ChoreLog::where('chore_id', $chore->id)
                    ->whereDate('duty_date', $dateString)
                    ->first();

                if ($existing) {
                    $skipped++;
                    continue;
                }

                $assignedMember = $members->get(($dayOffset + $index) % $memberCount);

                ChoreLog::create([
                    'chore_id'         => $chore->id,
                    'assigned_user_id' => $assignedMember->id,
                    'duty_date'        => $dateString,
                    'duty_status'      => ChoreLog::DUTY_STATUS_PENDING,
                    'karma_awarded'    => 0,
                    'status'           => ChoreLog::STATUS_ACTIVE,
                    'added_by'         => $actorUserId,
                    'updated_by'       => $actorUserId,
                ]);

                $created++;
            }

            DB::commit();

            return [
                'duty_date' => $dateString,
                'created'   => $created,
                'skipped'   => $skipped,
            ];
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function getBoardData(string $dutyDate, int $currentUserId): array
    {
        $date = Carbon::parse($dutyDate, self::TIMEZONE)->startOfDay();
        $dateString = $date->toDateString();

        $logs = ChoreLog::active()
            ->with(['chore', 'assignedUser', 'swappedWithUser', 'penalty', 'swaps' => function ($query) {
                $query->active()
                    ->where('swap_status', DutySwap::SWAP_STATUS_OPEN)
                    ->with(['requester', 'targetUser']);
            }])
            ->whereDate('duty_date', $dateString)
            ->get()
            ->sortBy(fn(ChoreLog $log) => [$log->chore?->order_seq ?? 999, $log->id])
            ->values();

        $cutoffAt = $date->copy()->setTime(self::FINE_CUTOFF_HOUR, 0, 0);
        $now = Carbon::now(self::TIMEZONE);

        $pendingCount = $logs->where('duty_status', ChoreLog::DUTY_STATUS_PENDING)->count();
        $doneCount = $logs->where('duty_status', ChoreLog::DUTY_STATUS_DONE)->count();
        $finedCount = $logs->where('duty_status', ChoreLog::DUTY_STATUS_FINED)->count();

        $openSwaps = DutySwap::active()
            ->with(['choreLog.chore', 'requester', 'targetUser'])
            ->where('swap_status', DutySwap::SWAP_STATUS_OPEN)
            ->orderByDesc('id')
            ->get()
            ->map(fn(DutySwap $swap) => $this->formatSwap($swap))
            ->values();

        $unpaidFinesTotal = (float) Penalty::active()
            ->where('penalty_status', Penalty::PENALTY_STATUS_UNPAID)
            ->sum('amount');

        $commonFundInflow = (float) CommonFund::active()
            ->where('transaction_type', CommonFund::TYPE_PENALTY_INFLOW)
            ->sum('amount');

        $commonFundSpend = (float) CommonFund::active()
            ->whereIn('transaction_type', [CommonFund::TYPE_PARTY_SPEND, CommonFund::TYPE_DEEP_CLEANING])
            ->sum('amount');

        return [
            'duty_date'           => $dateString,
            'cutoff_iso'          => $cutoffAt->toIso8601String(),
            'is_past_cutoff'      => $now->greaterThanOrEqualTo($cutoffAt),
            'server_time_iso'     => $now->toIso8601String(),
            'today_logs'          => $logs->map(fn(ChoreLog $log) => $this->formatLog($log, $currentUserId))->values(),
            'open_swaps'          => $openSwaps,
            'kpis'                => [
                'pending_today'       => $pendingCount,
                'completed_today'     => $doneCount,
                'fined_today'         => $finedCount,
                'unpaid_fines_total'  => round($unpaidFinesTotal, 2),
                'common_fund_balance' => round($commonFundInflow - $commonFundSpend, 2),
                'my_karma_points'     => (int) (User::find($currentUserId)?->karma_points ?? 0),
            ],
        ];
    }

    public function getPaginatedHistory(array $filters = []): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 10), 1), 100);
        $search = trim((string) ($filters['search'] ?? ''));
        $dutyStatus = (int) ($filters['duty_status'] ?? 0);
        $choreId = (int) ($filters['chore_id'] ?? 0);
        $userId = (int) ($filters['user_id'] ?? 0);
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));

        $query = ChoreLog::active()
            ->with(['chore', 'assignedUser', 'swappedWithUser', 'penalty'])
            ->orderByDesc('duty_date')
            ->orderByDesc('id');

        if ($dutyStatus > 0) {
            $query->where('duty_status', $dutyStatus);
        }

        if ($choreId > 0) {
            $query->where('chore_id', $choreId);
        }

        if ($userId > 0) {
            $query->where('assigned_user_id', $userId);
        }

        if ($dateFrom !== '') {
            $query->whereDate('duty_date', '>=', $dateFrom);
        }

        if ($dateTo !== '') {
            $query->whereDate('duty_date', '<=', $dateTo);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->whereHas('chore', function ($q) use ($search) {
                    $q->where('chore_name', 'like', "%{$search}%");
                })->orWhereHas('assignedUser', function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%");
                })->orWhere('notes', 'like', "%{$search}%");
            });
        }

        return $query->paginate($perPage);
    }

    public function markDone(
        int $choreLogId,
        ?UploadedFile $proofFile,
        ?string $notes,
        int $actorUserId,
        bool $canOverrideAny = false
    ): ChoreLog {
        $uploadedFileName = null;
        if ($proofFile) {
            $uploadedFileName = $this->storeProofFile($proofFile);
        }

        DB::beginTransaction();
        try {
            $log = ChoreLog::active()->with(['chore', 'assignedUser'])->findOrFail($choreLogId);

            if ((int) $log->assigned_user_id !== $actorUserId && !$canOverrideAny) {
                throw new Exception('Only the assigned roommate can mark this duty as done.');
            }

            if ((int) $log->duty_status === ChoreLog::DUTY_STATUS_DONE) {
                throw new Exception('This duty is already marked as done.');
            }

            if ((int) $log->duty_status === ChoreLog::DUTY_STATUS_FINED && !$canOverrideAny) {
                throw new Exception('Fine has already been applied for this duty. Contact Admin to override.');
            }

            $oldProofFile = $log->proof_image;
            $previousKarma = (int) $log->karma_awarded;
            $now = Carbon::now(self::TIMEZONE);
            $newKarma = $this->calculateCompletionKarma($log->duty_date, $now);

            if ((int) $log->duty_status === ChoreLog::DUTY_STATUS_FINED && $canOverrideAny) {
                $this->reverseFineForLog($log, $actorUserId);
            }

            $log->update([
                'duty_status'   => ChoreLog::DUTY_STATUS_DONE,
                'proof_image'   => $uploadedFileName ?? $log->proof_image,
                'completed_at'  => $now,
                'karma_awarded' => $newKarma,
                'notes'         => $notes !== null ? (trim($notes) ?: $log->notes) : $log->notes,
                'updated_by'    => $actorUserId,
            ]);

            $karmaDelta = $newKarma - $previousKarma;
            if ($karmaDelta !== 0) {
                User::where('id', $log->assigned_user_id)->increment('karma_points', $karmaDelta);
            }

            DutySwap::active()
                ->where('chore_log_id', $log->id)
                ->where('swap_status', DutySwap::SWAP_STATUS_OPEN)
                ->update([
                    'swap_status'  => DutySwap::SWAP_STATUS_CANCELLED,
                    'responded_at' => $now,
                    'updated_by'   => $actorUserId,
                ]);

            DB::commit();

            if ($uploadedFileName && $oldProofFile && $oldProofFile !== $uploadedFileName) {
                $this->deleteProofFile($oldProofFile);
            }

            return $log->fresh(['chore', 'assignedUser', 'swappedWithUser', 'penalty']);
        } catch (Throwable $exception) {
            DB::rollBack();
            if ($uploadedFileName) {
                $this->deleteProofFile($uploadedFileName);
            }
            throw $exception;
        }
    }

    public function adminOverrideLog(int $choreLogId, array $data, int $actorUserId): ChoreLog
    {
        DB::beginTransaction();
        try {
            $log = ChoreLog::active()->with(['chore', 'assignedUser'])->findOrFail($choreLogId);
            $newStatus = (int) $data['duty_status'];
            $newAssignedUserId = isset($data['assigned_user_id']) ? (int) $data['assigned_user_id'] : (int) $log->assigned_user_id;
            $previousStatus = (int) $log->duty_status;
            $previousKarma = (int) $log->karma_awarded;
            $now = Carbon::now(self::TIMEZONE);

            if ($previousStatus === ChoreLog::DUTY_STATUS_FINED && $newStatus !== ChoreLog::DUTY_STATUS_FINED) {
                $this->reverseFineForLog($log, $actorUserId);
            }

            if ($previousKarma !== 0) {
                User::where('id', $log->assigned_user_id)->increment('karma_points', -$previousKarma);
            }

            $newKarma = 0;
            $completedAt = $log->completed_at;

            if ($newStatus === ChoreLog::DUTY_STATUS_DONE) {
                $completedAt = $completedAt ?? $now;
                $newKarma = $this->calculateCompletionKarma($log->duty_date, $completedAt);
            } elseif ($newStatus === ChoreLog::DUTY_STATUS_PENDING) {
                $completedAt = null;
                $newKarma = 0;
            } elseif ($newStatus === ChoreLog::DUTY_STATUS_FINED) {
                $completedAt = null;
                $newKarma = self::KARMA_FINE_PENALTY;
            }

            $log->update([
                'assigned_user_id' => $newAssignedUserId,
                'duty_status'      => $newStatus,
                'completed_at'     => $completedAt,
                'karma_awarded'    => $newKarma,
                'notes'            => array_key_exists('notes', $data) ? (trim((string) $data['notes']) ?: null) : $log->notes,
                'updated_by'       => $actorUserId,
            ]);

            if ($newKarma !== 0) {
                User::where('id', $newAssignedUserId)->increment('karma_points', $newKarma);
            }

            if ($newStatus === ChoreLog::DUTY_STATUS_FINED && $previousStatus !== ChoreLog::DUTY_STATUS_FINED) {
                $this->createPenaltyAndFundEntry($log->fresh('chore'), $actorUserId);
            }

            DB::commit();
            return $log->fresh(['chore', 'assignedUser', 'swappedWithUser', 'penalty']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function requestSwap(int $choreLogId, ?int $targetUserId, ?string $reason, int $actorUserId): DutySwap
    {
        DB::beginTransaction();
        try {
            $log = ChoreLog::active()->with('chore')->findOrFail($choreLogId);

            if ((int) $log->assigned_user_id !== $actorUserId) {
                throw new Exception('Only the assigned roommate can request a swap for this duty.');
            }

            if ((int) $log->duty_status !== ChoreLog::DUTY_STATUS_PENDING) {
                throw new Exception('Only pending duties can be swapped.');
            }

            if ($targetUserId !== null && $targetUserId === $actorUserId) {
                throw new Exception('You cannot request a swap with yourself.');
            }

            $alreadyOpen = DutySwap::active()
                ->where('chore_log_id', $log->id)
                ->where('swap_status', DutySwap::SWAP_STATUS_OPEN)
                ->exists();

            if ($alreadyOpen) {
                throw new Exception('An open swap request already exists for this duty.');
            }

            $swap = DutySwap::create([
                'chore_log_id'   => $log->id,
                'requested_by'   => $actorUserId,
                'target_user_id' => $targetUserId,
                'swap_status'    => DutySwap::SWAP_STATUS_OPEN,
                'reason'         => trim((string) $reason) ?: null,
                'status'         => DutySwap::STATUS_ACTIVE,
                'added_by'       => $actorUserId,
                'updated_by'     => $actorUserId,
            ]);

            $recipientIds = $targetUserId
                ? [$targetUserId]
                : $this->getActiveMembers()->pluck('id')->reject(fn($id) => (int) $id === $actorUserId)->values();

            $requesterName = User::find($actorUserId)?->name ?? '-';
            $choreName = $log->chore?->chore_name ?? '-';

            $this->notificationService->notifyUsers($recipientIds, [
                'notification_type' => AppNotification::TYPE_DUTY_SWAP,
                'title'             => 'Duty Swap Request',
                'message'           => "{$requesterName} asked to swap \"{$choreName}\" ({$log->duty_date->format('d M')}). Accept to earn +20 Karma!",
                'action_url'        => '/chores',
                'reference_date'    => $log->duty_date->toDateString(),
                'reference_id'      => $swap->id,
            ], $actorUserId);

            DB::commit();
            return $swap->fresh(['choreLog.chore', 'requester', 'targetUser', 'accepter']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function acceptSwap(int $swapId, int $actorUserId): DutySwap
    {
        DB::beginTransaction();
        try {
            $swap = DutySwap::active()
                ->with(['choreLog.chore', 'requester'])
                ->findOrFail($swapId);

            if ((int) $swap->swap_status !== DutySwap::SWAP_STATUS_OPEN) {
                throw new Exception('This swap request is no longer open.');
            }

            if ((int) $swap->requested_by === $actorUserId) {
                throw new Exception('You cannot accept your own swap request.');
            }

            if ($swap->target_user_id !== null && (int) $swap->target_user_id !== $actorUserId) {
                throw new Exception('This swap request is assigned to another roommate.');
            }

            $log = $swap->choreLog;
            if (!$log || (int) $log->duty_status !== ChoreLog::DUTY_STATUS_PENDING) {
                throw new Exception('This duty is no longer pending.');
            }

            $now = Carbon::now(self::TIMEZONE);

            $swap->update([
                'accepted_by'  => $actorUserId,
                'swap_status'  => DutySwap::SWAP_STATUS_ACCEPTED,
                'responded_at' => $now,
                'updated_by'   => $actorUserId,
            ]);

            $log->update([
                'swapped_with_user_id' => $log->assigned_user_id,
                'assigned_user_id'     => $actorUserId,
                'updated_by'           => $actorUserId,
            ]);

            User::where('id', $actorUserId)->increment('karma_points', self::KARMA_SWAP_ACCEPTED);

            $accepterName = User::find($actorUserId)?->name ?? '-';
            $choreName = $log->chore?->chore_name ?? '-';

            $this->notificationService->createNotification([
                'user_id'           => $swap->requested_by,
                'notification_type' => AppNotification::TYPE_DUTY_SWAP,
                'title'             => 'Duty Swap Accepted',
                'message'           => "{$accepterName} accepted your \"{$choreName}\" swap request.",
                'action_url'        => '/chores',
                'reference_date'    => $log->duty_date->toDateString(),
                'reference_id'      => $swap->id,
            ], $actorUserId);

            DB::commit();
            return $swap->fresh(['choreLog.chore', 'requester', 'targetUser', 'accepter']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function rejectSwap(int $swapId, int $actorUserId): DutySwap
    {
        DB::beginTransaction();
        try {
            $swap = DutySwap::active()->with(['choreLog.chore'])->findOrFail($swapId);

            if ((int) $swap->swap_status !== DutySwap::SWAP_STATUS_OPEN) {
                throw new Exception('This swap request is no longer open.');
            }

            if ((int) $swap->requested_by === $actorUserId) {
                throw new Exception('Use cancel to withdraw your own swap request.');
            }

            if ($swap->target_user_id !== null && (int) $swap->target_user_id !== $actorUserId) {
                throw new Exception('This swap request is assigned to another roommate.');
            }

            $swap->update([
                'swap_status'  => DutySwap::SWAP_STATUS_REJECTED,
                'responded_at' => Carbon::now(self::TIMEZONE),
                'updated_by'   => $actorUserId,
            ]);

            DB::commit();
            return $swap->fresh(['choreLog.chore', 'requester', 'targetUser', 'accepter']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function cancelSwap(int $swapId, int $actorUserId, bool $canDeleteAny = false): void
    {
        DB::beginTransaction();
        try {
            $swap = DutySwap::active()->findOrFail($swapId);

            if ((int) $swap->requested_by !== $actorUserId && !$canDeleteAny) {
                throw new Exception('Only the requester can cancel this swap request.');
            }

            if ((int) $swap->swap_status !== DutySwap::SWAP_STATUS_OPEN) {
                throw new Exception('Only open swap requests can be cancelled.');
            }

            $swap->update([
                'swap_status'  => DutySwap::SWAP_STATUS_CANCELLED,
                'responded_at' => Carbon::now(self::TIMEZONE),
                'updated_by'   => $actorUserId,
            ]);

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function enforceDailyFines(string $dutyDate, ?int $actorUserId = null): array
    {
        $dateString = Carbon::parse($dutyDate, self::TIMEZONE)->toDateString();

        $pendingLogs = ChoreLog::active()
            ->with(['chore', 'assignedUser'])
            ->whereDate('duty_date', $dateString)
            ->where('duty_status', ChoreLog::DUTY_STATUS_PENDING)
            ->get();

        $awayUserIds = $this->leaveService->getAwayUserIdsForDate($dateString);
        $finedCount = 0;
        $skippedAwayCount = 0;
        $totalFineAmount = 0.0;

        DB::beginTransaction();
        try {
            foreach ($pendingLogs as $log) {
                if (in_array((int) $log->assigned_user_id, $awayUserIds, true)) {
                    $skippedAwayCount++;
                    continue;
                }

                $existingPenalty = Penalty::active()
                    ->where('chore_log_id', $log->id)
                    ->exists();

                if ($existingPenalty) {
                    continue;
                }

                $penalty = $this->createPenaltyAndFundEntry($log, $actorUserId);

                $log->update([
                    'duty_status'   => ChoreLog::DUTY_STATUS_FINED,
                    'karma_awarded' => self::KARMA_FINE_PENALTY,
                    'updated_by'    => $actorUserId,
                ]);

                User::where('id', $log->assigned_user_id)->increment('karma_points', self::KARMA_FINE_PENALTY);

                DutySwap::active()
                    ->where('chore_log_id', $log->id)
                    ->where('swap_status', DutySwap::SWAP_STATUS_OPEN)
                    ->update([
                        'swap_status'  => DutySwap::SWAP_STATUS_CANCELLED,
                        'responded_at' => Carbon::now(self::TIMEZONE),
                        'updated_by'   => $actorUserId,
                    ]);

                $choreName = $log->chore?->chore_name ?? '-';
                $fineFormatted = number_format((float) $penalty->amount, 0);

                $this->notificationService->createNotification([
                    'user_id'           => $log->assigned_user_id,
                    'notification_type' => AppNotification::TYPE_CHORE_FINE,
                    'title'             => "₹{$fineFormatted} Auto-Fine Applied",
                    'message'           => "Missed \"{$choreName}\" on {$dateString} before 11:00 PM. ₹{$fineFormatted} added to penalties & -30 Karma.",
                    'action_url'        => '/chores',
                    'reference_date'    => $dateString,
                    'reference_id'      => $penalty->id,
                ], $actorUserId);

                $finedCount++;
                $totalFineAmount += (float) $penalty->amount;
            }

            DB::commit();

            return [
                'duty_date'         => $dateString,
                'fined_count'       => $finedCount,
                'skipped_away'      => $skippedAwayCount,
                'total_fine_amount' => round($totalFineAmount, 2),
            ];
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function sendPendingReminders(string $dutyDate, bool $urgent = false): array
    {
        $dateString = Carbon::parse($dutyDate, self::TIMEZONE)->toDateString();

        $pendingLogs = ChoreLog::active()
            ->with('chore')
            ->whereDate('duty_date', $dateString)
            ->where('duty_status', ChoreLog::DUTY_STATUS_PENDING)
            ->get();

        $awayUserIds = $this->leaveService->getAwayUserIdsForDate($dateString);
        $sent = 0;

        DB::beginTransaction();
        try {
            foreach ($pendingLogs as $log) {
                if (in_array((int) $log->assigned_user_id, $awayUserIds, true)) {
                    continue;
                }
                $choreName = $log->chore?->chore_name ?? '-';
                $title = $urgent ? 'Final Chore Reminder (11 PM Cutoff)' : 'Evening Chore Reminder';
                $message = $urgent
                    ? "Less than 1 hour left for \"{$choreName}\". Finish before 11:00 PM to avoid ₹" . number_format((float) ($log->chore?->default_fine_amount ?? 50), 0) . ' fine.'
                    : "Please complete \"{$choreName}\" before 11:00 PM today.";

                $this->notificationService->createNotification([
                    'user_id'           => $log->assigned_user_id,
                    'notification_type' => AppNotification::TYPE_CHORE_REMINDER,
                    'title'             => $title,
                    'message'           => $message,
                    'action_url'        => '/chores',
                    'reference_date'    => $dateString,
                    'reference_id'      => $log->id,
                ], null);
                $sent++;
            }

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return [
            'duty_date' => $dateString,
            'urgent'    => $urgent,
            'sent'      => $sent,
        ];
    }

    public function formatLog(ChoreLog $log, int $currentUserId): array
    {
        $openSwap = $log->relationLoaded('swaps')
            ? $log->swaps->first(fn(DutySwap $swap) => (int) $swap->swap_status === DutySwap::SWAP_STATUS_OPEN)
            : null;

        return [
            'id'                     => $log->id,
            'chore_id'               => $log->chore_id,
            'chore_name'             => $log->chore?->chore_name ?? '-',
            'chore_icon'             => $log->chore?->icon ?? '🧹',
            'default_fine_amount'    => (float) ($log->chore?->default_fine_amount ?? 50),
            'assigned_user_id'       => $log->assigned_user_id,
            'assigned_user_name'     => $log->assignedUser?->name ?? '-',
            'assigned_user_avatar'   => $log->assignedUser?->avatar_url ?? '',
            'is_mine'                => (int) $log->assigned_user_id === $currentUserId,
            'duty_date'              => $log->duty_date?->format('Y-m-d') ?? '-',
            'duty_status'            => (int) $log->duty_status,
            'duty_status_label'      => $log->duty_status_label,
            'proof_image_url'        => $log->proof_image_url,
            'proof_image_name'       => $log->proof_image,
            'completed_at'           => $log->completed_at?->toIso8601String(),
            'swapped_with_user_id'   => $log->swapped_with_user_id,
            'swapped_with_user_name' => $log->swappedWithUser?->name ?? null,
            'karma_awarded'          => (int) $log->karma_awarded,
            'notes'                  => $log->notes,
            'penalty_amount'         => $log->penalty ? (float) $log->penalty->amount : null,
            'penalty_status_label'   => $log->penalty?->penalty_status_label ?? null,
            'open_swap_id'           => $openSwap?->id,
        ];
    }

    public function formatSwap(DutySwap $swap): array
    {
        return [
            'id'                => $swap->id,
            'chore_log_id'      => $swap->chore_log_id,
            'chore_name'        => $swap->choreLog?->chore?->chore_name ?? '-',
            'chore_icon'        => $swap->choreLog?->chore?->icon ?? '🔄',
            'duty_date'         => $swap->choreLog?->duty_date?->format('Y-m-d') ?? '-',
            'requested_by'      => $swap->requested_by,
            'requester_name'    => $swap->requester?->name ?? '-',
            'target_user_id'    => $swap->target_user_id,
            'target_user_name'  => $swap->targetUser?->name ?? '-',
            'accepted_by'       => $swap->accepted_by,
            'accepter_name'     => $swap->accepter?->name ?? '-',
            'swap_status'       => (int) $swap->swap_status,
            'swap_status_label' => $swap->swap_status_label,
            'reason'            => $swap->reason ?: '-',
            'responded_at'      => $swap->responded_at?->toIso8601String(),
        ];
    }

    private function calculateCompletionKarma($dutyDate, Carbon $completedAt): int
    {
        $dateString = $dutyDate instanceof Carbon ? $dutyDate->format('Y-m-d') : substr((string) $dutyDate, 0, 10);
        $date = Carbon::createFromFormat('Y-m-d', $dateString, self::TIMEZONE)->startOfDay();
        $completedLocal = $completedAt->copy()->setTimezone(self::TIMEZONE);

        $earlyLimit = $date->copy()->setTime(self::EARLY_BONUS_HOUR, 0, 0);
        $fineLimit = $date->copy()->setTime(self::FINE_CUTOFF_HOUR, 0, 0);

        if ($completedLocal->lessThanOrEqualTo($earlyLimit)) {
            return self::KARMA_EARLY_DONE;
        }

        if ($completedLocal->lessThanOrEqualTo($fineLimit)) {
            return self::KARMA_ON_TIME_DONE;
        }

        return 0;
    }

    private function createPenaltyAndFundEntry(ChoreLog $log, ?int $actorUserId): Penalty
    {
        $fineAmount = round((float) ($log->chore?->default_fine_amount ?? 50.00), 2);
        $choreName = $log->chore?->chore_name ?? '-';
        $fineDate = $log->duty_date?->toDateString() ?? $this->getTodayDate();

        $penalty = Penalty::create([
            'user_id'        => $log->assigned_user_id,
            'chore_log_id'   => $log->id,
            'reason'         => "Missed duty: {$choreName} ({$fineDate})",
            'amount'         => $fineAmount,
            'fine_date'      => $fineDate,
            'penalty_status' => Penalty::PENALTY_STATUS_UNPAID,
            'status'         => Penalty::STATUS_ACTIVE,
            'added_by'       => $actorUserId,
            'updated_by'     => $actorUserId,
        ]);

        CommonFund::create([
            'transaction_type'     => CommonFund::TYPE_PENALTY_INFLOW,
            'amount'               => $fineAmount,
            'reference_penalty_id' => $penalty->id,
            'transaction_date'     => $fineDate,
            'notes'                => "Auto-fine from {$choreName} ({$fineDate})",
            'logged_by'            => $actorUserId,
            'status'               => CommonFund::STATUS_ACTIVE,
            'added_by'             => $actorUserId,
            'updated_by'           => $actorUserId,
        ]);

        return $penalty;
    }

    private function reverseFineForLog(ChoreLog $log, int $actorUserId): void
    {
        $penalty = Penalty::active()->where('chore_log_id', $log->id)->first();
        if (!$penalty) {
            return;
        }

        $penalty->update([
            'status'     => Penalty::STATUS_DELETED,
            'updated_by' => $actorUserId,
        ]);

        CommonFund::active()
            ->where('reference_penalty_id', $penalty->id)
            ->update([
                'status'     => CommonFund::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);
    }

    private function storeProofFile(UploadedFile $file): string
    {
        return app(CloudStorageService::class)->storeUploadedFile(
            $file,
            'uploads/chores',
            'chore',
            ['jpg', 'jpeg', 'png', 'gif', 'pdf'],
            'Allowed file types: jpg, jpeg, png, gif, pdf.'
        );
    }

    private function deleteProofFile(string $filename): void
    {
        app(CloudStorageService::class)->deleteFile('uploads/chores', $filename);
    }
}
