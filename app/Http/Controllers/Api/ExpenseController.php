<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseSplit;
use App\Models\MonthlyPool;
use App\Models\User;
use App\Services\ExpenseService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function __construct(protected ExpenseService $expenseService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('expense list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $filters = [
            'per_page'        => $request->input('per_page', 10),
            'search'          => $request->input('search', ''),
            'category_id'     => $request->input('category_id', 0),
            'monthly_pool_id' => $request->input('monthly_pool_id', 0),
            'paid_by'         => $request->input('paid_by', 0),
            'payment_source'  => $request->input('payment_source', 0),
            'date_from'       => $request->input('date_from', ''),
            'date_to'         => $request->input('date_to', ''),
        ];

        $paginator = $this->expenseService->getPaginatedExpenses($filters);

        $expenses = collect($paginator->items())
            ->map(fn(Expense $expense) => $this->formatExpense($expense))
            ->values();

        $summary = $this->expenseService->getSummary($filters);

        $categories = $this->expenseService->getActiveCategories()
            ->map(fn(ExpenseCategory $category) => $this->formatCategory($category))
            ->values();

        $members = $this->expenseService->getActiveMembers()
            ->map(fn(User $member) => [
                'id'    => $member->id,
                'name'  => $member->name,
                'phone' => $member->phone,
            ])
            ->values();

        $pools = $this->expenseService->getAvailablePools()
            ->map(fn(MonthlyPool $pool) => [
                'id'          => $pool->id,
                'pool_code'   => $pool->pool_code,
                'month_name'  => $pool->month_name,
                'target_year' => $pool->target_year,
                'pool_status' => $pool->pool_status,
            ])
            ->values();

        $advances = $this->expenseService->getAvailableAdvances()
            ->map(fn(CashAdvance $advance) => [
                'id'              => $advance->id,
                'advance_code'    => $advance->advance_code,
                'user_id'         => $advance->user_id,
                'member_name'     => $advance->user?->name ?? '-',
                'monthly_pool_id' => $advance->monthly_pool_id,
                'advance_amount'  => (float) $advance->advance_amount,
                'purpose'         => $advance->purpose ?: '-',
                'advance_status'  => (int) $advance->advance_status,
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Expenses retrieved successfully.',
            'data'    => [
                'expenses'   => $expenses,
                'summary'    => $summary,
                'categories' => $categories,
                'members'    => $members,
                'pools'      => $pools,
                'advances'   => $advances,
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

    public function categories(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('expense list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $categories = $this->expenseService->getActiveCategories()
            ->map(fn(ExpenseCategory $category) => $this->formatCategory($category))
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Expense categories retrieved successfully.',
            'data'    => $categories,
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('expense add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'name'          => 'required|string|max:100',
            'icon'          => 'nullable|string|max:50',
            'color_code'    => 'nullable|string|max:20',
            'category_type' => 'nullable|integer|in:1,2',
        ]);

        try {
            $category = $this->expenseService->createCategory($validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Expense category saved successfully.',
                'data'    => $this->formatCategory($category),
            ], 201);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('expense edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'name'          => 'required|string|max:100',
            'icon'          => 'nullable|string|max:50',
            'color_code'    => 'nullable|string|max:20',
            'category_type' => 'nullable|integer|in:1,2',
        ]);

        try {
            $category = $this->expenseService->updateCategory($id, $validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Expense category updated successfully.',
                'data'    => $this->formatCategory($category),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Expense category not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function destroyCategory(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('expense delete')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->expenseService->deleteCategory($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Expense category deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Expense category not found.',
            ], 404);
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
        if (!$user || !$user->can('expense add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'title'           => 'required|string|max:255',
            'category_id'     => 'required|integer|exists:expense_categories,id',
            'monthly_pool_id' => 'nullable|integer|exists:monthly_pools,id',
            'cash_advance_id' => 'nullable|integer|exists:cash_advances,id',
            'total_amount'    => 'required|numeric|min:0.01|max:99999999.99',
            'paid_by'         => 'required|integer|exists:users,id',
            'expense_date'    => 'required|date',
            'payment_source'  => 'required|integer|in:1,2,3',
            'payment_mode'    => 'required|integer|in:1,2,3,4',
            'split_type'      => 'required|integer|in:1,2,3',
            'split_member_ids' => 'nullable',
            'custom_splits'   => 'nullable',
            'bill_image'      => 'nullable|file|mimes:jpg,jpeg,png,gif,pdf|max:5120',
            'notes'           => 'nullable|string|max:1000',
        ], [
            'bill_image.mimes' => 'Allowed file types: jpg, jpeg, png, gif, pdf.',
        ]);

        try {
            $expense = $this->expenseService->createExpense(
                $validated,
                $request->file('bill_image'),
                (int) $user->id
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Expense logged successfully.',
                'data'    => $this->formatExpense($expense),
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
        if (!$user || !$user->can('expense list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $expense = $this->expenseService->findExpenseById($id);

        if (!$expense) {
            return response()->json([
                'status' => 'error',
                'message' => 'Expense record not found.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Expense retrieved successfully.',
            'data'    => $this->formatExpense($expense),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('expense edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'title'           => 'required|string|max:255',
            'category_id'     => 'required|integer|exists:expense_categories,id',
            'monthly_pool_id' => 'nullable|integer|exists:monthly_pools,id',
            'cash_advance_id' => 'nullable|integer|exists:cash_advances,id',
            'total_amount'    => 'required|numeric|min:0.01|max:99999999.99',
            'paid_by'         => 'required|integer|exists:users,id',
            'expense_date'    => 'required|date',
            'payment_source'  => 'required|integer|in:1,2,3',
            'payment_mode'    => 'required|integer|in:1,2,3,4',
            'split_type'      => 'required|integer|in:1,2,3',
            'split_member_ids' => 'nullable',
            'custom_splits'   => 'nullable',
            'bill_image'      => 'nullable|file|mimes:jpg,jpeg,png,gif,pdf|max:5120',
            'remove_bill'     => 'nullable',
            'notes'           => 'nullable|string|max:1000',
        ], [
            'bill_image.mimes' => 'Allowed file types: jpg, jpeg, png, gif, pdf.',
        ]);

        try {
            $expense = $this->expenseService->updateExpense(
                $id,
                $validated,
                $request->file('bill_image'),
                (int) $user->id
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Expense updated successfully.',
                'data'    => $this->formatExpense($expense),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Expense record not found.',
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
        if (!$user || !$user->can('expense delete')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->expenseService->deleteExpense($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Expense deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Expense record not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    private function formatCategory(ExpenseCategory $category): array
    {
        return [
            'id'                  => $category->id,
            'name'                => $category->name,
            'icon'                => $category->icon ?: '',
            'color_code'          => $category->color_code ?: '#0EA5E9',
            'category_type'       => (int) $category->category_type,
            'category_type_label' => $category->category_type_label,
            'status'              => (int) $category->status,
        ];
    }

    private function formatExpense(Expense $expense): array
    {
        $category = $expense->category;
        $payer = $expense->payer;
        $pool = $expense->monthlyPool;
        $advance = $expense->cashAdvance;

        $splits = $expense->splits
            ->map(fn(ExpenseSplit $split) => [
                'id'                      => $split->id,
                'user_id'                 => $split->user_id,
                'member_name'             => $split->user?->name ?? '-',
                'share_amount'            => (float) $split->share_amount,
                'settlement_status'       => (int) $split->settlement_status,
                'settlement_status_label' => $split->settlement_status_label,
            ])
            ->values();

        return [
            'id'                   => $expense->id,
            'expense_code'         => $expense->expense_code,
            'title'                => $expense->title ?: '-',
            'category_id'          => $expense->category_id,
            'category_name'        => $category?->name ?? '-',
            'category_icon'        => $category?->icon ?? '',
            'category_color'       => $category?->color_code ?? '#0EA5E9',
            'category_type'        => (int) ($category?->category_type ?? 1),
            'monthly_pool_id'      => $expense->monthly_pool_id,
            'pool_code'            => $pool?->pool_code ?? '-',
            'cash_advance_id'      => $expense->cash_advance_id,
            'advance_code'         => $advance?->advance_code ?? '-',
            'total_amount'         => (float) $expense->total_amount,
            'paid_by'              => $expense->paid_by,
            'payer_name'           => $payer?->name ?? '-',
            'expense_date'         => $expense->expense_date?->format('Y-m-d') ?? '-',
            'payment_source'       => (int) $expense->payment_source,
            'payment_source_label' => $expense->payment_source_label,
            'payment_mode'         => (int) $expense->payment_mode,
            'payment_mode_label'   => $expense->payment_mode_label,
            'split_type'           => (int) $expense->split_type,
            'split_type_label'     => $expense->split_type_label,
            'split_count'          => $splits->count(),
            'splits'               => $splits,
            'bill_image'           => $expense->bill_image,
            'bill_image_url'       => $expense->bill_image_url,
            'is_bill_pdf'          => $expense->is_bill_pdf,
            'notes'                => $expense->notes,
            'status'               => (int) $expense->status,
        ];
    }
}
