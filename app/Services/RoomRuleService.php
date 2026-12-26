<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\RoomRule;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Throwable;

class RoomRuleService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(protected AppNotificationService $notificationService) {}

    public function isAdmin(User $user): bool
    {
        return $user->isAdmin() || $user->hasRole('Admin') || $user->can('room-rule edit');
    }

    public function getPaginatedRules(User $user, array $filters): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? 10);
        if ($perPage < 1 || $perPage > 100) {
            $perPage = 10;
        }

        $isAdmin = $this->isAdmin($user);
        $approvalStatus = (int) ($filters['approval_status'] ?? RoomRule::APPROVAL_ACCEPTED);
        if (!in_array($approvalStatus, [
            RoomRule::APPROVAL_PENDING,
            RoomRule::APPROVAL_ACCEPTED,
            RoomRule::APPROVAL_REJECTED,
        ], true)) {
            $approvalStatus = RoomRule::APPROVAL_ACCEPTED;
        }

        $query = RoomRule::active()
            ->with([
                'suggestedBy:id,name',
                'reviewedBy:id,name',
            ])
            ->where('approval_status', $approvalStatus);

        if (!$isAdmin && $approvalStatus !== RoomRule::APPROVAL_ACCEPTED) {
            $query->where('suggested_by', $user->id);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(function ($subQuery) use ($search) {
                $subQuery->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('rejection_reason', 'like', "%{$search}%")
                    ->orWhereHas('suggestedBy', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($approvalStatus === RoomRule::APPROVAL_ACCEPTED) {
            $query->orderBy('display_order')->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }

        return $query->paginate($perPage);
    }

    public function getSummary(User $user): array
    {
        $isAdmin = $this->isAdmin($user);

        $acceptedCount = RoomRule::active()->accepted()->count();

        $pendingQuery = RoomRule::active()->pending();
        $rejectedQuery = RoomRule::active()->rejected();

        if (!$isAdmin) {
            $pendingQuery->where('suggested_by', $user->id);
            $rejectedQuery->where('suggested_by', $user->id);
        }

        return [
            'accepted_count' => $acceptedCount,
            'pending_count'  => $pendingQuery->count(),
            'rejected_count' => $rejectedQuery->count(),
        ];
    }

    public function findRuleById(int $ruleId): ?RoomRule
    {
        return RoomRule::active()
            ->with([
                'suggestedBy:id,name',
                'reviewedBy:id,name',
            ])
            ->find($ruleId);
    }

    public function createRule(User $actor, array $data): RoomRule
    {
        $isAdmin = $this->isAdmin($actor);
        $now = Carbon::now(self::TIMEZONE);
        $displayOrder = isset($data['display_order']) && (int) $data['display_order'] >= 1
            ? (int) $data['display_order']
            : 1;

        DB::beginTransaction();
        try {
            $rule = RoomRule::create([
                'title'            => trim((string) $data['title']),
                'description'      => trim((string) $data['description']),
                'display_order'    => $displayOrder,
                'approval_status'  => $isAdmin ? RoomRule::APPROVAL_ACCEPTED : RoomRule::APPROVAL_PENDING,
                'suggested_by'     => $actor->id,
                'reviewed_by'      => $isAdmin ? $actor->id : null,
                'reviewed_at'      => $isAdmin ? $now : null,
                'rejection_reason' => null,
                'status'           => RoomRule::STATUS_ACTIVE,
                'added_by'         => $actor->id,
                'updated_by'       => $actor->id,
            ]);

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        $freshRule = $this->findRuleById($rule->id) ?? $rule;
        $this->notifyAfterCreate($freshRule, $actor, $isAdmin);

        return $freshRule;
    }

    public function updateRule(User $actor, int $ruleId, array $data): RoomRule
    {
        $rule = RoomRule::active()->find($ruleId);
        if (!$rule) {
            throw new ModelNotFoundException('Room rule not found.');
        }

        $displayOrder = isset($data['display_order']) && (int) $data['display_order'] >= 1
            ? (int) $data['display_order']
            : $rule->display_order;

        DB::beginTransaction();
        try {
            $rule->update([
                'title'         => trim((string) $data['title']),
                'description'   => trim((string) $data['description']),
                'display_order' => $displayOrder,
                'updated_by'    => $actor->id,
            ]);

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $this->findRuleById($rule->id) ?? $rule;
    }

    public function acceptRule(User $admin, int $ruleId): RoomRule
    {
        $rule = RoomRule::active()->find($ruleId);
        if (!$rule) {
            throw new ModelNotFoundException('Room rule not found.');
        }

        if ((int) $rule->approval_status !== RoomRule::APPROVAL_PENDING) {
            throw new Exception('Only pending rule suggestions can be accepted.');
        }

        DB::beginTransaction();
        try {
            $rule->update([
                'approval_status'  => RoomRule::APPROVAL_ACCEPTED,
                'reviewed_by'      => $admin->id,
                'reviewed_at'      => Carbon::now(self::TIMEZONE),
                'rejection_reason' => null,
                'updated_by'       => $admin->id,
            ]);

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        $freshRule = $this->findRuleById($rule->id) ?? $rule;
        $this->notifyRuleAccepted($freshRule, $admin);

        return $freshRule;
    }

    public function rejectRule(User $admin, int $ruleId, ?string $reason = null): RoomRule
    {
        $rule = RoomRule::active()->find($ruleId);
        if (!$rule) {
            throw new ModelNotFoundException('Room rule not found.');
        }

        if ((int) $rule->approval_status !== RoomRule::APPROVAL_PENDING) {
            throw new Exception('Only pending rule suggestions can be rejected.');
        }

        $cleanReason = trim((string) ($reason ?? ''));

        DB::beginTransaction();
        try {
            $rule->update([
                'approval_status'  => RoomRule::APPROVAL_REJECTED,
                'reviewed_by'      => $admin->id,
                'reviewed_at'      => Carbon::now(self::TIMEZONE),
                'rejection_reason' => $cleanReason !== '' ? $cleanReason : null,
                'updated_by'       => $admin->id,
            ]);

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        $freshRule = $this->findRuleById($rule->id) ?? $rule;
        $this->notifyRuleRejected($freshRule, $admin);

        return $freshRule;
    }

    public function deleteRule(User $actor, int $ruleId): void
    {
        $rule = RoomRule::active()->find($ruleId);
        if (!$rule) {
            throw new ModelNotFoundException('Room rule not found.');
        }

        $isAdmin = $this->isAdmin($actor);
        $isOwnPending = (int) $rule->suggested_by === (int) $actor->id
            && (int) $rule->approval_status === RoomRule::APPROVAL_PENDING;

        if (!$isAdmin && !$isOwnPending) {
            throw new Exception('You can only delete your own pending rule suggestions.');
        }

        DB::beginTransaction();
        try {
            $rule->update([
                'status'     => RoomRule::STATUS_DELETED,
                'updated_by' => $actor->id,
            ]);

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    protected function notifyAfterCreate(RoomRule $rule, User $actor, bool $isAdmin): void
    {
        try {
            if ($isAdmin) {
                $memberIds = User::active()
                    ->where('id', '!=', $actor->id)
                    ->pluck('id');

                if ($memberIds->isNotEmpty()) {
                    $this->notificationService->notifyUsers($memberIds, [
                        'notification_type' => AppNotification::TYPE_ROOM_RULE,
                        'title'             => 'New room rule added',
                        'message'           => "{$actor->name} added a new rule: {$rule->title}",
                        'action_url'        => '/room-rules',
                        'reference_id'      => $rule->id,
                    ], $actor->id);
                }

                return;
            }

            $adminIds = User::active()
                ->where('role', 1)
                ->where('id', '!=', $actor->id)
                ->pluck('id');

            if ($adminIds->isNotEmpty()) {
                $this->notificationService->notifyUsers($adminIds, [
                    'notification_type' => AppNotification::TYPE_ROOM_RULE,
                    'title'             => 'New room rule suggestion',
                    'message'           => "{$actor->name} suggested a rule: {$rule->title}",
                    'action_url'        => '/room-rules',
                    'reference_id'      => $rule->id,
                ], $actor->id);
            }
        } catch (Throwable) {
            // Notification delivery failure should not roll back saved rules.
        }
    }

    protected function notifyRuleAccepted(RoomRule $rule, User $admin): void
    {
        try {
            $recipientIds = User::active()
                ->where('id', '!=', $admin->id)
                ->pluck('id');

            if ($recipientIds->isNotEmpty()) {
                $this->notificationService->notifyUsers($recipientIds, [
                    'notification_type' => AppNotification::TYPE_ROOM_RULE,
                    'title'             => 'Room rule accepted',
                    'message'           => "Rule approved: {$rule->title}",
                    'action_url'        => '/room-rules',
                    'reference_id'      => $rule->id,
                ], $admin->id);
            }
        } catch (Throwable) {
            // Ignore notification errors after approval is saved.
        }
    }

    protected function notifyRuleRejected(RoomRule $rule, User $admin): void
    {
        if ((int) $rule->suggested_by === (int) $admin->id) {
            return;
        }

        try {
            $message = "Your suggested rule was rejected: {$rule->title}";
            if ($rule->rejection_reason) {
                $message .= " ({$rule->rejection_reason})";
            }

            $this->notificationService->createNotification([
                'user_id'           => $rule->suggested_by,
                'notification_type' => AppNotification::TYPE_ROOM_RULE,
                'title'             => 'Room rule suggestion rejected',
                'message'           => $message,
                'action_url'        => '/room-rules',
                'reference_id'      => $rule->id,
            ], $admin->id);
        } catch (Throwable) {
            // Ignore notification errors after rejection is saved.
        }
    }
}
