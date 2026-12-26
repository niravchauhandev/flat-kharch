<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CronService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CronController extends Controller
{
    public function __construct(private readonly CronService $cronService)
    {
    }

    public function run(Request $request): JsonResponse
    {
        if (!$this->cronService->isConfigured()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Cron trigger is not configured.',
            ], 503);
        }

        $providedSecret = $request->header('X-Cron-Secret') ?: $request->bearerToken();

        if (!$this->cronService->verifySecret($providedSecret)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Unauthorized cron request.',
            ], 403);
        }

        $result = $this->cronService->runSchedule();

        return response()->json([
            'status'  => $result['status'],
            'message' => $result['message'],
            'data'    => $result['data'],
        ], $result['status_code']);
    }
}
