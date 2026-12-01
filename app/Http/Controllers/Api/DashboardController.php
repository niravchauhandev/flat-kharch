<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MonthlyPool;
use App\Models\MonthlyPoolContribution;
use App\Models\User;
use App\Services\MonthlyPoolService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(protected MonthlyPoolService $monthlyPoolService)
    {
    }

    /**
     * Live dashboard overview from database (Active Pool, Flatmates, Recent Contributions)
     */
    public function index(Request $request): JsonResponse
    {
        $authUser = $request->user();

        $activeMembers = User::active()
            ->orderBy('role', 'asc')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'email', 'phone', 'role', 'avatar', 'status']);

        $totalMembersCount = User::count();
        $activeMembersCount = $activeMembers->count();
        $adminCount = $activeMembers->where('role', 1)->count();

        // Latest ongoing active pool, fallback to latest non-deleted pool
        $activePool = MonthlyPool::where('status', 1)
            ->where('pool_status', 1)
            ->latest('id')
            ->first()
            ?? MonthlyPool::where('status', '!=', 3)->latest('id')->first();

        $poolSummary = null;
        $myContribution = null;
        $recentContributions = [];

        if ($activePool) {
            $details = $this->monthlyPoolService->getPoolDetails($activePool->id);
            $pool = $details['pool'];

            $poolSummary = [
                'id'                       => $pool->id,
                'pool_code'                => $pool->pool_code,
                'month_name'               => $pool->month_name,
                'target_month'             => $pool->target_month,
                'target_year'              => $pool->target_year,
                'pool_status'              => $pool->pool_status,
                'target_amount_per_member' => (float) $pool->target_amount_per_member,
                'opening_balance'          => (float) $pool->opening_balance,
                'total_target'             => $details['total_target'],
                'total_collected'          => $details['total_collected'],
                'remaining_target'         => $details['remaining_target'],
                'percentage'               => $details['percentage'],
                'total_members'            => $details['total_members'],
                'paid_count'               => $details['paid_count'],
                'pending_count'            => $details['pending_count'],
                'partial_count'            => $details['partial_count'],
            ];

            $userRow = $details['contributions']->firstWhere('user_id', $authUser->id);
            if ($userRow) {
                $myContribution = [
                    'id'              => $userRow->id,
                    'expected_amount' => (float) $userRow->expected_amount,
                    'paid_amount'     => (float) $userRow->paid_amount,
                    'pending_amount'  => max(0.0, (float) $userRow->expected_amount - (float) $userRow->paid_amount),
                    'payment_status'  => $userRow->payment_status,
                    'status_label'    => $userRow->payment_status_name,
                ];
            }

            $recentContributions = MonthlyPoolContribution::with(['user', 'monthlyPool'])
                ->where('status', 1)
                ->where('monthly_pool_id', $activePool->id)
                ->orderByRaw('CASE WHEN payment_date IS NULL THEN 1 ELSE 0 END, payment_date DESC, updated_at DESC')
                ->take(8)
                ->get()
                ->map(function ($row) {
                    return [
                        'id'                    => $row->id,
                        'user_name'             => $row->user?->name ?? 'Unknown',
                        'user_phone'            => $row->user?->phone ?? '',
                        'avatar_url'            => $row->user?->avatar_url ?? '',
                        'expected_amount'       => (float) $row->expected_amount,
                        'paid_amount'           => (float) $row->paid_amount,
                        'payment_status'        => $row->payment_status,
                        'payment_status_name'   => $row->payment_status_name,
                        'payment_mode_name'     => $row->payment_mode_name,
                        'transaction_reference' => $row->transaction_reference,
                        'payment_date'          => $row->payment_date?->format('Y-m-d'),
                    ];
                })
                ->values();
        }

        $poolsCount = MonthlyPool::where('status', '!=', 3)->count();

        return response()->json([
            'success' => true,
            'data'    => [
                'stats' => [
                    'active_members' => $activeMembersCount,
                    'total_members'  => $totalMembersCount,
                    'admin_count'    => $adminCount,
                    'pools_count'    => $poolsCount,
                ],
                'active_pool'          => $poolSummary,
                'my_contribution'      => $myContribution,
                'recent_contributions' => $recentContributions,
                'members_preview'      => $activeMembers->take(6)->map(fn ($m) => [
                    'id'         => $m->id,
                    'name'       => $m->name,
                    'role'       => $m->role,
                    'avatar_url' => $m->avatar_url,
                ])->values(),
            ],
        ]);
    }
}
