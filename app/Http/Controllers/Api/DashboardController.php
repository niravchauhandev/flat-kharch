<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(protected DashboardService $dashboardService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date'          => 'nullable|date',
            'activity_type' => 'nullable|string|in:all,expense,pool_payment',
            'search'        => 'nullable|string|max:100',
            'page'          => 'nullable|integer|min:1',
            'per_page'      => 'nullable|integer|min:1|max:50',
        ]);

        $data = $this->dashboardService->getCommandCenterData($request->user(), $validated);

        return response()->json([
            'status' => 'success',
            'data'   => $data,
        ]);
    }
}
