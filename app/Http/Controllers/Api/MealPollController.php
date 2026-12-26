<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MealPoll;
use App\Models\User;
use App\Services\MealPollService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MealPollController extends Controller
{
    public function __construct(protected MealPollService $mealPollService) {}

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
            'poll_date' => 'nullable|date',
            'date_from' => 'nullable|date',
            'date_to'   => 'nullable|date',
        ]);

        $pollDate = trim((string) ($validated['poll_date'] ?? ''));
        if ($pollDate === '') {
            $pollDate = $this->mealPollService->getTodayDate();
        }

        $board = $this->mealPollService->getLivePollBoard($pollDate, (int) $user->id);

        $filters = [
            'per_page'    => $request->input('per_page', 10),
            'search'      => $request->input('search', ''),
            'meal_type'   => $request->input('meal_type', 0),
            'meal_status' => $request->input('meal_status', 0),
            'lock_status' => $request->input('lock_status', 0),
            'user_id'     => $request->input('user_id', 0),
            'date_from'   => $validated['date_from'] ?? '',
            'date_to'     => $validated['date_to'] ?? '',
        ];

        $paginator = $this->mealPollService->getPaginatedHistory($filters);

        $history = collect($paginator->items())
            ->map(fn(MealPoll $poll) => $this->formatPoll($poll))
            ->values();

        $members = $this->mealPollService->getActiveMembers()
            ->map(fn(User $member) => [
                'id'    => $member->id,
                'name'  => $member->name,
                'phone' => $member->phone ?: '-',
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Meal poll data retrieved successfully.',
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

    public function vote(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('meal-poll add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'poll_date'   => 'nullable|date',
            'meal_type'   => 'required|integer|in:1,2',
            'meal_status' => 'required|integer|in:1,2,3',
            'notes'       => 'nullable|string|max:255',
        ]);

        try {
            $poll = $this->mealPollService->submitVote($validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Meal preference saved successfully.',
                'data'    => $this->formatPoll($poll),
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function override(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('meal-poll edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'user_id'     => 'required|integer|exists:users,id',
            'poll_date'   => 'required|date',
            'meal_type'   => 'required|integer|in:1,2',
            'meal_status' => 'required|integer|in:1,2,3',
            'notes'       => 'nullable|string|max:255',
        ]);

        try {
            $poll = $this->mealPollService->overrideVote($validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Meal status overridden successfully.',
                'data'    => $this->formatPoll($poll),
            ]);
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
            'poll_date' => 'nullable|date',
            'meal_type' => 'required|integer|in:1,2',
        ]);

        try {
            $pollDate = $validated['poll_date'] ?? $this->mealPollService->getTodayDate();
            $result = $this->mealPollService->lockMealPoll(
                $pollDate,
                (int) $validated['meal_type'],
                (int) $user->id
            );

            return response()->json([
                'status' => 'success',
                'message' => "{$result['meal_label']} poll locked successfully.",
                'data'    => $result,
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function cookSummary(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('meal-poll list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'poll_date' => 'nullable|date',
            'meal_type' => 'required|integer|in:1,2',
        ]);

        $pollDate = $validated['poll_date'] ?? $this->mealPollService->getTodayDate();
        $summary = $this->mealPollService->buildCookSummary(
            $pollDate,
            (int) $validated['meal_type'],
            (int) $user->id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Cook summary generated successfully.',
            'data'    => $summary,
        ]);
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
            $this->mealPollService->deletePoll($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Meal poll entry deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Meal poll entry not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    private function formatPoll(MealPoll $poll): array
    {
        return [
            'id'                => $poll->id,
            'user_id'           => $poll->user_id,
            'member_name'       => $poll->user?->name ?? '-',
            'poll_date'         => $poll->poll_date?->format('Y-m-d') ?? '-',
            'meal_type'         => (int) $poll->meal_type,
            'meal_type_label'   => $poll->meal_type_label,
            'meal_status'       => (int) $poll->meal_status,
            'meal_status_label' => $poll->meal_status_label,
            'lock_status'       => (int) $poll->lock_status,
            'lock_status_label' => $poll->lock_status_label,
            'locked_at'         => $poll->locked_at?->toIso8601String(),
            'locked_by_name'    => $poll->lockedByUser?->name ?? ($poll->locked_at ? 'Auto Schedule' : '-'),
            'override_flag'     => (int) $poll->override_flag,
            'override_label'    => $poll->override_label,
            'notes'             => $poll->notes,
            'status'            => (int) $poll->status,
            'updated_at'        => $poll->updated_at?->toIso8601String(),
        ];
    }
}
