<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoomRule;
use App\Models\User;
use App\Services\RoomRuleService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoomRuleController extends Controller
{
    public function __construct(protected RoomRuleService $roomRuleService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('room-rule list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $filters = [
            'per_page'        => $request->input('per_page', 10),
            'search'          => $request->input('search', ''),
            'approval_status' => $request->input('approval_status', RoomRule::APPROVAL_ACCEPTED),
        ];

        $paginator = $this->roomRuleService->getPaginatedRules($user, $filters);

        $rules = collect($paginator->items())
            ->map(fn(RoomRule $rule) => $this->formatRule($rule, $user))
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Room rules retrieved successfully.',
            'data'    => [
                'rules'      => $rules,
                'summary'    => $this->roomRuleService->getSummary($user),
                'is_admin'   => $this->roomRuleService->isAdmin($user),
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

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('room-rule add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'title'         => ['required', 'string', 'max:150'],
            'description'   => ['required', 'string', 'max:2000'],
            'display_order' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);

        try {
            $rule = $this->roomRuleService->createRule($user, $validated);
            $isAdmin = $this->roomRuleService->isAdmin($user);

            return response()->json([
                'status' => 'success',
                'message' => $isAdmin
                    ? 'Room rule added successfully.'
                    : 'Rule suggestion submitted for admin approval.',
                'data'    => $this->formatRule($rule, $user),
            ], 201);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage() ?: 'Unable to save room rule.',
            ], 422);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$this->roomRuleService->isAdmin($user) || !$user->can('room-rule edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only admin can edit room rules.',
            ], 403);
        }

        $validated = $request->validate([
            'title'         => ['required', 'string', 'max:150'],
            'description'   => ['required', 'string', 'max:2000'],
            'display_order' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);

        try {
            $rule = $this->roomRuleService->updateRule($user, $id, $validated);

            return response()->json([
                'status' => 'success',
                'message' => 'Room rule updated successfully.',
                'data'    => $this->formatRule($rule, $user),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Room rule not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage() ?: 'Unable to update room rule.',
            ], 422);
        }
    }

    public function accept(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$this->roomRuleService->isAdmin($user) || !$user->can('room-rule edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only admin can accept rule suggestions.',
            ], 403);
        }

        try {
            $rule = $this->roomRuleService->acceptRule($user, $id);

            return response()->json([
                'status' => 'success',
                'message' => 'Rule suggestion accepted and published.',
                'data'    => $this->formatRule($rule, $user),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Room rule not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage() ?: 'Unable to accept rule suggestion.',
            ], 422);
        }
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$this->roomRuleService->isAdmin($user) || !$user->can('room-rule edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only admin can reject rule suggestions.',
            ], 403);
        }

        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $rule = $this->roomRuleService->rejectRule($user, $id, $validated['rejection_reason'] ?? null);

            return response()->json([
                'status' => 'success',
                'message' => 'Rule suggestion rejected.',
                'data'    => $this->formatRule($rule, $user),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Room rule not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage() ?: 'Unable to reject rule suggestion.',
            ], 422);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->can('room-rule delete') && !$user->can('room-rule add'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->roomRuleService->deleteRule($user, $id);

            return response()->json([
                'status' => 'success',
                'message' => 'Room rule deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Room rule not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage() ?: 'Unable to delete room rule.',
            ], 403);
        }
    }

    protected function formatRule(RoomRule $rule, User $viewer): array
    {
        $isAdmin = $this->roomRuleService->isAdmin($viewer);
        $isOwner = (int) $rule->suggested_by === (int) $viewer->id;
        $isPending = (int) $rule->approval_status === RoomRule::APPROVAL_PENDING;

        return [
            'id'                    => $rule->id,
            'title'                 => $rule->title,
            'description'           => $rule->description,
            'display_order'         => (int) $rule->display_order,
            'approval_status'       => (int) $rule->approval_status,
            'approval_status_label' => $rule->approval_status_label,
            'suggested_by'          => $rule->suggested_by,
            'suggested_by_name'     => $rule->suggestedBy?->name ?: '-',
            'reviewed_by'           => $rule->reviewed_by,
            'reviewed_by_name'      => $rule->reviewedBy?->name ?: '-',
            'reviewed_at'           => date_time_formate($rule->reviewed_at?->timezone(RoomRuleService::TIMEZONE)),
            'rejection_reason'      => $rule->rejection_reason ?: '-',
            'created_at'            => date_time_formate($rule->created_at?->timezone(RoomRuleService::TIMEZONE)),
            'can_edit'              => $isAdmin && $viewer->can('room-rule edit'),
            'can_review'            => $isAdmin && $viewer->can('room-rule edit') && $isPending,
            'can_delete'            => ($isAdmin && $viewer->can('room-rule delete')) || ($isOwner && $isPending),
        ];
    }
}
