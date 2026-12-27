<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\FcmToken;
use App\Services\AppNotificationService;
use App\Services\FcmService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        protected AppNotificationService $notificationService,
        protected FcmService $fcmService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 401);
        }

        $limit = max(1, min(50, (int) $request->input('limit', 15)));
        $result = $this->notificationService->getUserNotifications((int) $user->id, $limit);

        $notifications = $result['items']
            ->map(fn(AppNotification $item) => $this->formatNotification($item))
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Notifications retrieved successfully.',
            'data'    => [
                'notifications' => $notifications,
                'unread_count'  => $result['unread_count'],
            ],
        ]);
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 401);
        }

        try {
            $notification = $this->notificationService->markAsRead($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Notification marked as read.',
                'data'    => $this->formatNotification($notification),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Notification not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 401);
        }

        try {
            $updated = $this->notificationService->markAllAsRead((int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'All notifications marked as read.',
                'data'    => [
                    'marked_read_count' => $updated,
                ],
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function saveFcmToken(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Unauthorized access.',
            ], 401);
        }

        $validated = $request->validate([
            'token'       => ['required', 'string', 'min:20', 'max:4096'],
            'device_type' => ['nullable', 'integer', 'in:1,2,3'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $record = $this->fcmService->registerToken(
                (int) $user->id,
                (string) $validated['token'],
                (int) ($validated['device_type'] ?? FcmToken::DEVICE_WEB),
                $validated['device_name'] ?? null
            );

            return response()->json([
                'status'  => 'success',
                'message' => 'Push notification device registered successfully.',
                'data'    => [
                    'id'                => $record->id,
                    'device_type'       => (int) $record->device_type,
                    'device_type_label' => $record->device_type_label,
                    'device_name'       => $record->device_name,
                    'fcm_enabled'       => $this->fcmService->isConfigured(),
                ],
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status'  => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function removeFcmToken(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Unauthorized access.',
            ], 401);
        }

        $validated = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:4096'],
        ]);

        try {
            $removed = $this->fcmService->unregisterToken((int) $user->id, (string) $validated['token']);

            return response()->json([
                'status'  => 'success',
                'message' => 'Push notification device removed successfully.',
                'data'    => [
                    'removed' => $removed,
                ],
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status'  => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    private function formatNotification(AppNotification $notification): array
    {
        return [
            'id'                      => $notification->id,
            'notification_type'       => (int) $notification->notification_type,
            'notification_type_label' => $notification->notification_type_label,
            'title'                   => $notification->title,
            'message'                 => $notification->message,
            'action_url'              => $notification->action_url,
            'reference_date'          => $notification->reference_date?->format('Y-m-d'),
            'reference_id'            => $notification->reference_id,
            'read_status'             => (int) $notification->read_status,
            'created_at'              => $notification->created_at?->toIso8601String(),
        ];
    }
}
