<?php

namespace App\Services;

use App\Models\AppNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class AppNotificationService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function getUserNotifications(int $userId, int $limit = 15): array
    {
        $items = AppNotification::active()
            ->where('user_id', $userId)
            ->orderByRaw('CASE WHEN read_status = 1 THEN 0 ELSE 1 END')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $unreadCount = AppNotification::active()
            ->unread()
            ->where('user_id', $userId)
            ->count();

        return [
            'items'        => $items,
            'unread_count' => $unreadCount,
        ];
    }

    public function createNotification(array $data, ?int $actorUserId = null): AppNotification
    {
        $notificationType = (int) ($data['notification_type'] ?? AppNotification::TYPE_GENERAL);
        $userId = (int) $data['user_id'];
        $referenceDate = isset($data['reference_date']) && $data['reference_date'] !== ''
            ? Carbon::parse($data['reference_date'], self::TIMEZONE)->toDateString()
            : null;
        $referenceId = isset($data['reference_id']) ? (int) $data['reference_id'] : null;

        $existingQuery = AppNotification::active()
            ->unread()
            ->where('user_id', $userId)
            ->where('notification_type', $notificationType);

        if ($referenceDate !== null) {
            $existingQuery->whereDate('reference_date', $referenceDate);
        } else {
            $existingQuery->whereNull('reference_date');
        }

        if ($referenceId !== null) {
            $existingQuery->where('reference_id', $referenceId);
        } else {
            $existingQuery->whereNull('reference_id');
        }

        $existing = $existingQuery->first();
        if ($existing) {
            $existing->update([
                'title'      => $data['title'],
                'message'    => $data['message'],
                'action_url' => $data['action_url'] ?? $existing->action_url,
                'updated_by' => $actorUserId,
            ]);

            return $existing->fresh();
        }

        return AppNotification::create([
            'user_id'           => $userId,
            'notification_type' => $notificationType,
            'title'             => $data['title'],
            'message'           => $data['message'],
            'action_url'        => $data['action_url'] ?? null,
            'reference_date'    => $referenceDate,
            'reference_id'      => $referenceId,
            'read_status'       => AppNotification::READ_STATUS_UNREAD,
            'status'            => AppNotification::STATUS_ACTIVE,
            'added_by'          => $actorUserId,
            'updated_by'        => $actorUserId,
        ]);
    }

    public function notifyUsers(Collection|array $userIds, array $payload, ?int $actorUserId = null): int
    {
        $uniqueIds = collect($userIds)->filter()->unique()->values();
        $sentCount = 0;

        DB::beginTransaction();
        try {
            foreach ($uniqueIds as $userId) {
                $this->createNotification(
                    array_merge($payload, ['user_id' => (int) $userId]),
                    $actorUserId
                );
                $sentCount++;
            }

            DB::commit();
            return $sentCount;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function markAsRead(int $notificationId, int $userId): AppNotification
    {
        DB::beginTransaction();
        try {
            $notification = AppNotification::active()
                ->where('user_id', $userId)
                ->findOrFail($notificationId);

            if ((int) $notification->read_status !== AppNotification::READ_STATUS_READ) {
                $notification->update([
                    'read_status' => AppNotification::READ_STATUS_READ,
                    'read_at'     => Carbon::now(self::TIMEZONE),
                    'updated_by'  => $userId,
                ]);
            }

            DB::commit();
            return $notification->fresh();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function markAllAsRead(int $userId): int
    {
        DB::beginTransaction();
        try {
            $now = Carbon::now(self::TIMEZONE);

            $updated = AppNotification::active()
                ->unread()
                ->where('user_id', $userId)
                ->update([
                    'read_status' => AppNotification::READ_STATUS_READ,
                    'read_at'     => $now,
                    'updated_by'  => $userId,
                    'updated_at'  => $now,
                ]);

            DB::commit();
            return $updated;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function resolveSoakReminders(int $tiffinPlanId, ?int $actorUserId = null): int
    {
        DB::beginTransaction();
        try {
            $now = Carbon::now(self::TIMEZONE);

            $updated = AppNotification::active()
                ->unread()
                ->whereIn('notification_type', [
                    AppNotification::TYPE_KATHOL_SOAK_REMINDER,
                    AppNotification::TYPE_URGENT_SOAK_REMINDER,
                ])
                ->where('reference_id', $tiffinPlanId)
                ->update([
                    'read_status' => AppNotification::READ_STATUS_READ,
                    'read_at'     => $now,
                    'updated_by'  => $actorUserId,
                    'updated_at'  => $now,
                ]);

            DB::commit();
            return $updated;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }
}
