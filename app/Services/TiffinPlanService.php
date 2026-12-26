<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\TiffinOrder;
use App\Models\TiffinPlan;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class TiffinPlanService
{
    public const TIMEZONE = 'Asia/Kolkata';
    public const DECISION_START_TIME = '20:00';
    public const URGENT_REMINDER_TIME = '20:30';
    public const LOCK_CUTOFF_TIME = '21:00';
    public const DEFAULT_READY_BY_TIME = '08:00';

    public function __construct(
        protected AppNotificationService $notificationService,
        protected LeaveService $leaveService
    ) {}

    public function getTomorrowDate(): string
    {
        return Carbon::now(self::TIMEZONE)->addDay()->toDateString();
    }

    public function getActiveMembers(): Collection
    {
        return User::where('status', 1)
            ->where('is_active', 1)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'phone']);
    }

    public function getCutoffAt(string $planDate): Carbon
    {
        $previousDate = Carbon::parse($planDate, self::TIMEZONE)->subDay()->toDateString();
        return Carbon::createFromFormat('Y-m-d H:i', "{$previousDate} " . self::LOCK_CUTOFF_TIME, self::TIMEZONE);
    }

    public function getDecisionWindowStartAt(string $planDate): Carbon
    {
        $previousDate = Carbon::parse($planDate, self::TIMEZONE)->subDay()->toDateString();
        return Carbon::createFromFormat('Y-m-d H:i', "{$previousDate} " . self::DECISION_START_TIME, self::TIMEZONE);
    }

    public function isPlanLocked(string $planDate, ?TiffinPlan $plan = null): bool
    {
        if ($plan && (int) $plan->lock_status === TiffinPlan::LOCK_STATUS_LOCKED) {
            return true;
        }

        $cutoffAt = $this->getCutoffAt($planDate);
        return Carbon::now(self::TIMEZONE)->greaterThanOrEqualTo($cutoffAt);
    }

    public function getBoard(string $planDate, int $authUserId): array
    {
        $normalizedDate = Carbon::parse($planDate, self::TIMEZONE)->toDateString();
        $cutoffAt = $this->getCutoffAt($normalizedDate);
        $decisionStartAt = $this->getDecisionWindowStartAt($normalizedDate);
        $members = $this->getActiveMembers();

        $plan = TiffinPlan::with([
            'soakAssignedUser',
            'soakedByUser',
            'lockedByUser',
            'orders' => function ($query) {
                $query->where('status', TiffinOrder::STATUS_ACTIVE)->with('user');
            },
        ])
            ->active()
            ->whereDate('plan_date', $normalizedDate)
            ->first();

        $isLocked = $this->isPlanLocked($normalizedDate, $plan);
        $ordersByUser = $plan ? $plan->orders->keyBy('user_id') : collect();
        $awayUserIds = $this->leaveService->getAwayUserIdsForDate($normalizedDate);

        $neededMembers = [];
        $skipMembers = [];
        $myOrder = null;

        foreach ($members as $member) {
            $order = $ordersByUser->get($member->id);
            $isAway = in_array((int) $member->id, $awayUserIds, true);

            if (!$order && !$isAway) {
                continue;
            }

            $entry = [
                'order_id'           => $order?->id,
                'user_id'            => $member->id,
                'member_name'        => $member->name ?: '-',
                'phone'              => $member->phone ?: '-',
                'is_away'            => $isAway,
                'order_status'       => $order ? (int) $order->order_status : TiffinOrder::ORDER_STATUS_SKIP,
                'order_status_label' => $order ? $order->order_status_label : 'Away (Auto-Skip)',
                'override_flag'      => $order ? (int) $order->override_flag : TiffinOrder::OVERRIDE_NORMAL,
                'override_label'     => $order ? $order->override_label : 'Away Mode',
                'notes'              => $order?->notes,
            ];

            if ((int) $member->id === $authUserId) {
                $myOrder = $entry;
            }

            if ((int) $entry['order_status'] === TiffinOrder::ORDER_STATUS_NEEDED) {
                $neededMembers[] = $entry;
            } else {
                $skipMembers[] = $entry;
            }
        }

        return [
            'plan_date'             => $normalizedDate,
            'decision_start_label'  => $decisionStartAt->format('d M Y, h:i A'),
            'cutoff_label'          => $cutoffAt->format('d M Y, h:i A'),
            'cutoff_at_iso'         => $cutoffAt->toIso8601String(),
            'lock_status'           => $isLocked ? TiffinPlan::LOCK_STATUS_LOCKED : TiffinPlan::LOCK_STATUS_OPEN,
            'lock_status_label'     => $isLocked ? 'Locked' : 'Open',
            'plan'                  => $plan ? $this->formatPlan($plan) : null,
            'counts'                => [
                'needed' => count($neededMembers),
                'skip'   => count($skipMembers),
            ],
            'members'               => [
                'needed' => $neededMembers,
                'skip'   => $skipMembers,
            ],
            'my_order'              => $myOrder,
        ];
    }

    public function getPaginatedHistory(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));
        $search = trim((string) ($filters['search'] ?? ''));
        $needsSoaking = (int) ($filters['needs_soaking'] ?? 0);
        $soakStatus = (int) ($filters['soak_status'] ?? 0);
        $lockStatus = (int) ($filters['lock_status'] ?? 0);
        $assignedUserId = (int) ($filters['soak_assigned_user_id'] ?? 0);

        $query = TiffinPlan::with([
            'soakAssignedUser',
            'soakedByUser',
            'lockedByUser',
            'orders' => function ($orderQuery) {
                $orderQuery->where('status', TiffinOrder::STATUS_ACTIVE);
            },
        ])->where('status', '!=', TiffinPlan::STATUS_DELETED);

        if (in_array($needsSoaking, [TiffinPlan::NEEDS_SOAKING_NO, TiffinPlan::NEEDS_SOAKING_YES], true)) {
            $query->where('needs_soaking', $needsSoaking);
        }

        if (in_array($soakStatus, [TiffinPlan::SOAK_STATUS_NOT_REQUIRED, TiffinPlan::SOAK_STATUS_PENDING, TiffinPlan::SOAK_STATUS_SOAKED], true)) {
            $query->where('soak_status', $soakStatus);
        }

        if (in_array($lockStatus, [TiffinPlan::LOCK_STATUS_OPEN, TiffinPlan::LOCK_STATUS_LOCKED], true)) {
            $query->where('lock_status', $lockStatus);
        }

        if ($assignedUserId > 0) {
            $query->where('soak_assigned_user_id', $assignedUserId);
        }

        if ($search !== '') {
            $query->where(function ($searchQuery) use ($search) {
                $searchQuery->where('menu_name', 'like', "%{$search}%")
                    ->orWhere('soak_item_name', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('soakAssignedUser', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        return $query
            ->orderByDesc('plan_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function savePlan(array $data, int $actorUserId, bool $canOverrideLock = false): TiffinPlan
    {
        $planDate = Carbon::parse($data['plan_date'] ?? $this->getTomorrowDate(), self::TIMEZONE)->toDateString();
        $menuName = trim((string) ($data['menu_name'] ?? ''));
        $readyByTime = trim((string) ($data['ready_by_time'] ?? self::DEFAULT_READY_BY_TIME));
        $needsSoaking = (int) ($data['needs_soaking'] ?? TiffinPlan::NEEDS_SOAKING_NO);
        $soakItemName = isset($data['soak_item_name']) && trim((string) $data['soak_item_name']) !== ''
            ? trim((string) $data['soak_item_name'])
            : null;
        $assignedUserId = !empty($data['soak_assigned_user_id']) ? (int) $data['soak_assigned_user_id'] : null;
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null;

        if ($menuName === '') {
            throw new Exception('Tiffin menu name is required.');
        }

        if ($needsSoaking === TiffinPlan::NEEDS_SOAKING_YES && $soakItemName === null) {
            throw new Exception('Please enter the kathol or item name to soak.');
        }

        if (strlen($readyByTime) === 5) {
            $readyByTime .= ':00';
        }

        $existing = TiffinPlan::whereDate('plan_date', $planDate)->first();

        if (!$canOverrideLock && $this->isPlanLocked($planDate, $existing && (int) $existing->status === TiffinPlan::STATUS_ACTIVE ? $existing : null)) {
            throw new Exception("Tiffin plan for {$planDate} is locked. Only admin can edit now.");
        }

        DB::beginTransaction();
        try {
            $isSoakPending = false;
            $previousAssignedUserId = $existing ? (int) $existing->soak_assigned_user_id : null;

            if ($needsSoaking === TiffinPlan::NEEDS_SOAKING_NO) {
                $soakStatus = TiffinPlan::SOAK_STATUS_NOT_REQUIRED;
                $soakItemName = null;
                $assignedUserId = null;
                $soakedBy = null;
                $soakedAt = null;
            } else {
                $keepSoaked = $existing
                    && (int) $existing->status === TiffinPlan::STATUS_ACTIVE
                    && (int) $existing->needs_soaking === TiffinPlan::NEEDS_SOAKING_YES
                    && (int) $existing->soak_status === TiffinPlan::SOAK_STATUS_SOAKED
                    && strcasecmp((string) $existing->soak_item_name, (string) $soakItemName) === 0;

                if ($keepSoaked) {
                    $soakStatus = TiffinPlan::SOAK_STATUS_SOAKED;
                    $soakedBy = $existing->soaked_by;
                    $soakedAt = $existing->soaked_at;
                } else {
                    $soakStatus = TiffinPlan::SOAK_STATUS_PENDING;
                    $soakedBy = null;
                    $soakedAt = null;
                    $isSoakPending = true;
                }
            }

            if ($existing) {
                $lockStatus = $existing->status === TiffinPlan::STATUS_DELETED
                    ? ($this->isPlanLocked($planDate) ? TiffinPlan::LOCK_STATUS_LOCKED : TiffinPlan::LOCK_STATUS_OPEN)
                    : (int) $existing->lock_status;

                $existing->update([
                    'menu_name'             => $menuName,
                    'ready_by_time'         => $readyByTime,
                    'needs_soaking'         => $needsSoaking,
                    'soak_item_name'        => $soakItemName,
                    'soak_assigned_user_id' => $assignedUserId,
                    'soak_status'           => $soakStatus,
                    'soaked_by'             => $soakedBy,
                    'soaked_at'             => $soakedAt,
                    'lock_status'           => $lockStatus,
                    'notes'                 => $notes,
                    'status'                => TiffinPlan::STATUS_ACTIVE,
                    'updated_by'            => $actorUserId,
                ]);
                $plan = $existing;
            } else {
                $lockStatus = $this->isPlanLocked($planDate) ? TiffinPlan::LOCK_STATUS_LOCKED : TiffinPlan::LOCK_STATUS_OPEN;

                $plan = TiffinPlan::create([
                    'plan_date'             => $planDate,
                    'menu_name'             => $menuName,
                    'ready_by_time'         => $readyByTime,
                    'needs_soaking'         => $needsSoaking,
                    'soak_item_name'        => $soakItemName,
                    'soak_assigned_user_id' => $assignedUserId,
                    'soak_status'           => $soakStatus,
                    'soaked_by'             => $soakedBy,
                    'soaked_at'             => $soakedAt,
                    'lock_status'           => $lockStatus,
                    'locked_at'             => $lockStatus === TiffinPlan::LOCK_STATUS_LOCKED ? Carbon::now(self::TIMEZONE) : null,
                    'locked_by'             => $lockStatus === TiffinPlan::LOCK_STATUS_LOCKED ? $actorUserId : null,
                    'notes'                 => $notes,
                    'status'                => TiffinPlan::STATUS_ACTIVE,
                    'added_by'              => $actorUserId,
                    'updated_by'            => $actorUserId,
                ]);
            }

            if ($isSoakPending) {
                $assignedChanged = $previousAssignedUserId !== null && $previousAssignedUserId !== (int) $assignedUserId;
                if ($assignedChanged) {
                    $this->notificationService->resolveSoakReminders($plan->id, $actorUserId);
                }
                $this->dispatchSoakReminder($plan, false, $actorUserId);
            } else {
                $this->notificationService->resolveSoakReminders($plan->id, $actorUserId);
            }

            DB::commit();
            return $plan->fresh(['soakAssignedUser', 'soakedByUser', 'lockedByUser', 'orders.user']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function submitOrder(string $planDate, int $orderStatus, int $actorUserId, ?string $notes = null): TiffinOrder
    {
        $normalizedDate = Carbon::parse($planDate, self::TIMEZONE)->toDateString();

        $plan = TiffinPlan::active()->whereDate('plan_date', $normalizedDate)->first();
        if (!$plan) {
            throw new Exception('Please set the tiffin menu for this date first.');
        }

        if ($this->isPlanLocked($normalizedDate, $plan)) {
            throw new Exception("Tiffin list for {$normalizedDate} is locked. Only admin can override now.");
        }

        DB::beginTransaction();
        try {
            $order = TiffinOrder::where('tiffin_plan_id', $plan->id)
                ->where('user_id', $actorUserId)
                ->first();

            $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

            if ($order) {
                $order->update([
                    'order_status'  => $orderStatus,
                    'override_flag' => TiffinOrder::OVERRIDE_NORMAL,
                    'notes'         => $cleanNotes,
                    'status'        => TiffinOrder::STATUS_ACTIVE,
                    'updated_by'    => $actorUserId,
                ]);
            } else {
                $order = TiffinOrder::create([
                    'tiffin_plan_id' => $plan->id,
                    'user_id'        => $actorUserId,
                    'order_status'   => $orderStatus,
                    'override_flag'  => TiffinOrder::OVERRIDE_NORMAL,
                    'notes'          => $cleanNotes,
                    'status'         => TiffinOrder::STATUS_ACTIVE,
                    'added_by'       => $actorUserId,
                    'updated_by'     => $actorUserId,
                ]);
            }

            DB::commit();
            return $order->fresh(['user', 'plan']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function overrideOrder(int $targetUserId, string $planDate, int $orderStatus, ?string $notes, int $adminUserId): TiffinOrder
    {
        $normalizedDate = Carbon::parse($planDate, self::TIMEZONE)->toDateString();

        $plan = TiffinPlan::active()->whereDate('plan_date', $normalizedDate)->first();
        if (!$plan) {
            throw new Exception('No active tiffin plan found for this date.');
        }

        DB::beginTransaction();
        try {
            $order = TiffinOrder::where('tiffin_plan_id', $plan->id)
                ->where('user_id', $targetUserId)
                ->first();

            $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

            if ($order) {
                $order->update([
                    'order_status'  => $orderStatus,
                    'override_flag' => TiffinOrder::OVERRIDE_ADMIN,
                    'notes'         => $cleanNotes,
                    'status'        => TiffinOrder::STATUS_ACTIVE,
                    'updated_by'    => $adminUserId,
                ]);
            } else {
                $order = TiffinOrder::create([
                    'tiffin_plan_id' => $plan->id,
                    'user_id'        => $targetUserId,
                    'order_status'   => $orderStatus,
                    'override_flag'  => TiffinOrder::OVERRIDE_ADMIN,
                    'notes'          => $cleanNotes,
                    'status'         => TiffinOrder::STATUS_ACTIVE,
                    'added_by'       => $adminUserId,
                    'updated_by'     => $adminUserId,
                ]);
            }

            DB::commit();
            return $order->fresh(['user', 'plan']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function markSoaked(int $planId, int $actorUserId): TiffinPlan
    {
        DB::beginTransaction();
        try {
            $plan = TiffinPlan::active()->findOrFail($planId);

            if ((int) $plan->needs_soaking !== TiffinPlan::NEEDS_SOAKING_YES) {
                throw new Exception('Soaking is not required for this tiffin plan.');
            }

            $plan->update([
                'soak_status' => TiffinPlan::SOAK_STATUS_SOAKED,
                'soaked_by'   => $actorUserId,
                'soaked_at'   => Carbon::now(self::TIMEZONE),
                'updated_by'  => $actorUserId,
            ]);

            $this->notificationService->resolveSoakReminders($plan->id, $actorUserId);

            DB::commit();
            return $plan->fresh(['soakAssignedUser', 'soakedByUser', 'lockedByUser', 'orders.user']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function lockPlan(string $planDate, ?int $lockedBy = null): array
    {
        $normalizedDate = Carbon::parse($planDate, self::TIMEZONE)->toDateString();

        DB::beginTransaction();
        try {
            $plan = TiffinPlan::active()->whereDate('plan_date', $normalizedDate)->first();
            if (!$plan) {
                DB::commit();
                return [
                    'plan_date'    => $normalizedDate,
                    'found'        => false,
                    'newly_locked' => 0,
                    'needed_count' => 0,
                    'skip_count'   => 0,
                ];
            }

            $newlyLocked = 0;
            if ((int) $plan->lock_status === TiffinPlan::LOCK_STATUS_OPEN) {
                $plan->update([
                    'lock_status' => TiffinPlan::LOCK_STATUS_LOCKED,
                    'locked_at'   => Carbon::now(self::TIMEZONE),
                    'locked_by'   => $lockedBy,
                    'updated_by'  => $lockedBy,
                ]);
                $newlyLocked = 1;
            }

            $orders = $plan->orders()->active()->get();
            $awayUserIds = $this->leaveService->getAwayUserIdsForDate($normalizedDate);
            $orderedUserIds = $orders->pluck('user_id')->map(fn($id) => (int) $id)->all();
            $unorderedAwayCount = $this->getActiveMembers()
                ->filter(fn($member) => in_array((int) $member->id, $awayUserIds, true) && !in_array((int) $member->id, $orderedUserIds, true))
                ->count();

            $neededCount = $orders->where('order_status', TiffinOrder::ORDER_STATUS_NEEDED)->count();
            $skipCount = $orders->where('order_status', TiffinOrder::ORDER_STATUS_SKIP)->count() + $unorderedAwayCount;

            DB::commit();

            return [
                'plan_date'    => $normalizedDate,
                'found'        => true,
                'newly_locked' => $newlyLocked,
                'needed_count' => $neededCount,
                'skip_count'   => $skipCount,
            ];
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function deletePlan(int $planId, int $actorUserId): void
    {
        DB::beginTransaction();
        try {
            $plan = TiffinPlan::where('status', '!=', TiffinPlan::STATUS_DELETED)->findOrFail($planId);
            $plan->update([
                'status'     => TiffinPlan::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            $this->notificationService->resolveSoakReminders($plan->id, $actorUserId);

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function sendScheduledReminders(string $planDate, bool $urgent = false): array
    {
        $normalizedDate = Carbon::parse($planDate, self::TIMEZONE)->toDateString();
        $formattedDate = Carbon::parse($normalizedDate, self::TIMEZONE)->format('D, d M Y');

        $plan = TiffinPlan::active()->whereDate('plan_date', $normalizedDate)->first();

        if (!$plan) {
            $awayUserIds = $this->leaveService->getAwayUserIdsForDate($normalizedDate);
            $memberIds = $this->getActiveMembers()
                ->pluck('id')
                ->reject(fn($id) => in_array((int) $id, $awayUserIds, true))
                ->values();
            $sentCount = $this->notificationService->notifyUsers($memberIds, [
                'notification_type' => AppNotification::TYPE_TIFFIN_MENU_REMINDER,
                'title'             => "Set Tiffin Menu ({$formattedDate})",
                'message'           => "Please decide tomorrow's tiffin menu and confirm your tiffin count before 09:00 PM IST.",
                'action_url'        => '/meal-poll?tab=tiffin&date=' . $normalizedDate,
                'reference_date'    => $normalizedDate,
                'reference_id'      => null,
            ], null);

            return [
                'plan_date' => $normalizedDate,
                'type'      => 'menu_reminder',
                'sent'      => $sentCount,
            ];
        }

        if ((int) $plan->needs_soaking === TiffinPlan::NEEDS_SOAKING_YES && (int) $plan->soak_status === TiffinPlan::SOAK_STATUS_PENDING) {
            $sentCount = $this->dispatchSoakReminder($plan, $urgent, null);

            return [
                'plan_date' => $normalizedDate,
                'type'      => $urgent ? 'urgent_soak_reminder' : 'soak_reminder',
                'sent'      => $sentCount,
            ];
        }

        return [
            'plan_date' => $normalizedDate,
            'type'      => 'none_needed',
            'sent'      => 0,
        ];
    }

    public function dispatchSoakReminder(TiffinPlan $plan, bool $urgent = false, ?int $actorUserId = null): int
    {
        $formattedDate = $plan->plan_date->format('D, d M Y');
        $itemName = $plan->soak_item_name ?: 'Kathol';
        $planDate = $plan->plan_date->format('Y-m-d');

        if ($plan->soak_assigned_user_id) {
            $recipientIds = collect([$plan->soak_assigned_user_id]);
        } else {
            $awayUserIds = $this->leaveService->getAwayUserIdsForDate($planDate);
            $recipientIds = $this->getActiveMembers()
                ->pluck('id')
                ->reject(fn($id) => in_array((int) $id, $awayUserIds, true))
                ->values();
        }

        $title = $urgent
            ? "Urgent: Soak {$itemName} Tonight"
            : "Soak {$itemName} Reminder";

        $message = $urgent
            ? "Still pending for {$formattedDate} tiffin ({$plan->menu_name}). Please soak {$itemName} before 09:00 PM IST and mark it done in the app."
            : "Reminder for {$formattedDate} tiffin ({$plan->menu_name}): please soak {$itemName} tonight and mark it done in the app.";

        return $this->notificationService->notifyUsers($recipientIds, [
            'notification_type' => $urgent
                ? AppNotification::TYPE_URGENT_SOAK_REMINDER
                : AppNotification::TYPE_KATHOL_SOAK_REMINDER,
            'title'             => $title,
            'message'           => $message,
            'action_url'        => '/meal-poll?tab=tiffin&date=' . $planDate,
            'reference_date'    => $planDate,
            'reference_id'      => $plan->id,
        ], $actorUserId);
    }

    public function formatPlan(TiffinPlan $plan): array
    {
        $neededCount = $plan->relationLoaded('orders')
            ? $plan->orders->where('status', TiffinOrder::STATUS_ACTIVE)->where('order_status', TiffinOrder::ORDER_STATUS_NEEDED)->count()
            : $plan->orders()->active()->where('order_status', TiffinOrder::ORDER_STATUS_NEEDED)->count();

        $readyTime = $plan->ready_by_time ? substr((string) $plan->ready_by_time, 0, 5) : self::DEFAULT_READY_BY_TIME;

        return [
            'id'                      => $plan->id,
            'plan_date'               => $plan->plan_date?->format('Y-m-d') ?? '-',
            'menu_name'               => $plan->menu_name ?: '-',
            'ready_by_time'           => $readyTime,
            'needs_soaking'           => (int) $plan->needs_soaking,
            'needs_soaking_label'     => $plan->needs_soaking_label,
            'soak_item_name'          => $plan->soak_item_name,
            'soak_assigned_user_id'   => $plan->soak_assigned_user_id,
            'soak_assigned_user_name' => $plan->soakAssignedUser?->name ?? '-',
            'soak_status'             => (int) $plan->soak_status,
            'soak_status_label'       => $plan->soak_status_label,
            'soaked_by_name'          => $plan->soakedByUser?->name ?? '-',
            'soaked_at'               => $plan->soaked_at?->toIso8601String(),
            'lock_status'             => (int) $plan->lock_status,
            'lock_status_label'       => $plan->lock_status_label,
            'locked_at'               => $plan->locked_at?->toIso8601String(),
            'locked_by_name'          => $plan->lockedByUser?->name ?? ($plan->locked_at ? 'Auto Schedule' : '-'),
            'needed_count'            => $neededCount,
            'notes'                   => $plan->notes,
            'status'                  => (int) $plan->status,
        ];
    }
}
