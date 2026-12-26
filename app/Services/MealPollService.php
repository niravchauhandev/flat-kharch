<?php

namespace App\Services;

use App\Models\MealPoll;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class MealPollService
{
    public const POLL_TIMEZONE = 'Asia/Kolkata';
    public const LUNCH_CUTOFF_TIME = '10:00';
    public const DINNER_CUTOFF_TIME = '18:00';

    public function __construct(protected LeaveService $leaveService) {}

    public function getTodayDate(): string
    {
        return Carbon::now(self::POLL_TIMEZONE)->toDateString();
    }

    public function getActiveMembers(): Collection
    {
        return User::where('status', 1)
            ->where('is_active', 1)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'phone']);
    }

    public function getCutoffAt(string $date, int $mealType): Carbon
    {
        $normalizedDate = Carbon::parse($date, self::POLL_TIMEZONE)->toDateString();
        $time = $mealType === MealPoll::MEAL_TYPE_LUNCH
            ? self::LUNCH_CUTOFF_TIME
            : self::DINNER_CUTOFF_TIME;

        return Carbon::createFromFormat('Y-m-d H:i', "{$normalizedDate} {$time}", self::POLL_TIMEZONE);
    }

    public function isSlotLocked(string $date, int $mealType): bool
    {
        $normalizedDate = Carbon::parse($date, self::POLL_TIMEZONE)->toDateString();

        $hasLockedRow = MealPoll::active()
            ->forDate($normalizedDate)
            ->forMealType($mealType)
            ->where('lock_status', MealPoll::LOCK_STATUS_LOCKED)
            ->exists();

        if ($hasLockedRow) {
            return true;
        }

        $cutoffAt = $this->getCutoffAt($normalizedDate, $mealType);
        return Carbon::now(self::POLL_TIMEZONE)->greaterThanOrEqualTo($cutoffAt);
    }

    public function getLivePollBoard(string $date, int $authUserId): array
    {
        $normalizedDate = Carbon::parse($date, self::POLL_TIMEZONE)->toDateString();
        $members = $this->getActiveMembers();

        $polls = MealPoll::with(['user', 'lockedByUser'])
            ->active()
            ->forDate($normalizedDate)
            ->get();

        return [
            'poll_date'   => $normalizedDate,
            'timezone'    => self::POLL_TIMEZONE,
            'server_time' => Carbon::now(self::POLL_TIMEZONE)->toIso8601String(),
            'slots'       => [
                'lunch'  => $this->buildSlotSummary($normalizedDate, MealPoll::MEAL_TYPE_LUNCH, $members, $polls, $authUserId),
                'dinner' => $this->buildSlotSummary($normalizedDate, MealPoll::MEAL_TYPE_DINNER, $members, $polls, $authUserId),
            ],
        ];
    }

    private function buildSlotSummary(
        string $date,
        int $mealType,
        Collection $members,
        Collection $polls,
        int $authUserId
    ): array {
        $slotPolls = $polls
            ->where('meal_type', $mealType)
            ->keyBy('user_id');

        $cutoffAt = $this->getCutoffAt($date, $mealType);
        $hasManualOrCronLock = $slotPolls->contains(fn(MealPoll $poll) => (int) $poll->lock_status === MealPoll::LOCK_STATUS_LOCKED);
        $isPastCutoff = Carbon::now(self::POLL_TIMEZONE)->greaterThanOrEqualTo($cutoffAt);
        $isLocked = $hasManualOrCronLock || $isPastCutoff;

        $eatingMembers = [];
        $outMembers = [];
        $fastingMembers = [];
        $pendingMembers = [];
        $awayUserIds = $this->leaveService->getAwayUserIdsForDate($date);

        foreach ($members as $member) {
            $poll = $slotPolls->get($member->id);
            $isAway = in_array((int) $member->id, $awayUserIds, true);

            $entry = [
                'user_id'           => $member->id,
                'member_name'       => $member->name ?: '-',
                'phone'             => $member->phone ?: '-',
                'poll_id'           => $poll?->id,
                'is_away'           => $isAway,
                'meal_status'       => $poll ? (int) $poll->meal_status : ($isAway ? MealPoll::MEAL_STATUS_OUT : null),
                'meal_status_label' => $poll ? $poll->meal_status_label : ($isAway ? 'Away (Auto-Out)' : 'Pending'),
                'lock_status'       => $poll ? (int) $poll->lock_status : ($isLocked ? MealPoll::LOCK_STATUS_LOCKED : MealPoll::LOCK_STATUS_OPEN),
                'override_flag'     => $poll ? (int) $poll->override_flag : MealPoll::OVERRIDE_NORMAL,
                'override_label'    => $poll ? $poll->override_label : ($isAway ? 'Away Mode' : 'Normal'),
                'notes'             => $poll?->notes,
                'updated_at'        => $poll?->updated_at?->toIso8601String(),
            ];

            if (!$poll) {
                if ($isAway) {
                    $outMembers[] = $entry;
                } else {
                    $pendingMembers[] = $entry;
                }
                continue;
            }

            match ((int) $poll->meal_status) {
                MealPoll::MEAL_STATUS_EATING  => $eatingMembers[] = $entry,
                MealPoll::MEAL_STATUS_OUT     => $outMembers[] = $entry,
                MealPoll::MEAL_STATUS_FASTING => $fastingMembers[] = $entry,
                default                       => $pendingMembers[] = $entry,
            };
        }

        $myPoll = $slotPolls->get($authUserId);
        $lockedPoll = $slotPolls->first(fn(MealPoll $poll) => $poll->locked_at !== null);

        return [
            'meal_type'         => $mealType,
            'meal_type_label'   => $mealType === MealPoll::MEAL_TYPE_LUNCH ? 'Lunch' : 'Dinner',
            'cutoff_label'      => $cutoffAt->format('h:i A'),
            'cutoff_at_iso'     => $cutoffAt->toIso8601String(),
            'lock_status'       => $isLocked ? MealPoll::LOCK_STATUS_LOCKED : MealPoll::LOCK_STATUS_OPEN,
            'lock_status_label' => $isLocked ? 'Locked' : 'Open',
            'locked_at'         => $lockedPoll?->locked_at?->toIso8601String(),
            'locked_by_name'    => $lockedPoll?->lockedByUser?->name ?? ($isLocked && $isPastCutoff && !$lockedPoll?->locked_by ? 'Auto Schedule' : '-'),
            'counts'            => [
                'total_members' => $members->count(),
                'eating'        => count($eatingMembers),
                'out'           => count($outMembers),
                'fasting'       => count($fastingMembers),
                'pending'       => count($pendingMembers),
            ],
            'members'           => [
                'eating'  => $eatingMembers,
                'out'     => $outMembers,
                'fasting' => $fastingMembers,
                'pending' => $pendingMembers,
            ],
            'my_vote'           => $myPoll ? [
                'poll_id'           => $myPoll->id,
                'meal_status'       => (int) $myPoll->meal_status,
                'meal_status_label' => $myPoll->meal_status_label,
                'override_flag'     => (int) $myPoll->override_flag,
                'override_label'    => $myPoll->override_label,
                'notes'             => $myPoll->notes,
                'lock_status'       => (int) $myPoll->lock_status,
            ] : null,
        ];
    }

    public function getPaginatedHistory(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));
        $search = trim((string) ($filters['search'] ?? ''));
        $mealType = (int) ($filters['meal_type'] ?? 0);
        $mealStatus = (int) ($filters['meal_status'] ?? 0);
        $lockStatus = (int) ($filters['lock_status'] ?? 0);
        $userId = (int) ($filters['user_id'] ?? 0);
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));

        $query = MealPoll::with(['user', 'lockedByUser', 'updater'])
            ->where('status', '!=', MealPoll::STATUS_DELETED);

        if (in_array($mealType, [MealPoll::MEAL_TYPE_LUNCH, MealPoll::MEAL_TYPE_DINNER], true)) {
            $query->where('meal_type', $mealType);
        }

        if (in_array($mealStatus, [MealPoll::MEAL_STATUS_EATING, MealPoll::MEAL_STATUS_OUT, MealPoll::MEAL_STATUS_FASTING], true)) {
            $query->where('meal_status', $mealStatus);
        }

        if (in_array($lockStatus, [MealPoll::LOCK_STATUS_OPEN, MealPoll::LOCK_STATUS_LOCKED], true)) {
            $query->where('lock_status', $lockStatus);
        }

        if ($userId > 0) {
            $query->where('user_id', $userId);
        }

        if ($dateFrom !== '') {
            $query->whereDate('poll_date', '>=', Carbon::parse($dateFrom, self::POLL_TIMEZONE)->toDateString());
        }

        if ($dateTo !== '') {
            $query->whereDate('poll_date', '<=', Carbon::parse($dateTo, self::POLL_TIMEZONE)->toDateString());
        }

        if ($search !== '') {
            $query->where(function ($searchQuery) use ($search) {
                $searchQuery->where('notes', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        return $query
            ->orderByDesc('poll_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function submitVote(array $data, int $actorUserId): MealPoll
    {
        $pollDate = Carbon::parse($data['poll_date'] ?? $this->getTodayDate(), self::POLL_TIMEZONE)->toDateString();
        $mealType = (int) $data['meal_type'];
        $mealStatus = (int) $data['meal_status'];
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null;

        if ($this->isSlotLocked($pollDate, $mealType)) {
            $label = $mealType === MealPoll::MEAL_TYPE_LUNCH ? 'Lunch' : 'Dinner';
            throw new Exception("{$label} poll for {$pollDate} is locked. Only admin can override now.");
        }

        DB::beginTransaction();
        try {
            $poll = MealPoll::where('user_id', $actorUserId)
                ->whereDate('poll_date', $pollDate)
                ->where('meal_type', $mealType)
                ->first();

            if ($poll) {
                if ((int) $poll->status !== MealPoll::STATUS_DELETED && (int) $poll->lock_status === MealPoll::LOCK_STATUS_LOCKED) {
                    throw new Exception('This meal poll entry is already locked.');
                }

                $poll->update([
                    'meal_status'   => $mealStatus,
                    'lock_status'   => MealPoll::LOCK_STATUS_OPEN,
                    'locked_at'     => null,
                    'locked_by'     => null,
                    'override_flag' => MealPoll::OVERRIDE_NORMAL,
                    'notes'         => $notes,
                    'status'        => MealPoll::STATUS_ACTIVE,
                    'updated_by'    => $actorUserId,
                ]);
            } else {
                $poll = MealPoll::create([
                    'user_id'       => $actorUserId,
                    'poll_date'     => $pollDate,
                    'meal_type'     => $mealType,
                    'meal_status'   => $mealStatus,
                    'lock_status'   => MealPoll::LOCK_STATUS_OPEN,
                    'override_flag' => MealPoll::OVERRIDE_NORMAL,
                    'notes'         => $notes,
                    'status'        => MealPoll::STATUS_ACTIVE,
                    'added_by'      => $actorUserId,
                    'updated_by'    => $actorUserId,
                ]);
            }

            DB::commit();
            return $poll->fresh(['user', 'lockedByUser', 'updater']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function overrideVote(array $data, int $adminUserId): MealPoll
    {
        $targetUserId = (int) $data['user_id'];
        $pollDate = Carbon::parse($data['poll_date'] ?? $this->getTodayDate(), self::POLL_TIMEZONE)->toDateString();
        $mealType = (int) $data['meal_type'];
        $mealStatus = (int) $data['meal_status'];
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null;

        $isSlotLocked = $this->isSlotLocked($pollDate, $mealType);

        DB::beginTransaction();
        try {
            $poll = MealPoll::where('user_id', $targetUserId)
                ->whereDate('poll_date', $pollDate)
                ->where('meal_type', $mealType)
                ->first();

            $lockStatus = $isSlotLocked ? MealPoll::LOCK_STATUS_LOCKED : MealPoll::LOCK_STATUS_OPEN;
            $lockedAt = $isSlotLocked ? ($poll?->locked_at ?? Carbon::now(self::POLL_TIMEZONE)) : null;
            $lockedBy = $isSlotLocked ? ($poll?->locked_by ?? $adminUserId) : null;

            if ($poll) {
                $poll->update([
                    'meal_status'   => $mealStatus,
                    'lock_status'   => $lockStatus,
                    'locked_at'     => $lockedAt,
                    'locked_by'     => $lockedBy,
                    'override_flag' => MealPoll::OVERRIDE_ADMIN,
                    'notes'         => $notes,
                    'status'        => MealPoll::STATUS_ACTIVE,
                    'updated_by'    => $adminUserId,
                ]);
            } else {
                $poll = MealPoll::create([
                    'user_id'       => $targetUserId,
                    'poll_date'     => $pollDate,
                    'meal_type'     => $mealType,
                    'meal_status'   => $mealStatus,
                    'lock_status'   => $lockStatus,
                    'locked_at'     => $lockedAt,
                    'locked_by'     => $lockedBy,
                    'override_flag' => MealPoll::OVERRIDE_ADMIN,
                    'notes'         => $notes,
                    'status'        => MealPoll::STATUS_ACTIVE,
                    'added_by'      => $adminUserId,
                    'updated_by'    => $adminUserId,
                ]);
            }

            DB::commit();
            return $poll->fresh(['user', 'lockedByUser', 'updater']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function lockMealPoll(string $date, int $mealType, ?int $lockedBy = null): array
    {
        $normalizedDate = Carbon::parse($date, self::POLL_TIMEZONE)->toDateString();

        if (!in_array($mealType, [MealPoll::MEAL_TYPE_LUNCH, MealPoll::MEAL_TYPE_DINNER], true)) {
            throw new Exception('Invalid meal type provided.');
        }

        DB::beginTransaction();
        try {
            $now = Carbon::now(self::POLL_TIMEZONE);

            $lockedCount = MealPoll::active()
                ->forDate($normalizedDate)
                ->forMealType($mealType)
                ->where('lock_status', MealPoll::LOCK_STATUS_OPEN)
                ->update([
                    'lock_status' => MealPoll::LOCK_STATUS_LOCKED,
                    'locked_at'   => $now,
                    'locked_by'   => $lockedBy,
                    'updated_by'  => $lockedBy,
                    'updated_at'  => $now,
                ]);

            DB::commit();

            $members = $this->getActiveMembers();
            $polls = MealPoll::active()
                ->forDate($normalizedDate)
                ->forMealType($mealType)
                ->get();
            $awayUserIds = $this->leaveService->getAwayUserIdsForDate($normalizedDate);
            $votedUserIds = $polls->pluck('user_id')->map(fn($id) => (int) $id)->all();
            $unvotedAwayCount = $members
                ->filter(fn($member) => in_array((int) $member->id, $awayUserIds, true) && !in_array((int) $member->id, $votedUserIds, true))
                ->count();

            $eatingCount = $polls->where('meal_status', MealPoll::MEAL_STATUS_EATING)->count();
            $outCount = $polls->where('meal_status', MealPoll::MEAL_STATUS_OUT)->count() + $unvotedAwayCount;
            $fastingCount = $polls->where('meal_status', MealPoll::MEAL_STATUS_FASTING)->count();
            $pendingCount = max(0, $members->count() - $polls->count() - $unvotedAwayCount);

            return [
                'poll_date'     => $normalizedDate,
                'meal_type'     => $mealType,
                'meal_label'    => $mealType === MealPoll::MEAL_TYPE_LUNCH ? 'Lunch' : 'Dinner',
                'newly_locked'  => $lockedCount,
                'total_members' => $members->count(),
                'eating'        => $eatingCount,
                'out'           => $outCount,
                'fasting'       => $fastingCount,
                'pending'       => $pendingCount,
                'locked_at'     => $now->toIso8601String(),
            ];
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function deletePoll(int $pollId, int $actorUserId): void
    {
        DB::beginTransaction();
        try {
            $poll = MealPoll::where('status', '!=', MealPoll::STATUS_DELETED)->findOrFail($pollId);
            $poll->update([
                'status'     => MealPoll::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function buildCookSummary(string $date, int $mealType, int $authUserId): array
    {
        $board = $this->getLivePollBoard($date, $authUserId);
        $slot = $mealType === MealPoll::MEAL_TYPE_LUNCH
            ? $board['slots']['lunch']
            : $board['slots']['dinner'];

        $formattedDate = Carbon::parse($board['poll_date'], self::POLL_TIMEZONE)->format('d M Y');
        $eatingNames = collect($slot['members']['eating'])->pluck('member_name')->implode(', ');
        $outNames = collect($slot['members']['out'])->pluck('member_name')->implode(', ');
        $fastingNames = collect($slot['members']['fasting'])->pluck('member_name')->implode(', ');
        $pendingNames = collect($slot['members']['pending'])->pluck('member_name')->implode(', ');

        $lines = [
            "Flat-Kharch {$slot['meal_type_label']} Headcount ({$formattedDate})",
            "Status: {$slot['lock_status_label']} (Cutoff: {$slot['cutoff_label']})",
            "Eating: {$slot['counts']['eating']}" . ($eatingNames !== '' ? " ({$eatingNames})" : ''),
            "Out: {$slot['counts']['out']}" . ($outNames !== '' ? " ({$outNames})" : ''),
        ];

        if ($slot['counts']['fasting'] > 0) {
            $lines[] = "Fasting: {$slot['counts']['fasting']} ({$fastingNames})";
        }

        if ($slot['counts']['pending'] > 0) {
            $lines[] = "Pending: {$slot['counts']['pending']} ({$pendingNames})";
        }

        $message = implode("\n", $lines);

        return [
            'poll_date'    => $board['poll_date'],
            'meal_type'    => $mealType,
            'message'      => $message,
            'whatsapp_url' => 'https://wa.me/?text=' . rawurlencode($message),
            'counts'       => $slot['counts'],
        ];
    }
}
