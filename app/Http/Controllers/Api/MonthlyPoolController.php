<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MonthlyPool;
use App\Models\MonthlyPoolContribution;
use App\Services\MonthlyPoolService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonthlyPoolController extends Controller
{
    public function __construct(protected MonthlyPoolService $monthlyPoolService)
    {
    }

    /**
     * List monthly pools with active pool summary and pagination/search
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool list')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 10)));
        $search = trim((string) $request->input('search', ''));

        $query = MonthlyPool::with('contributions')->where('status', '!=', 3);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('pool_code', 'like', "%{$search}%")
                    ->orWhere('target_year', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $pools = collect($paginator->items())->map(fn (MonthlyPool $pool) => $this->formatPoolSummary($pool))->values();

        // Active ongoing pool summary cards
        $activePool = MonthlyPool::where('pool_status', 1)
            ->where('status', 1)
            ->latest('id')
            ->first();

        $activePoolSummary = null;
        if ($activePool) {
            $details = $this->monthlyPoolService->getPoolDetails($activePool->id);
            $activePoolSummary = [
                'pool'             => $this->formatPoolSummary($details['pool']),
                'total_members'    => $details['total_members'],
                'total_target'     => $details['total_target'],
                'total_collected'  => $details['total_collected'],
                'remaining_target' => $details['remaining_target'],
                'paid_count'       => $details['paid_count'],
                'pending_count'    => $details['pending_count'],
                'partial_count'    => $details['partial_count'],
                'percentage'       => $details['percentage'],
            ];
        }

        return response()->json([
            'success' => true,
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
                ],
            ],
        ]);
    }

    /**
     * Create and initialize a new monthly pool cycle
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool add')) {
            return response()->json([
                'success' => false,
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
                'success' => true,
                'message' => "Monthly pool cycle {$pool->pool_code} successfully initialized.",
                'data'    => $this->formatPoolSummary($pool->fresh('contributions')),
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Get detailed pool info and member contribution ledger
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool list')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $details = $this->monthlyPoolService->getPoolDetails($id);

        return response()->json([
            'success' => true,
            'data'    => [
                'pool'             => $this->formatPoolSummary($details['pool']),
                'total_members'    => $details['total_members'],
                'total_target'     => $details['total_target'],
                'total_collected'  => $details['total_collected'],
                'remaining_target' => $details['remaining_target'],
                'paid_count'       => $details['paid_count'],
                'pending_count'    => $details['pending_count'],
                'partial_count'    => $details['partial_count'],
                'percentage'       => $details['percentage'],
                'contributions'    => $details['contributions']->map(fn (MonthlyPoolContribution $c) => $this->formatContribution($c))->values(),
            ],
        ]);
    }

    /**
     * Update monthly pool cycle details
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool edit')) {
            return response()->json([
                'success' => false,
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
                'success' => true,
                'message' => "Monthly pool cycle {$pool->pool_code} successfully updated.",
                'data'    => $this->formatPoolSummary($pool->fresh('contributions')),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Soft-delete a monthly pool cycle
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool delete')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->monthlyPoolService->togglePoolStatus($id, 3, $user->id);

            return response()->json([
                'success' => true,
                'message' => 'Monthly pool cycle successfully deleted.',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Record or update a flatmate's contribution payment
     */
    public function recordPayment(Request $request, int $contributionId): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool edit')) {
            return response()->json([
                'success' => false,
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
                'success' => true,
                'message' => 'Flatmate contribution payment successfully recorded.',
                'data'    => $this->formatContribution($contribution->fresh('user')),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Generate WhatsApp payment reminder URL for a contribution
     */
    public function whatsappReminder(Request $request, int $contributionId): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('monthly-pool list')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $url = $this->monthlyPoolService->generateWhatsAppReminderUrl($contributionId);

            return response()->json([
                'success' => true,
                'url'     => $url,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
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
