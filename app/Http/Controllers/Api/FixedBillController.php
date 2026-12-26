<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use App\Models\FixedBill;
use App\Models\FixedBillShare;
use App\Models\FixedBillTemplate;
use App\Models\MonthlyPool;
use App\Models\User;
use App\Services\FixedBillService;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FixedBillController extends Controller
{
    public function __construct(protected FixedBillService $fixedBillService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $now = Carbon::now(FixedBillService::TIMEZONE);
        $targetMonth = (int) ($request->input('target_month') ?: $now->month);
        $targetYear = (int) ($request->input('target_year') ?: $now->year);

        $filters = [
            'per_page'       => $request->input('per_page', 10),
            'search'         => $request->input('search', ''),
            'target_month'   => $targetMonth,
            'target_year'    => $targetYear,
            'bill_status'    => $request->input('bill_status', 0),
            'payment_source' => $request->input('payment_source', 0),
        ];

        $paginator = $this->fixedBillService->getPaginatedBills($filters);

        $bills = collect($paginator->items())
            ->map(fn(FixedBill $bill) => $this->formatBill($bill))
            ->values();

        $templates = $this->fixedBillService->getActiveTemplates()
            ->map(fn(FixedBillTemplate $template) => $this->formatTemplate($template))
            ->values();

        $summary = $this->fixedBillService->getSummary($targetMonth, $targetYear);

        $members = $this->fixedBillService->getActiveMembers()
            ->map(fn(User $member) => [
                'id'    => $member->id,
                'name'  => $member->name,
                'phone' => $member->phone ?: '-',
            ])
            ->values();

        $pools = $this->fixedBillService->getAvailablePools()
            ->map(fn(MonthlyPool $pool) => [
                'id'          => $pool->id,
                'pool_code'   => $pool->pool_code,
                'month_name'  => $pool->month_name,
                'target_year' => (int) $pool->target_year,
                'pool_status' => (int) $pool->pool_status,
            ])
            ->values();

        $categories = $this->fixedBillService->getActiveCategories()
            ->map(fn(ExpenseCategory $category) => [
                'id'   => $category->id,
                'name' => $category->name,
                'icon' => $category->icon ?: '',
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Fixed bills retrieved successfully.',
            'data'    => [
                'bills'      => $bills,
                'templates'  => $templates,
                'summary'    => $summary,
                'members'    => $members,
                'pools'      => $pools,
                'categories' => $categories,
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

    public function templates(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $templates = $this->fixedBillService->getActiveTemplates()
            ->map(fn(FixedBillTemplate $template) => $this->formatTemplate($template))
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Fixed bill templates retrieved successfully.',
            'data'    => $templates,
        ]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'bill_name'              => 'required|string|max:120',
            'bill_type'              => 'required|integer|in:1,2,3',
            'default_payment_source' => 'required|integer|in:1,2,3',
            'expense_category_id'    => 'nullable|integer|exists:expense_categories,id',
            'default_amount'         => 'nullable|numeric|min:0|max:99999999.99',
            'default_per_unit_rate'  => 'nullable|numeric|min:0|max:99999.99',
            'due_day'                => 'required|integer|min:1|max:28',
            'icon'                   => 'nullable|string|max:30',
            'notes'                  => 'nullable|string|max:1000',
        ]);

        try {
            $template = $this->fixedBillService->createTemplate($validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Recurring bill template created successfully.',
                'data'    => $this->formatTemplate($template),
            ], 201);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function updateTemplate(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'bill_name'              => 'required|string|max:120',
            'bill_type'              => 'required|integer|in:1,2,3',
            'default_payment_source' => 'required|integer|in:1,2,3',
            'expense_category_id'    => 'nullable|integer|exists:expense_categories,id',
            'default_amount'         => 'nullable|numeric|min:0|max:99999999.99',
            'default_per_unit_rate'  => 'nullable|numeric|min:0|max:99999.99',
            'due_day'                => 'required|integer|min:1|max:28',
            'icon'                   => 'nullable|string|max:30',
            'notes'                  => 'nullable|string|max:1000',
        ]);

        try {
            $template = $this->fixedBillService->updateTemplate($id, $validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Recurring bill template updated successfully.',
                'data'    => $this->formatTemplate($template),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Template not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function destroyTemplate(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill delete')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->fixedBillService->deleteTemplate($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Recurring bill template deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Template not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function seedDefaultTemplates(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $created = $this->fixedBillService->seedDefaultTemplates((int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => $created->count() > 0
                    ? $created->count() . ' starter bill template(s) added.'
                    : 'Starter bill templates already exist.',
                'data'    => $created->map(fn(FixedBillTemplate $t) => $this->formatTemplate($t))->values(),
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function generateMonthly(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $now = Carbon::now(FixedBillService::TIMEZONE);
        $validated = $request->validate([
            'target_month' => 'nullable|integer|min:1|max:12',
            'target_year'  => 'nullable|integer|min:2020|max:2100',
        ]);

        $targetMonth = (int) ($validated['target_month'] ?? $now->month);
        $targetYear = (int) ($validated['target_year'] ?? $now->year);

        try {
            $result = $this->fixedBillService->generateMonthlyBills($targetMonth, $targetYear, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => $result['created_count'] > 0
                    ? "Generated {$result['created_count']} bill(s) for {$targetMonth}/{$targetYear}."
                    : 'All active templates are already generated for this month.',
                'data'    => [
                    'created_count' => $result['created_count'],
                    'skipped_count' => $result['skipped_count'],
                ],
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'template_id'            => 'nullable|integer|exists:fixed_bill_templates,id',
            'monthly_pool_id'        => 'nullable|integer|exists:monthly_pools,id',
            'expense_category_id'    => 'nullable|integer|exists:expense_categories,id',
            'bill_name'              => 'required|string|max:120',
            'bill_type'              => 'required|integer|in:1,2,3',
            'payment_source'         => 'required|integer|in:1,2,3',
            'target_month'           => 'required|integer|min:1|max:12',
            'target_year'            => 'required|integer|min:2020|max:2100',
            'total_amount'           => 'nullable|numeric|min:0|max:99999999.99',
            'meter_previous_reading' => 'nullable|numeric|min:0|max:9999999.99',
            'meter_current_reading'  => 'nullable|numeric|min:0|max:9999999.99',
            'per_unit_rate'          => 'nullable|numeric|min:0|max:99999.99',
            'due_date'               => 'required|date',
            'bill_image'             => 'nullable|file|mimes:jpg,jpeg,png,gif,pdf|max:5120',
            'notes'                  => 'nullable|string|max:1000',
        ], [
            'bill_image.mimes' => 'Allowed file types: jpg, jpeg, png, gif, pdf.',
        ]);

        try {
            $bill = $this->fixedBillService->createBill(
                $validated,
                $request->file('bill_image'),
                (int) $user->id
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Fixed bill saved successfully.',
                'data'    => $this->formatBill($bill),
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
        if (!$user || !$user->can('fixed-bill list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $bill = $this->fixedBillService->findBillById($id);
        if (!$bill) {
            return response()->json([
                'status' => 'error',
                'message' => 'Fixed bill not found.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Fixed bill retrieved successfully.',
            'data'    => $this->formatBill($bill),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'monthly_pool_id'        => 'nullable|integer|exists:monthly_pools,id',
            'expense_category_id'    => 'nullable|integer|exists:expense_categories,id',
            'bill_name'              => 'required|string|max:120',
            'bill_type'              => 'required|integer|in:1,2,3',
            'payment_source'         => 'required|integer|in:1,2,3',
            'target_month'           => 'nullable|integer|min:1|max:12',
            'target_year'            => 'nullable|integer|min:2020|max:2100',
            'total_amount'           => 'nullable|numeric|min:0|max:99999999.99',
            'meter_previous_reading' => 'nullable|numeric|min:0|max:9999999.99',
            'meter_current_reading'  => 'nullable|numeric|min:0|max:9999999.99',
            'per_unit_rate'          => 'nullable|numeric|min:0|max:99999.99',
            'due_date'               => 'nullable|date',
            'bill_image'             => 'nullable|file|mimes:jpg,jpeg,png,gif,pdf|max:5120',
            'remove_bill'            => 'nullable',
            'notes'                  => 'nullable|string|max:1000',
        ], [
            'bill_image.mimes' => 'Allowed file types: jpg, jpeg, png, gif, pdf.',
        ]);

        try {
            $bill = $this->fixedBillService->updateBill(
                $id,
                $validated,
                $request->file('bill_image'),
                (int) $user->id
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Fixed bill updated successfully.',
                'data'    => $this->formatBill($bill),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Fixed bill not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function pay(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'payment_source'  => 'required|integer|in:1,2',
            'payment_mode'    => 'required|integer|in:1,2,3,4',
            'monthly_pool_id' => 'nullable|integer|exists:monthly_pools,id',
            'paid_by'         => 'nullable|integer|exists:users,id',
            'paid_at'         => 'nullable|date',
            'bill_image'      => 'nullable|file|mimes:jpg,jpeg,png,gif,pdf|max:5120',
            'notes'           => 'nullable|string|max:1000',
        ], [
            'bill_image.mimes' => 'Allowed file types: jpg, jpeg, png, gif, pdf.',
        ]);

        try {
            $result = $this->fixedBillService->payBill(
                $id,
                $validated,
                $request->file('bill_image'),
                (int) $user->id
            );

            $message = "Bill marked as paid and expense {$result['expense_code']} created.";
            if (!empty($result['pool_shortfall_warning'])) {
                $message = $result['pool_shortfall_warning'];
            }

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data'    => [
                    'bill'                   => $this->formatBill($result['bill']),
                    'expense_code'           => $result['expense_code'],
                    'pool_shortfall_warning' => $result['pool_shortfall_warning'],
                ],
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Fixed bill not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function recordSharePayment(Request $request, int $shareId): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'paid_amount'           => 'required|numeric|min:0|max:99999999.99',
            'payment_mode'          => 'nullable|integer|in:1,2,3,4',
            'transaction_reference' => 'nullable|string|max:120',
            'payment_date'          => 'nullable|date',
            'notes'                 => 'nullable|string|max:1000',
        ]);

        try {
            $share = $this->fixedBillService->recordSharePayment($shareId, $validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Member share payment recorded successfully.',
                'data'    => $this->formatShare($share),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Share record not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function whatsappReminder(Request $request, int $shareId): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $url = $this->fixedBillService->generateShareWhatsAppUrl($shareId);

            return response()->json([
                'status' => 'success',
                'message' => 'WhatsApp reminder link ready.',
                'data'    => ['url' => $url],
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Share record not found.',
            ], 404);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('fixed-bill delete')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->fixedBillService->deleteBill($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Fixed bill deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Fixed bill not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    private function formatTemplate(FixedBillTemplate $template): array
    {
        return [
            'id'                           => $template->id,
            'bill_name'                    => $template->bill_name,
            'bill_type'                    => (int) $template->bill_type,
            'bill_type_label'              => $template->bill_type_label,
            'default_payment_source'       => (int) $template->default_payment_source,
            'default_payment_source_label' => $template->default_payment_source_label,
            'expense_category_id'          => $template->expense_category_id,
            'category_name'                => $template->expenseCategory?->name ?? '-',
            'default_amount'               => $template->default_amount !== null ? (float) $template->default_amount : null,
            'default_per_unit_rate'        => $template->default_per_unit_rate !== null ? (float) $template->default_per_unit_rate : null,
            'due_day'                      => (int) $template->due_day,
            'icon'                         => $template->icon ?: '',
            'notes'                        => $template->notes ?: '',
            'status'                       => (int) $template->status,
        ];
    }

    private function formatBill(FixedBill $bill): array
    {
        $shares = $bill->shares
            ->map(fn(FixedBillShare $share) => $this->formatShare($share))
            ->values();

        $collectedAmount = (int) $bill->payment_source === FixedBill::PAYMENT_SOURCE_DIRECT_SHARES
            ? round((float) $shares->sum('paid_amount'), 2)
            : ((int) $bill->bill_status === FixedBill::BILL_STATUS_PAID ? round((float) $bill->total_amount, 2) : 0.00);

        $pendingAmount = round(max(0.00, (float) $bill->total_amount - $collectedAmount), 2);
        $progress = (float) $bill->total_amount > 0
            ? min(100, max(0, (int) round(($collectedAmount / (float) $bill->total_amount) * 100)))
            : 0;

        $isOverdue = $bill->due_date
            && (int) $bill->bill_status !== FixedBill::BILL_STATUS_PAID
            && $bill->due_date->lt(Carbon::now(FixedBillService::TIMEZONE)->startOfDay());

        return [
            'id'                     => $bill->id,
            'bill_code'              => $bill->bill_code,
            'template_id'            => $bill->template_id,
            'template_icon'          => $bill->template?->icon ?: '',
            'monthly_pool_id'        => $bill->monthly_pool_id,
            'pool_code'              => $bill->monthlyPool?->pool_code ?? '-',
            'expense_id'             => $bill->expense_id,
            'expense_code'           => $bill->expense?->expense_code ?? '-',
            'expense_category_id'    => $bill->expense_category_id,
            'category_name'          => $bill->expenseCategory?->name ?? '-',
            'bill_name'              => $bill->bill_name ?: '-',
            'bill_type'              => (int) $bill->bill_type,
            'bill_type_label'        => $bill->bill_type_label,
            'payment_source'         => (int) $bill->payment_source,
            'payment_source_label'   => $bill->payment_source_label,
            'payment_mode'           => $bill->payment_mode,
            'payment_mode_label'     => $bill->payment_mode_label,
            'target_month'           => (int) $bill->target_month,
            'month_name'             => $bill->month_name,
            'target_year'            => (int) $bill->target_year,
            'total_amount'           => (float) $bill->total_amount,
            'collected_amount'       => $collectedAmount,
            'pending_amount'         => $pendingAmount,
            'progress_percentage'    => $progress,
            'meter_previous_reading' => $bill->meter_previous_reading !== null ? (float) $bill->meter_previous_reading : null,
            'meter_current_reading'  => $bill->meter_current_reading !== null ? (float) $bill->meter_current_reading : null,
            'units_consumed'         => $bill->units_consumed !== null ? (float) $bill->units_consumed : null,
            'per_unit_rate'          => $bill->per_unit_rate !== null ? (float) $bill->per_unit_rate : null,
            'per_head_share'         => (float) $bill->per_head_share,
            'member_count'           => (int) $bill->member_count,
            'due_date'               => $bill->due_date?->format('Y-m-d') ?? '-',
            'is_overdue'             => $isOverdue,
            'paid_by'                => $bill->paid_by,
            'payer_name'             => $bill->payer?->name ?? '-',
            'paid_at'                => $bill->paid_at?->timezone(FixedBillService::TIMEZONE)->format('Y-m-d H:i') ?? '-',
            'bill_image'             => $bill->bill_image,
            'bill_image_url'         => $bill->bill_image_url,
            'is_bill_pdf'            => $bill->is_bill_pdf,
            'bill_status'            => (int) $bill->bill_status,
            'bill_status_label'      => $bill->bill_status_label,
            'notes'                  => $bill->notes ?: '',
            'shares'                 => $shares,
            'status'                 => (int) $bill->status,
        ];
    }

    private function formatShare(FixedBillShare $share): array
    {
        return [
            'id'                    => $share->id,
            'fixed_bill_id'         => $share->fixed_bill_id,
            'user_id'               => $share->user_id,
            'member_name'           => $share->user?->name ?? '-',
            'member_phone'          => $share->user?->phone ?: '-',
            'expected_amount'       => (float) $share->expected_amount,
            'paid_amount'           => (float) $share->paid_amount,
            'pending_amount'        => round(max(0.00, (float) $share->expected_amount - (float) $share->paid_amount), 2),
            'payment_status'        => (int) $share->payment_status,
            'payment_status_label'  => $share->payment_status_label,
            'payment_mode'          => $share->payment_mode,
            'payment_mode_label'    => $share->payment_mode_label,
            'transaction_reference' => $share->transaction_reference ?: '-',
            'payment_date'          => $share->payment_date?->format('Y-m-d') ?? '-',
            'notes'                 => $share->notes ?: '',
        ];
    }
}
