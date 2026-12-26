<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Chore;
use App\Models\ChoreLog;
use App\Models\DutySwap;
use App\Models\Penalty;
use App\Models\User;
use App\Services\ChoreService;
use App\Services\PenaltyFundService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChoreController extends Controller
{
    public function __construct(
        protected ChoreService $choreService,
        protected PenaltyFundService $penaltyFundService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'duty_date' => 'nullable|date',
            'date_from' => 'nullable|date',
            'date_to'   => 'nullable|date',
        ]);

        $dutyDate = trim((string) ($validated['duty_date'] ?? ''));
        if ($dutyDate === '') {
            $dutyDate = $this->choreService->getTodayDate();
        }

        $board = $this->choreService->getBoardData($dutyDate, (int) $user->id);

        $paginator = $this->choreService->getPaginatedHistory([
            'per_page'    => $request->input('per_page', 10),
            'search'      => $request->input('search', ''),
            'duty_status' => $request->input('duty_status', 0),
            'chore_id'    => $request->input('chore_id', 0),
            'user_id'     => $request->input('user_id', 0),
            'date_from'   => $validated['date_from'] ?? '',
            'date_to'     => $validated['date_to'] ?? '',
        ]);

        $history = collect($paginator->items())
            ->map(fn(ChoreLog $log) => $this->choreService->formatLog($log, (int) $user->id))
            ->values();

        $masterChores = $this->choreService->getMasterChores(false)
            ->map(fn(Chore $chore) => $this->formatChore($chore))
            ->values();

        $members = $this->choreService->getActiveMembers()
            ->map(fn(User $member) => [
                'id'           => $member->id,
                'name'         => $member->name,
                'phone'        => $member->phone ?: '-',
                'karma_points' => (int) ($member->karma_points ?? 0),
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Chore wheel data retrieved successfully.',
            'data'    => [
                'board'         => $board,
                'history'       => $history,
                'master_chores' => $masterChores,
                'members'       => $members,
                'pagination'    => [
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

    public function masterIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $includeInactive = $user->can('chore edit');
        $chores = $this->choreService->getMasterChores($includeInactive)
            ->map(fn(Chore $chore) => $this->formatChore($chore))
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Master chores retrieved successfully.',
            'data'    => $chores,
        ]);
    }

    public function storeChore(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'chore_name'          => 'required|string|max:120',
            'icon'                => 'nullable|string|max:20',
            'frequency'           => 'required|integer|in:1,2',
            'default_fine_amount' => 'required|numeric|min:1|max:5000',
            'order_seq'           => 'nullable|integer|min:1|max:999',
            'description'         => 'nullable|string|max:500',
            'status'              => 'nullable|integer|in:1,2',
        ]);

        try {
            $chore = $this->choreService->createChore($validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Chore created successfully.',
                'data'    => $this->formatChore($chore),
            ], 201);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function updateChore(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'chore_name'          => 'sometimes|required|string|max:120',
            'icon'                => 'nullable|string|max:20',
            'frequency'           => 'sometimes|required|integer|in:1,2',
            'default_fine_amount' => 'sometimes|required|numeric|min:1|max:5000',
            'order_seq'           => 'nullable|integer|min:1|max:999',
            'description'         => 'nullable|string|max:500',
            'status'              => 'nullable|integer|in:1,2',
        ]);

        try {
            $chore = $this->choreService->updateChore($id, $validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Chore updated successfully.',
                'data'    => $this->formatChore($chore),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Chore not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function destroyChore(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore delete')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->choreService->deleteChore($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Chore deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Chore not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function seedDefaults(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $created = $this->choreService->seedDefaultChoresIfEmpty((int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => $created > 0
                    ? "{$created} default household chores added."
                    : 'Chores already exist.',
                'data'    => ['created' => $created],
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function rotate(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'duty_date' => 'nullable|date',
        ]);

        try {
            $dutyDate = $validated['duty_date'] ?? $this->choreService->getTodayDate();
            $result = $this->choreService->rotateWheelForDate($dutyDate, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => $result['created'] > 0
                    ? "Assigned {$result['created']} chore duties for {$result['duty_date']}."
                    : ($result['message'] ?? "All duties already assigned for {$result['duty_date']}."),
                'data'    => $result,
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function markDone(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'proof_image' => 'nullable|file|max:5120',
            'notes'       => 'nullable|string|max:255',
        ]);

        try {
            $log = $this->choreService->markDone(
                $id,
                $request->file('proof_image'),
                $validated['notes'] ?? null,
                (int) $user->id,
                $user->can('chore edit')
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Duty marked as done.',
                'data'    => $this->choreService->formatLog($log, (int) $user->id),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Chore log not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function overrideLog(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'duty_status'      => 'required|integer|in:1,2,3,4',
            'assigned_user_id' => 'nullable|integer|exists:users,id',
            'notes'            => 'nullable|string|max:255',
        ]);

        try {
            $log = $this->choreService->adminOverrideLog($id, $validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Duty status updated successfully.',
                'data'    => $this->choreService->formatLog($log, (int) $user->id),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Chore log not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function requestSwap(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'target_user_id' => 'nullable|integer|exists:users,id',
            'reason'         => 'nullable|string|max:255',
        ]);

        try {
            $swap = $this->choreService->requestSwap(
                $id,
                isset($validated['target_user_id']) ? (int) $validated['target_user_id'] : null,
                $validated['reason'] ?? null,
                (int) $user->id
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Swap request posted successfully.',
                'data'    => $this->choreService->formatSwap($swap),
            ], 201);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Chore log not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function acceptSwap(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $swap = $this->choreService->acceptSwap($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Swap accepted! You earned +20 Karma points.',
                'data'    => $this->choreService->formatSwap($swap),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Swap request not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function rejectSwap(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $swap = $this->choreService->rejectSwap($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Swap request rejected.',
                'data'    => $this->choreService->formatSwap($swap),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Swap request not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function cancelSwap(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->choreService->cancelSwap($id, (int) $user->id, $user->can('chore delete'));

            return response()->json([
                'status' => 'success',
                'message' => 'Swap request cancelled.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Swap request not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function swaps(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $swapStatus = (int) $request->input('swap_status', 0);
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $query = DutySwap::active()
            ->with(['choreLog.chore', 'requester', 'targetUser', 'accepter'])
            ->orderByDesc('id');

        if ($swapStatus > 0) {
            $query->where('swap_status', $swapStatus);
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Duty swaps retrieved successfully.',
            'data'    => [
                'items'      => collect($paginator->items())->map(fn(DutySwap $swap) => $this->choreService->formatSwap($swap))->values(),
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

    public function penalties(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $paginator = $this->penaltyFundService->getPaginatedPenalties([
            'per_page'       => $request->input('per_page', 10),
            'penalty_status' => $request->input('penalty_status', 0),
            'user_id'        => $request->input('user_id', 0),
            'search'         => $request->input('search', ''),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Penalties retrieved successfully.',
            'data'    => [
                'items'      => collect($paginator->items())->map(fn(Penalty $penalty) => $this->penaltyFundService->formatPenalty($penalty))->values(),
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

    public function settlePenalty(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $penalty = $this->penaltyFundService->settlePenalty($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Penalty marked as settled.',
                'data'    => $this->penaltyFundService->formatPenalty($penalty),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Penalty record not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function commonFund(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $overview = $this->penaltyFundService->getCommonFundOverview([
            'per_page'         => $request->input('per_page', 10),
            'transaction_type' => $request->input('transaction_type', 0),
            'search'           => $request->input('search', ''),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Common fund ledger retrieved successfully.',
            'data'    => $overview,
        ]);
    }

    public function storeCommonFundSpend(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('chore edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'transaction_type' => 'required|integer|in:2,3',
            'amount'           => 'required|numeric|min:1',
            'transaction_date' => 'nullable|date',
            'notes'            => 'nullable|string|max:255',
        ]);

        try {
            $entry = $this->penaltyFundService->recordFundSpend($validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Common fund expense recorded successfully.',
                'data'    => [
                    'id'                     => $entry->id,
                    'transaction_type'       => (int) $entry->transaction_type,
                    'transaction_type_label' => $entry->transaction_type_label,
                    'amount'                 => (float) $entry->amount,
                    'transaction_date'       => $entry->transaction_date?->format('Y-m-d') ?? '-',
                    'notes'                  => $entry->notes ?: '-',
                ],
            ], 201);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    private function formatChore(Chore $chore): array
    {
        return [
            'id'                  => $chore->id,
            'chore_name'          => $chore->chore_name,
            'icon'                => $chore->icon ?: '🧹',
            'frequency'           => (int) $chore->frequency,
            'frequency_label'     => $chore->frequency_label,
            'default_fine_amount' => (float) $chore->default_fine_amount,
            'order_seq'           => (int) $chore->order_seq,
            'description'         => $chore->description ?: '-',
            'status'              => (int) $chore->status,
            'status_label'        => $chore->status_label,
        ];
    }
}
