<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashAdvance;
use App\Models\MonthlyPool;
use App\Models\User;
use App\Services\CashAdvanceService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashAdvanceController extends Controller
{
    public function __construct(protected CashAdvanceService $cashAdvanceService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('cash-advance list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $monthlyPoolId = (int) $request->input('monthly_pool_id', 0);

        $paginator = $this->cashAdvanceService->getPaginatedAdvances([
            'per_page'        => $request->input('per_page', 10),
            'search'          => $request->input('search', ''),
            'advance_status'  => $request->input('advance_status', 0),
            'monthly_pool_id' => $monthlyPoolId,
        ]);

        $advances = collect($paginator->items())
            ->map(fn(CashAdvance $advance) => $this->formatAdvance($advance))
            ->values();

        $summary = $this->cashAdvanceService->getDrawerSummary($monthlyPoolId > 0 ? $monthlyPoolId : null);

        $members = $this->cashAdvanceService->getActiveMembers()
            ->map(fn(User $member) => [
                'id'    => $member->id,
                'name'  => $member->name,
                'phone' => $member->phone,
            ])
            ->values();

        $pools = $this->cashAdvanceService->getAvailablePools()
            ->map(fn(MonthlyPool $pool) => [
                'id'          => $pool->id,
                'pool_code'   => $pool->pool_code,
                'month_name'  => $pool->month_name,
                'target_year' => $pool->target_year,
                'pool_status' => $pool->pool_status,
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Cash advances retrieved successfully.',
            'data'    => [
                'advances'   => $advances,
                'summary'    => $summary,
                'members'    => $members,
                'pools'      => $pools,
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
        if (!$user || !$user->can('cash-advance add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'user_id'         => 'required|integer|exists:users,id',
            'monthly_pool_id' => 'nullable|integer|exists:monthly_pools,id',
            'advance_amount'  => 'required|numeric|min:0.01|max:99999999.99',
            'purpose'         => 'required|string|max:255',
            'issued_date'     => 'required|date',
            'notes'           => 'nullable|string|max:1000',
        ]);

        try {
            $advance = $this->cashAdvanceService->issueAdvance($validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Cash advance issued successfully.',
                'data'    => $this->formatAdvance($advance),
            ], 201);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('cash-advance list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $advance = $this->cashAdvanceService->findAdvanceById($id);

        if (!$advance) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cash advance record not found.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Cash advance retrieved successfully.',
            'data'    => $this->formatAdvance($advance),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('cash-advance edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'user_id'         => 'required|integer|exists:users,id',
            'monthly_pool_id' => 'nullable|integer|exists:monthly_pools,id',
            'advance_amount'  => 'required|numeric|min:0.01|max:99999999.99',
            'purpose'         => 'required|string|max:255',
            'issued_date'     => 'required|date',
            'notes'           => 'nullable|string|max:1000',
        ]);

        try {
            $advance = $this->cashAdvanceService->updateAdvance($id, $validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Cash advance updated successfully.',
                'data'    => $this->formatAdvance($advance),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cash advance record not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function settle(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('cash-advance edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'settled_spend_amount'    => 'required|numeric|min:0|max:99999999.99',
            'unspent_returned_amount' => 'required|numeric|min:0|max:99999999.99',
            'settled_date'            => 'required|date',
            'notes'                   => 'nullable|string|max:1000',
        ]);

        try {
            $advance = $this->cashAdvanceService->settleAdvance($id, $validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Cash advance settlement saved successfully.',
                'data'    => $this->formatAdvance($advance),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cash advance record not found.',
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
        if (!$user || !$user->can('cash-advance delete')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->cashAdvanceService->deleteAdvance($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Cash advance deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cash advance record not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    private function formatAdvance(CashAdvance $advance): array
    {
        $member = $advance->user;
        $pool = $advance->monthlyPool;
        $approver = $advance->approver;

        return [
            'id'                      => $advance->id,
            'advance_code'            => $advance->advance_code,
            'user_id'                 => $advance->user_id,
            'member_name'             => $member?->name ?? '-',
            'member_avatar_url'       => $member?->avatar_url ?? '',
            'monthly_pool_id'         => $advance->monthly_pool_id,
            'pool_code'               => $pool?->pool_code ?? '-',
            'pool_period'             => $pool ? "{$pool->month_name} {$pool->target_year}" : '-',
            'advance_amount'          => (float) $advance->advance_amount,
            'purpose'                 => $advance->purpose ?: '-',
            'issued_date'             => $advance->issued_date?->format('Y-m-d') ?? '-',
            'settled_spend_amount'    => (float) $advance->settled_spend_amount,
            'unspent_returned_amount' => (float) $advance->unspent_returned_amount,
            'reimbursement_due'       => (float) $advance->reimbursement_due,
            'remaining_to_account'    => $advance->remaining_to_account,
            'settled_date'            => $advance->settled_date?->format('Y-m-d'),
            'advance_status'          => (int) $advance->advance_status,
            'advance_status_label'    => $advance->advance_status_label,
            'approved_by_name'        => $approver?->name ?? '-',
            'notes'                   => $advance->notes,
            'status'                  => (int) $advance->status,
        ];
    }
}
