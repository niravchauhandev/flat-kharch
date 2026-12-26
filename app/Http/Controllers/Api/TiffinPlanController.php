<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TiffinPlan;
use App\Models\User;
use App\Services\TiffinPlanService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TiffinPlanController extends Controller
{
    public function __construct(protected TiffinPlanService $tiffinPlanService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('meal-poll list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'plan_date' => 'nullable|date',
        ]);

        $planDate = trim((string) ($validated['plan_date'] ?? ''));
        if ($planDate === '') {
            $planDate = $this->tiffinPlanService->getTomorrowDate();
        }

        $board = $this->tiffinPlanService->getBoard($planDate, (int) $user->id);

        $filters = [
            'per_page'              => $request->input('per_page', 10),
            'search'                => $request->input('search', ''),
            'needs_soaking'         => $request->input('needs_soaking', 0),
            'soak_status'           => $request->input('soak_status', 0),
            'lock_status'           => $request->input('lock_status', 0),
            'soak_assigned_user_id' => $request->input('soak_assigned_user_id', 0),
        ];

        $paginator = $this->tiffinPlanService->getPaginatedHistory($filters);

        $history = collect($paginator->items())
            ->map(fn(TiffinPlan $plan) => $this->tiffinPlanService->formatPlan($plan))
            ->values();

        $members = $this->tiffinPlanService->getActiveMembers()
            ->map(fn(User $member) => [
                'id'    => $member->id,
                'name'  => $member->name,
                'phone' => $member->phone ?: '-',
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Tiffin plan data retrieved successfully.',
            'data'    => [
                'board'      => $board,
                'history'    => $history,
                'members'    => $members,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page'    => $paginator->lastPage(),
                    'per_page'     => $paginator->perPage(),
                    'total'        => $paginator->total(),
                    'from'         => $paginator->firstItem() ?? 0,
                    'to'           => $paginator->lastItem() ?? 0,
                ],
            ],
        ]);
    }

    public function savePlan(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('meal-poll add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'plan_date'             => 'required|date',
            'menu_name'             => 'required|string|max:255',
            'ready_by_time'         => 'nullable|date_format:H:i',
            'needs_soaking'         => 'required|integer|in:1,2',
            'soak_item_name'        => 'nullable|string|max:150',
            'soak_assigned_user_id' => 'nullable|integer|exists:users,id',
            'notes'                 => 'nullable|string|max:255',
        ]);

        try {
            $plan = $this->tiffinPlanService->savePlan(
                $validated,
                (int) $user->id,
                $user->can('meal-poll edit')
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Tiffin plan saved successfully.',
                'data'    => $this->tiffinPlanService->formatPlan($plan),
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function order(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('meal-poll add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'plan_date'    => 'required|date',
            'order_status' => 'required|integer|in:1,2',
            'notes'        => 'nullable|string|max:255',
        ]);

        try {
            $order = $this->tiffinPlanService->submitOrder(
                $validated['plan_date'],
                (int) $validated['order_status'],
                (int) $user->id,
                $validated['notes'] ?? null
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Tiffin preference saved successfully.',
                'data'    => [
                    'id'                 => $order->id,
                    'user_id'            => $order->user_id,
                    'order_status'       => (int) $order->order_status,
                    'order_status_label' => $order->order_status_label,
                ],
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function overrideOrder(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('meal-poll edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'user_id'      => 'required|integer|exists:users,id',
            'plan_date'    => 'required|date',
            'order_status' => 'required|integer|in:1,2',
            'notes'        => 'nullable|string|max:255',
        ]);

        try {
            $order = $this->tiffinPlanService->overrideOrder(
                (int) $validated['user_id'],
                $validated['plan_date'],
                (int) $validated['order_status'],
                $validated['notes'] ?? null,
                (int) $user->id
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Tiffin order overridden successfully.',
                'data'    => [
                    'id'                 => $order->id,
                    'user_id'            => $order->user_id,
                    'order_status'       => (int) $order->order_status,
                    'order_status_label' => $order->order_status_label,
                    'override_flag'      => (int) $order->override_flag,
                ],
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function markSoaked(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('meal-poll add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $plan = $this->tiffinPlanService->markSoaked($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Kathol soaking marked as done.',
                'data'    => $this->tiffinPlanService->formatPlan($plan),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tiffin plan not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function lock(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('meal-poll edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'plan_date' => 'required|date',
        ]);

        try {
            $result = $this->tiffinPlanService->lockPlan($validated['plan_date'], (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => $result['found'] ? 'Tiffin plan locked successfully.' : 'No tiffin plan found for this date.',
                'data'    => $result,
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('meal-poll delete')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->tiffinPlanService->deletePlan($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Tiffin plan deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tiffin plan not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }
}
