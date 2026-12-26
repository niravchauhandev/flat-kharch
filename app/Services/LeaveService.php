<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\ChoreLog;
use App\Models\DutySwap;
use App\Models\Leave;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class LeaveService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        protected AppNotificationService $notificationService
    ) {}

    public function getTodayDate(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    public function getActiveMembers(): Collection
    {
        return User::where('status', 1)
            ->where('is_active', 1)
            ->orderBy('id', 'asc')
            ->get(['id', 'name', 'phone', 'avatar', 'role']);
    }

    public function getAwayUserIdsForDate(string $date): array
    {
        $normalizedDate = Carbon::parse($date, self::TIMEZONE)->toDateString();

        return Leave::approved()
            ->coversDate($normalizedDate)
            ->pluck('user_id')
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function isUserOnLeave(int $userId, string $date): bool
    {
        $normalizedDate = Carbon::parse($date, self::TIMEZONE)->toDateString();

        return Leave::approved()
            ->where('user_id', $userId)
            ->coversDate($normalizedDate)
            ->exists();
    }

    public function getAwayLeavesForDate(string $date): Collection
    {
        $normalizedDate = Carbon::parse($date, self::TIMEZONE)->toDateString();

        return Leave::approved()
            ->with('user')
            ->coversDate($normalizedDate)
            ->orderBy('user_id')
            ->get();
    }

    public function getPaginatedLeaves(array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));
        $search = trim((string) ($filters['search'] ?? ''));
        $userId = (int) ($filters['user_id'] ?? 0);
        $approvalStatus = (int) ($filters['approval_status'] ?? 0);
        $status = (int) ($filters['status'] ?? 0);
        $month = (int) ($filters['month'] ?? 0);
        $year = (int) ($filters['year'] ?? 0);

        $query = Leave::with(['user', 'approver'])
            ->notDeleted();

        if ($userId > 0) {
            $query->where('user_id', $userId);
        }

        if (in_array($approvalStatus, [Leave::APPROVAL_APPROVED, Leave::APPROVAL_PENDING, Leave::APPROVAL_REJECTED], true)) {
            $query->where('approval_status', $approvalStatus);
        }

        if (in_array($status, [Leave::STATUS_ACTIVE, Leave::STATUS_CANCELLED], true)) {
            $query->where('status', $status);
        }

        if ($month >= 1 && $month <= 12 && $year >= 2020) {
            $monthStart = Carbon::create($year, $month, 1, 0, 0, 0, self::TIMEZONE)->toDateString();
            $monthEnd = Carbon::create($year, $month, 1, 0, 0, 0, self::TIMEZONE)->endOfMonth()->toDateString();

            $query->whereDate('start_date', '<=', $monthEnd)
                ->whereDate('end_date', '>=', $monthStart);
        } elseif ($year >= 2020) {
            $yearStart = Carbon::create($year, 1, 1, 0, 0, 0, self::TIMEZONE)->toDateString();
            $yearEnd = Carbon::create($year, 12, 31, 0, 0, 0, self::TIMEZONE)->toDateString();

            $query->whereDate('start_date', '<=', $yearEnd)
                ->whereDate('end_date', '>=', $yearStart);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('destination', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        return $query
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function getSummary(?string $referenceDate = null): array
    {
        $today = $referenceDate
            ? Carbon::parse($referenceDate, self::TIMEZONE)->toDateString()
            : $this->getTodayDate();

        $members = $this->getActiveMembers();
        $totalMembers = $members->count();
        $activeMemberIds = $members->pluck('id')->map(fn($id) => (int) $id)->all();

        $awayTodayIds = array_values(array_intersect(
            $this->getAwayUserIdsForDate($today),
            $activeMemberIds
        ));

        $awayTodayCount = count($awayTodayIds);
        $presentTodayCount = max(0, $totalMembers - $awayTodayCount);

        $upcomingCount = Leave::approved()
            ->whereDate('start_date', '>', $today)
            ->count();

        $pendingCount = Leave::active()
            ->where('approval_status', Leave::APPROVAL_PENDING)
            ->count();

        return [
            'today_date'      => $today,
            'total_members'   => $totalMembers,
            'present_today'   => $presentTodayCount,
            'away_today'      => $awayTodayCount,
            'upcoming_count'  => $upcomingCount,
            'pending_count'   => $pendingCount,
            'away_today_ids'  => $awayTodayIds,
        ];
    }

    public function getOccupancyCalendar(int $month, int $year): array
    {
        $month = max(1, min(12, $month));
        $year = max(2020, min(2100, $year));

        $startOfMonth = Carbon::create($year, $month, 1, 0, 0, 0, self::TIMEZONE)->startOfDay();
        $endOfMonth = $startOfMonth->copy()->endOfMonth()->startOfDay();
        $daysInMonth = $startOfMonth->daysInMonth;

        $members = $this->getActiveMembers();
        $totalMembers = $members->count();
        $memberMap = $members->keyBy('id');

        $leaves = Leave::approved()
            ->whereDate('start_date', '<=', $endOfMonth->toDateString())
            ->whereDate('end_date', '>=', $startOfMonth->toDateString())
            ->get(['id', 'user_id', 'start_date', 'end_date', 'destination', 'reason']);

        $days = [];
        $todayString = $this->getTodayDate();

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $cursor = $startOfMonth->copy()->day($day);
            $dateString = $cursor->toDateString();

            $awayIds = [];
            $awayMembers = [];

            foreach ($leaves as $leave) {
                $leaveStart = $leave->start_date->toDateString();
                $leaveEnd = $leave->end_date->toDateString();

                if ($dateString >= $leaveStart && $dateString <= $leaveEnd) {
                    $uid = (int) $leave->user_id;
                    if (!isset($memberMap[$uid]) || in_array($uid, $awayIds, true)) {
                        continue;
                    }

                    $awayIds[] = $uid;
                    $awayMembers[] = [
                        'id'          => $uid,
                        'name'        => $memberMap[$uid]->name ?: '-',
                        'destination' => $leave->destination ?: '-',
                    ];
                }
            }

            $presentMembers = [];
            foreach ($members as $member) {
                if (!in_array((int) $member->id, $awayIds, true)) {
                    $presentMembers[] = [
                        'id'   => (int) $member->id,
                        'name' => $member->name ?: '-',
                    ];
                }
            }

            $days[] = [
                'date'            => $dateString,
                'day'             => $day,
                'weekday'         => $cursor->dayOfWeekIso,
                'is_today'        => $dateString === $todayString,
                'total_members'   => $totalMembers,
                'present_count'   => count($presentMembers),
                'away_count'      => count($awayMembers),
                'away_members'    => $awayMembers,
                'present_members' => $presentMembers,
            ];
        }

        return [
            'month'                => $month,
            'year'                 => $year,
            'month_label'          => $startOfMonth->format('F Y'),
            'first_day_weekday'    => $startOfMonth->dayOfWeekIso,
            'total_members'        => $totalMembers,
            'days'                 => $days,
        ];
    }

    public function createLeave(array $data, int $actorUserId, bool $isAdmin): Leave
    {
        $targetUserId = $isAdmin && !empty($data['user_id'])
            ? (int) $data['user_id']
            : $actorUserId;

        if (!$isAdmin && $targetUserId !== $actorUserId) {
            throw new Exception('You can only mark away dates for yourself.');
        }

        $member = User::where('status', 1)->where('is_active', 1)->find($targetUserId);
        if (!$member) {
            throw new Exception('Selected flatmate is invalid or inactive.');
        }

        $startDate = Carbon::parse($data['start_date'], self::TIMEZONE)->toDateString();
        $endDate = Carbon::parse($data['end_date'], self::TIMEZONE)->toDateString();

        if ($endDate < $startDate) {
            throw new Exception('End date cannot be earlier than start date.');
        }

        $this->assertNoOverlap($targetUserId, $startDate, $endDate, null);

        $destination = isset($data['destination']) && trim((string) $data['destination']) !== ''
            ? trim((string) $data['destination'])
            : null;
        $reason = isset($data['reason']) && trim((string) $data['reason']) !== ''
            ? trim((string) $data['reason'])
            : null;

        $now = Carbon::now(self::TIMEZONE);

        DB::beginTransaction();
        try {
            $leave = Leave::create([
                'user_id'         => $targetUserId,
                'start_date'      => $startDate,
                'end_date'        => $endDate,
                'destination'     => $destination,
                'reason'          => $reason,
                'approval_status' => Leave::APPROVAL_APPROVED,
                'approved_by'     => $actorUserId,
                'approved_at'     => $now,
                'status'          => Leave::STATUS_ACTIVE,
                'added_by'        => $actorUserId,
                'updated_by'      => $actorUserId,
            ]);

            $this->reconcilePendingChoresIfActive($leave, $actorUserId);

            DB::commit();

            return $leave->fresh(['user', 'approver']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function updateLeave(int $leaveId, array $data, int $actorUserId, bool $isAdmin): Leave
    {
        $leave = Leave::notDeleted()->findOrFail($leaveId);

        if (!$isAdmin && (int) $leave->user_id !== $actorUserId) {
            throw new Exception('You can only edit your own away entries.');
        }

        if ((int) $leave->status === Leave::STATUS_CANCELLED) {
            throw new Exception('Cancelled away entries cannot be edited.');
        }

        $startDate = !empty($data['start_date'])
            ? Carbon::parse($data['start_date'], self::TIMEZONE)->toDateString()
            : $leave->start_date->toDateString();
        $endDate = !empty($data['end_date'])
            ? Carbon::parse($data['end_date'], self::TIMEZONE)->toDateString()
            : $leave->end_date->toDateString();

        if ($endDate < $startDate) {
            throw new Exception('End date cannot be earlier than start date.');
        }

        $this->assertNoOverlap((int) $leave->user_id, $startDate, $endDate, $leave->id);

        $destination = array_key_exists('destination', $data)
            ? (trim((string) ($data['destination'] ?? '')) !== '' ? trim((string) $data['destination']) : null)
            : $leave->destination;
        $reason = array_key_exists('reason', $data)
            ? (trim((string) ($data['reason'] ?? '')) !== '' ? trim((string) $data['reason']) : null)
            : $leave->reason;

        DB::beginTransaction();
        try {
            $leave->update([
                'start_date'  => $startDate,
                'end_date'    => $endDate,
                'destination' => $destination,
                'reason'      => $reason,
                'updated_by'  => $actorUserId,
            ]);

            if ((int) $leave->approval_status === Leave::APPROVAL_APPROVED) {
                $this->reconcilePendingChoresIfActive($leave, $actorUserId);
            }

            DB::commit();

            return $leave->fresh(['user', 'approver']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function cancelLeave(int $leaveId, int $actorUserId, bool $isAdmin): Leave
    {
        $leave = Leave::notDeleted()->findOrFail($leaveId);

        if (!$isAdmin && (int) $leave->user_id !== $actorUserId) {
            throw new Exception('You can only cancel your own away entries.');
        }

        if ((int) $leave->status === Leave::STATUS_CANCELLED) {
            throw new Exception('This away entry is already cancelled.');
        }

        DB::beginTransaction();
        try {
            $leave->update([
                'status'     => Leave::STATUS_CANCELLED,
                'updated_by' => $actorUserId,
            ]);

            DB::commit();

            return $leave->fresh(['user', 'approver']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function approveLeave(int $leaveId, int $adminUserId): Leave
    {
        $leave = Leave::active()->findOrFail($leaveId);
        $now = Carbon::now(self::TIMEZONE);

        DB::beginTransaction();
        try {
            $leave->update([
                'approval_status' => Leave::APPROVAL_APPROVED,
                'approved_by'     => $adminUserId,
                'approved_at'     => $now,
                'updated_by'      => $adminUserId,
            ]);

            $this->reconcilePendingChoresIfActive($leave, $adminUserId);

            $this->notificationService->createNotification([
                'user_id'           => $leave->user_id,
                'notification_type' => AppNotification::TYPE_LEAVE_UPDATE,
                'title'             => 'Away Mode Approved',
                'message'           => "Your away dates ({$leave->start_date->toDateString()} to {$leave->end_date->toDateString()}) are approved.",
                'action_url'        => '/leave',
                'reference_date'    => $leave->start_date->toDateString(),
                'reference_id'      => $leave->id,
            ], $adminUserId);

            DB::commit();

            return $leave->fresh(['user', 'approver']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function rejectLeave(int $leaveId, int $adminUserId): Leave
    {
        $leave = Leave::active()->findOrFail($leaveId);
        $now = Carbon::now(self::TIMEZONE);

        DB::beginTransaction();
        try {
            $leave->update([
                'approval_status' => Leave::APPROVAL_REJECTED,
                'approved_by'     => $adminUserId,
                'approved_at'     => $now,
                'updated_by'      => $adminUserId,
            ]);

            $this->notificationService->createNotification([
                'user_id'           => $leave->user_id,
                'notification_type' => AppNotification::TYPE_LEAVE_UPDATE,
                'title'             => 'Away Mode Rejected',
                'message'           => "Your away dates ({$leave->start_date->toDateString()} to {$leave->end_date->toDateString()}) were rejected by Admin.",
                'action_url'        => '/leave',
                'reference_date'    => $leave->start_date->toDateString(),
                'reference_id'      => $leave->id,
            ], $adminUserId);

            DB::commit();

            return $leave->fresh(['user', 'approver']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function deleteLeave(int $leaveId, int $actorUserId, bool $isAdmin): bool
    {
        $leave = Leave::notDeleted()->findOrFail($leaveId);

        if (!$isAdmin && (int) $leave->user_id !== $actorUserId) {
            throw new Exception('You can only delete your own away entries.');
        }

        DB::beginTransaction();
        try {
            $leave->update([
                'status'     => Leave::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            DB::commit();

            return true;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    private function assertNoOverlap(int $userId, string $startDate, string $endDate, ?int $excludeLeaveId): void
    {
        $query = Leave::active()
            ->where('user_id', $userId)
            ->whereIn('approval_status', [Leave::APPROVAL_APPROVED, Leave::APPROVAL_PENDING])
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate);

        if ($excludeLeaveId !== null) {
            $query->where('id', '!=', $excludeLeaveId);
        }

        if ($query->exists()) {
            throw new Exception('Selected dates overlap with an existing active away entry for this flatmate.');
        }
    }

    private function reconcilePendingChoresIfActive(Leave $leave, int $actorUserId): void
    {
        $startDate = $leave->start_date->toDateString();
        $endDate = $leave->end_date->toDateString();

        $pendingLogs = ChoreLog::active()
            ->with('chore')
            ->where('assigned_user_id', $leave->user_id)
            ->where('duty_status', ChoreLog::DUTY_STATUS_PENDING)
            ->whereDate('duty_date', '>=', $startDate)
            ->whereDate('duty_date', '<=', $endDate)
            ->get();

        if ($pendingLogs->isEmpty()) {
            return;
        }

        $allMembers = $this->getActiveMembers();

        foreach ($pendingLogs as $log) {
            $dutyDate = $log->duty_date->toDateString();
            $awayIds = $this->getAwayUserIdsForDate($dutyDate);
            $presentMembers = $allMembers
                ->reject(fn(User $member) => in_array((int) $member->id, $awayIds, true))
                ->values();

            if ($presentMembers->isEmpty()) {
                $existingNote = trim((string) ($log->notes ?? ''));
                $awayNote = 'Assigned roommate marked away — fine skipped';
                $log->update([
                    'notes'      => $existingNote !== '' ? "{$existingNote} | {$awayNote}" : $awayNote,
                    'updated_by' => $actorUserId,
                ]);
                continue;
            }

            $replacement = $presentMembers->get($log->id % $presentMembers->count());
            $oldUserId = (int) $log->assigned_user_id;

            $log->update([
                'assigned_user_id'     => $replacement->id,
                'swapped_with_user_id' => $oldUserId,
                'notes'                => 'Auto-reassigned (previous roommate marked away)',
                'updated_by'           => $actorUserId,
            ]);

            DutySwap::active()
                ->where('chore_log_id', $log->id)
                ->where('swap_status', DutySwap::SWAP_STATUS_OPEN)
                ->update([
                    'swap_status'  => DutySwap::SWAP_STATUS_CANCELLED,
                    'responded_at' => Carbon::now(self::TIMEZONE),
                    'updated_by'   => $actorUserId,
                ]);

            $choreName = $log->chore?->chore_name ?? '-';
            $this->notificationService->createNotification([
                'user_id'           => $replacement->id,
                'notification_type' => AppNotification::TYPE_DUTY_SWAP,
                'title'             => 'Chore Reassigned',
                'message'           => "You are assigned \"{$choreName}\" on {$dutyDate} because the previous roommate is away.",
                'action_url'        => '/chores',
                'reference_date'    => $dutyDate,
                'reference_id'      => $log->id,
            ], $actorUserId);
        }
    }
}
