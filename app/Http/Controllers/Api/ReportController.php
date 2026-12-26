<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReportController extends Controller
{
    public function __construct(protected ReportService $reportService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('report list')) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'monthly_pool_id' => ['nullable', 'integer', 'min:1'],
            'month'           => ['nullable', 'integer', 'min:1', 'max:12'],
            'year'            => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'category_id'     => ['nullable', 'integer', 'min:1'],
            'payment_source'  => ['nullable', 'integer', 'in:1,2,3'],
            'paid_by'         => ['nullable', 'integer', 'min:1'],
            'entry_type'      => ['nullable', 'string', 'in:all,expense,pool_payment,cash_advance,penalty'],
            'search'          => ['nullable', 'string', 'max:100'],
            'page'            => ['nullable', 'integer', 'min:1'],
            'per_page'        => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $data = $this->reportService->getReportData($validated);

        return response()->json([
            'status'  => 'success',
            'message' => 'Financial report retrieved successfully.',
            'data'    => $data,
        ]);
    }

    public function exportPdf(Request $request): Response|JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('report export')) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'monthly_pool_id' => ['nullable', 'integer', 'min:1'],
            'month'           => ['nullable', 'integer', 'min:1', 'max:12'],
            'year'            => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'category_id'     => ['nullable', 'integer', 'min:1'],
            'payment_source'  => ['nullable', 'integer', 'in:1,2,3'],
            'paid_by'         => ['nullable', 'integer', 'min:1'],
            'entry_type'      => ['nullable', 'string', 'in:all,expense,pool_payment,cash_advance,penalty'],
            'search'          => ['nullable', 'string', 'max:100'],
        ]);

        $statementData = $this->reportService->getPdfStatementData($validated, $user);

        $pdf = Pdf::loadView('reports.monthly_statement', $statementData)
            ->setPaper('a4', 'portrait')
            ->setOption('isPhpEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download($statementData['file_name']);
    }
}
