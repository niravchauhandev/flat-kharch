<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Leave;
use App\Models\User;
use App\Services\LeaveService;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaveController extends Controller
{
    public function __construct(protected LeaveService $leaveService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('leave list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $now = Carbon::now(LeaveService::TIMEZONE);
        $month = (int) ($request->input('month') ?: 0);
        $year = (int) ($request->input('year') ?: 0);

        $filters = [
            'per_page'        => $request->input('per_page', 10),
            'search'          => $request->input('search', ''),
            'user_id'         => $request->input('user_id', 0),
            'approval_status' => $request->input('approval_status', 0),
            'status'          => $request->input('status', 0),
            'month'           => $month,
            'year'            => $year,
        ];

        $paginator = $this->leaveService->getPaginatedLeaves($filters);

        $leaves = collect($paginator->items())
            ->map(fn(Leave $leave) => $this->formatLeave($leave, $user))
            ->values();

        $summary = $this->leaveService->getSummary();

        $members = $this->leaveService->getActiveMembers()
            ->map(fn(User $member) => [
                'id'    => $member->id,
                'name'  => $member->name ?: '-',
                'phone' => $member->phone ?: '-',
            ])
            ->values();

        $calendarMonth = $month >= 1 && $month <= 12 ? $month : $now->month;
        $calendarYear = $year >= 2020 ? $year : $now->year;
        $calendar = $this->leaveService->getOccupancyCalendar($calendarMonth, $calendarYear);

        return response()->json([
            'status' => 'success',
            'message' => 'Away records retrieved successfully.',
            'data'    => [
                'leaves'     => $leaves,
                'summary'    => $summary,
                'calendar'   => $calendar,
                'members'    => $members,
                'months'     => config('constants.MONTHS', []),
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

    public function calendar(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('leave list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $now = Carbon::now(LeaveService::TIMEZONE);
        $month = (int) ($request->input('month') ?: $now->month);
        $year = (int) ($request->input('year') ?: $now->year);

        return response()->json([
            'status' => 'success',
            'message' => 'Occupancy calendar retrieved successfully.',
            'data'    => $this->leaveService->getOccupancyCalendar($month, $year),
        ]);
    }

    public function awayUsers(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $date = $request->input('date') ?: $this->leaveService->getTodayDate();
        $awayLeaves = $this->leaveService->getAwayLeavesForDate($date);

        $awayMembers = $awayLeaves->map(fn(Leave $leave) => [
            'user_id'     => (int) $leave->user_id,
            'name'        => $leave->user?->name ?? '-',
            'destination' => $leave->destination ?: '-',
        ])->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Away flatmates retrieved successfully.',
            'data'    => [
                'date'          => Carbon::parse($date, LeaveService::TIMEZONE)->toDateString(),
                'away_user_ids' => $awayMembers->pluck('user_id')->values()->all(),
                'away_members'  => $awayMembers,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('leave add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'user_id'     => 'nullable|integer|exists:users,id',
            'start_date'  => 'required|date',
            'end_date'    => 'required|date|after_or_equal:start_date',
            'destination' => 'nullable|string|max:150',
            'reason'      => 'nullable|string|max:255',
        ]);

        try {
            $isAdmin = $this->isAdminUser($user);
            $leave = $this->leaveService->createLeave($validated, (int) $user->id, $isAdmin);

            return response()->json([
                'status' => 'success',
                'message' => 'Away dates saved successfully. Fixed rent remains unchanged.',
                'data'    => $this->formatLeave($leave, $user),
            ], 201);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->can('leave edit') && !$user->can('leave add'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'start_date'  => 'required|date',
            'end_date'    => 'required|date|after_or_equal:start_date',
            'destination' => 'nullable|string|max:150',
            'reason'      => 'nullable|string|max:255',
        ]);

        try {
            $isAdmin = $this->isAdminUser($user);
            $leave = $this->leaveService->updateLeave($id, $validated, (int) $user->id, $isAdmin);

            return response()->json([
                'status' => 'success',
                'message' => 'Away dates updated successfully.',
                'data'    => $this->formatLeave($leave, $user),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Away record not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->can('leave edit') && !$user->can('leave add'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $isAdmin = $this->isAdminUser($user);
            $leave = $this->leaveService->cancelLeave($id, (int) $user->id, $isAdmin);

            return response()->json([
                'status' => 'success',
                'message' => 'Away entry cancelled successfully.',
                'data'    => $this->formatLeave($leave, $user),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Away record not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$this->isAdminUser($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only admin can approve away requests.',
            ], 403);
        }

        try {
            $leave = $this->leaveService->approveLeave($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Away entry approved.',
                'data'    => $this->formatLeave($leave, $user),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Away record not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$this->isAdminUser($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only admin can reject away requests.',
            ], 403);
        }

        try {
            $leave = $this->leaveService->rejectLeave($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Away entry rejected.',
                'data'    => $this->formatLeave($leave, $user),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Away record not found.',
            ], 404);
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
        if (!$user || (!$user->can('leave delete') && !$user->can('leave add'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $isAdmin = $this->isAdminUser($user);
            $this->leaveService->deleteLeave($id, (int) $user->id, $isAdmin);

            return response()->json([
                'status' => 'success',
                'message' => 'Away entry deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Away record not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    private function isAdminUser(User $user): bool
    {
        return (int) $user->role === 1 || $user->hasRole('Admin');
    }

    private function formatLeave(Leave $leave, User $actor): array
    {
        $isAdmin = $this->isAdminUser($actor);
        $isOwner = (int) $leave->user_id === (int) $actor->id;

        return [
            'id'                    => $leave->id,
            'user_id'               => (int) $leave->user_id,
            'member_name'           => $leave->user?->name ?? '-',
            'member_phone'          => $leave->user?->phone ?? '-',
            'start_date'            => $leave->start_date?->format('Y-m-d') ?? '-',
            'end_date'              => $leave->end_date?->format('Y-m-d') ?? '-',
            'total_days'            => $leave->total_days,
            'destination'           => $leave->destination ?: '-',
            'reason'                => $leave->reason ?: '-',
            'approval_status'       => (int) $leave->approval_status,
            'approval_status_label' => $leave->approval_status_label,
            'approved_by_name'      => $leave->approver?->name ?? '-',
            'approved_at'           => $leave->approved_at?->toIso8601String(),
            'status'                => (int) $leave->status,
            'status_label'          => $leave->status_label,
            'can_edit'              => ($isAdmin || $isOwner) && (int) $leave->status === Leave::STATUS_ACTIVE,
            'can_cancel'            => ($isAdmin || $isOwner) && (int) $leave->status === Leave::STATUS_ACTIVE,
            'can_delete'            => $isAdmin || $isOwner,
        ];
    }
}
