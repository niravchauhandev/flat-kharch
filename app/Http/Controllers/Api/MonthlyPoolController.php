<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MonthlyPool;
use App\Models\MonthlyPoolContribution;
use App\Services\MonthlyPoolService;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonthlyPoolController extends Controller
{
    public function __construct(protected MonthlyPoolService $monthlyPoolService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $result = $this->monthlyPoolService->getPaginatedPools([
            'per_page' => $request->input('per_page', 10),
            'search'   => $request->input('search', ''),
        ]);

        $paginator = $result['paginator'];
        $pools = collect($paginator->items())->map(fn (MonthlyPool $pool) => $this->formatPoolSummary($pool))->values();

        $activePoolSummary = null;
        if ($result['active_pool_details']) {
            $details = $result['active_pool_details'];
            $activePoolSummary = [
                'pool'              => $this->formatPoolSummary($details['pool']),
                'total_members'     => $details['total_members'],
                'total_target'      => $details['total_target'],
                'total_collected'   => $details['total_collected'],
                'remaining_target'  => $details['remaining_target'],
                'paid_count'        => $details['paid_count'],
                'pending_count'     => $details['pending_count'],
                'partial_count'     => $details['partial_count'],
                'percentage'        => $details['percentage'],
                'financial_summary' => $details['financial_summary'],
            ];
        }

        return response()->json([
            'status' => 'success',
            'data'    => [
                'pools'               => $pools,
                'active_pool_summary' => $activePoolSummary,
                'months'              => config('constants.MONTHS', []),
                'defaults'            => [
                    'month' => Carbon::now()->month,
                    'year'  => Carbon::now()->year,
                ],
                'pagination'          => [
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
        if (!$user || !$user->can('monthly-pool add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'target_month'             => 'required|integer|between:1,12',
            'target_year'              => 'required|integer|min:2020|max:2099',
            'target_amount_per_member' => 'required|numeric|min:1',
            'opening_balance'          => 'nullable|numeric|min:0',
            'notes'                    => 'nullable|string|max:500',
        ]);

        try {
            $pool = $this->monthlyPoolService->storeMonthlyPool($validated, $user->id);

            return response()->json([
                'status' => 'success',
                'message' => "Monthly pool cycle {$pool->pool_code} successfully initialized.",
                'data'    => $this->formatPoolSummary($pool->fresh('contributions')),
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $details = $this->monthlyPoolService->getPoolDetails($id);

        return response()->json([
            'status' => 'success',
            'data'    => [
                'pool'              => $this->formatPoolSummary($details['pool']),
                'total_members'     => $details['total_members'],
                'total_target'      => $details['total_target'],
                'total_collected'   => $details['total_collected'],
                'remaining_target'  => $details['remaining_target'],
                'paid_count'        => $details['paid_count'],
                'pending_count'     => $details['pending_count'],
                'partial_count'     => $details['partial_count'],
                'percentage'        => $details['percentage'],
                'financial_summary' => $details['financial_summary'],
                'contributions'     => $details['contributions']->map(fn (MonthlyPoolContribution $c) => $this->formatContribution($c))->values(),
            ],
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'target_amount_per_member' => 'required|numeric|min:1',
            'opening_balance'          => 'nullable|numeric|min:0',
            'pool_status'              => 'required|in:1,2',
            'notes'                    => 'nullable|string|max:500',
        ]);

        try {
            $pool = $this->monthlyPoolService->updateMonthlyPool($id, $validated, $user->id);

            return response()->json([
                'status' => 'success',
                'message' => "Monthly pool cycle {$pool->pool_code} successfully updated.",
                'data'    => $this->formatPoolSummary($pool->fresh('contributions')),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function closePool(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'create_next_pool'              => 'nullable|boolean',
            'next_target_amount_per_member' => 'nullable|numeric|min:1|max:99999999.99',
            'notes'                         => 'nullable|string|max:500',
        ]);

        try {
            $result = $this->monthlyPoolService->closeMonthlyPool($id, $validated, (int) $user->id);

            $message = match ($result['rollover_action']) {
                'created_next'     => "Pool {$result['closed_pool']->pool_code} closed. Surplus ₹" . number_format($result['rollover_amount'], 2) . " rolled over into new pool {$result['next_pool']->pool_code}.",
                'updated_existing' => "Pool {$result['closed_pool']->pool_code} closed. Surplus ₹" . number_format($result['rollover_amount'], 2) . " rolled over into {$result['next_pool']->pool_code}.",
                default            => "Pool {$result['closed_pool']->pool_code} closed. Closing rollover balance: ₹" . number_format($result['rollover_amount'], 2) . '.',
            };

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data'    => [
                    'closed_pool'       => $this->formatPoolSummary($result['closed_pool']),
                    'next_pool'         => $result['next_pool'] ? $this->formatPoolSummary($result['next_pool']) : null,
                    'rollover_action'   => $result['rollover_action'],
                    'rollover_amount'   => $result['rollover_amount'],
                    'financial_summary' => $result['financial_summary'],
                ],
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Monthly pool cycle not found.',
            ], 404);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool delete')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->monthlyPoolService->togglePoolStatus($id, 3, $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Monthly pool cycle successfully deleted.',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function recordPayment(Request $request, int $contributionId): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'paid_amount'           => 'required|numeric|min:0',
            'payment_mode'          => 'required|in:1,2,3,4',
            'transaction_reference' => 'nullable|string|max:100',
            'payment_date'          => 'required|date',
            'notes'                 => 'nullable|string|max:300',
        ]);

        try {
            $contribution = $this->monthlyPoolService->recordContributionPayment($contributionId, $validated, $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Flatmate contribution payment successfully recorded.',
                'data'    => $this->formatContribution($contribution->fresh('user')),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function whatsappReminder(Request $request, int $contributionId): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $url = $this->monthlyPoolService->generateWhatsAppReminderUrl($contributionId);

            return response()->json([
                'status' => 'success',
                'url'     => $url,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    private function formatPoolSummary(MonthlyPool $pool): array
    {
        $activeContributions = $pool->contributions->where('status', 1);
        $collected = (float) $activeContributions->sum('paid_amount');
        $target = (float) $pool->total_target_amount;
        $percentage = $target > 0 ? min(100, max(0, (int) round(($collected / $target) * 100))) : 0;

        return [
            'id'                       => $pool->id,
            'pool_code'                => $pool->pool_code,
            'target_month'             => $pool->target_month,
            'target_year'              => $pool->target_year,
            'month_name'               => $pool->month_name,
            'target_amount_per_member' => (float) $pool->target_amount_per_member,
            'total_target_amount'      => $target,
            'opening_balance'          => (float) $pool->opening_balance,
            'total_collected'          => $collected,
            'remaining_target'         => max(0.0, $target - $collected),
            'percentage'               => $percentage,
            'pool_status'              => $pool->pool_status,
            'pool_status_label'        => $pool->isOngoing() ? 'Ongoing' : 'Closed',
            'status'                   => $pool->status,
            'notes'                    => $pool->notes,
        ];
    }

    private function formatContribution(MonthlyPoolContribution $contribution): array
    {
        $member = $contribution->user;

        return [
            'id'                    => $contribution->id,
            'monthly_pool_id'       => $contribution->monthly_pool_id,
            'user_id'               => $contribution->user_id,
            'user'                  => $member ? [
                'id'         => $member->id,
                'name'       => $member->name,
                'phone'      => $member->phone,
                'email'      => $member->email,
                'avatar_url' => $member->avatar_url,
            ] : null,
            'expected_amount'       => (float) $contribution->expected_amount,
            'paid_amount'           => (float) $contribution->paid_amount,
            'payment_status'        => $contribution->payment_status,
            'payment_status_name'   => $contribution->payment_status_name,
            'payment_mode'          => $contribution->payment_mode,
            'payment_mode_name'     => $contribution->payment_mode_name,
            'transaction_reference' => $contribution->transaction_reference,
            'payment_date'          => $contribution->payment_date?->format('Y-m-d'),
            'notes'                 => $contribution->notes,
        ];
    }
}
