<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryItem;
use App\Models\User;
use App\Services\GroceryService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroceryController extends Controller
{
    public function __construct(protected GroceryService $groceryService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('grocery list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $filters = [
            'per_page'     => $request->input('per_page', 10),
            'search'       => $request->input('search', ''),
            'view'         => $request->input('view', 'all'),
            'stock_status' => $request->input('stock_status', 0),
            'priority'     => $request->input('priority', 0),
            'category_id'  => $request->input('category_id', 0),
        ];

        $paginator = $this->groceryService->getPaginatedItems($filters);

        $items = collect($paginator->items())
            ->map(fn(InventoryItem $item) => $this->formatItem($item))
            ->values();

        $categories = $this->groceryService->getActiveCategories()
            ->map(fn(ExpenseCategory $category) => [
                'id'            => $category->id,
                'name'          => $category->name,
                'color_code'    => $category->color_code ?: '#0EA5E9',
                'category_type' => (int) $category->category_type,
            ])
            ->values();

        $members = $this->groceryService->getActiveMembers()
            ->map(fn(User $member) => [
                'id'   => $member->id,
                'name' => $member->name ?: '-',
            ])
            ->values();

        $pools = $this->groceryService->getAvailablePools()
            ->map(fn($pool) => [
                'id'    => $pool->id,
                'label' => trim(($pool->month_name ?? '') . ' ' . ($pool->target_year ?? '')) ?: '-',
            ])
            ->values();

        $advances = $this->groceryService->getAvailableAdvances()
            ->map(fn($advance) => [
                'id'    => $advance->id,
                'label' => "{$advance->advance_code} — " . ($advance->user?->name ?? '-') . ' (₹' . number_format((float) $advance->advance_amount, 0) . ')',
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Flat stock items retrieved successfully.',
            'data'    => [
                'items'      => $items,
                'summary'    => $this->groceryService->getSummary(),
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

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('grocery list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $item = $this->groceryService->findItemById($id);
        if (!$item) {
            return response()->json([
                'status' => 'error',
                'message' => 'Stock item not found.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Stock item retrieved successfully.',
            'data'    => $this->formatItem($item),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('grocery add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'item_name'          => 'required|string|max:150',
            'category_id'        => 'nullable|integer|exists:expense_categories,id',
            'stock_status'       => 'nullable|integer|in:1,2,3',
            'priority'           => 'nullable|integer|in:1,2',
            'suggested_quantity' => 'nullable|string|max:80',
            'estimated_cost'     => 'nullable|numeric|min:0|max:999999.99',
            'notes'              => 'nullable|string|max:255',
        ]);

        try {
            $item = $this->groceryService->createItem($validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Stock item added successfully.',
                'data'    => $this->formatItem($item),
            ], 201);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('grocery edit')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'item_name'          => 'required|string|max:150',
            'category_id'        => 'nullable|integer|exists:expense_categories,id',
            'stock_status'       => 'nullable|integer|in:1,2,3',
            'priority'           => 'nullable|integer|in:1,2',
            'suggested_quantity' => 'nullable|string|max:80',
            'estimated_cost'     => 'nullable|numeric|min:0|max:999999.99',
            'notes'              => 'nullable|string|max:255',
        ]);

        try {
            $item = $this->groceryService->updateItem($id, $validated, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Stock item updated successfully.',
                'data'    => $this->formatItem($item),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Stock item not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function updateStockStatus(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->can('grocery edit') && !$user->can('grocery add'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'stock_status' => 'required|integer|in:1,2,3',
            'priority'     => 'nullable|integer|in:1,2',
        ]);

        try {
            $item = $this->groceryService->updateStockStatus(
                $id,
                (int) $validated['stock_status'],
                isset($validated['priority']) ? (int) $validated['priority'] : null,
                (int) $user->id
            );

            $statusText = $item->stock_status_label;

            return response()->json([
                'status' => 'success',
                'message' => "{$item->item_name} marked as {$statusText}.",
                'data'    => $this->formatItem($item),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Stock item not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function markBought(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->can('grocery edit') && !$user->can('grocery add'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $convertToExpense = filter_var($request->input('convert_to_expense', false), FILTER_VALIDATE_BOOLEAN);
        if ($convertToExpense && !$user->can('expense add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'You do not have permission to create expenses.',
            ], 403);
        }

        $rawItemIds = $request->input('item_ids', []);
        if (is_string($rawItemIds)) {
            $decoded = json_decode($rawItemIds, true);
            $rawItemIds = is_array($decoded) ? $decoded : array_filter(explode(',', $rawItemIds));
        }

        $rawSelectedUserIds = $request->input('selected_user_ids', []);
        if (is_string($rawSelectedUserIds)) {
            $decoded = json_decode($rawSelectedUserIds, true);
            $rawSelectedUserIds = is_array($decoded) ? $decoded : [];
        }

        $request->merge([
            'item_ids'           => $rawItemIds,
            'selected_user_ids'  => $rawSelectedUserIds,
            'convert_to_expense' => $convertToExpense,
        ]);

        $billFile = $request->file('bill_image');
        if ($billFile && strtolower($billFile->getClientOriginalExtension()) === 'webp') {
            return response()->json([
                'status' => 'error',
                'message' => 'WebP images are not allowed. Please upload JPG, JPEG, PNG, GIF, or PDF.',
            ], 422);
        }

        $rules = [
            'item_ids'           => 'required|array|min:1',
            'item_ids.*'         => 'integer|exists:inventory_items,id',
            'convert_to_expense' => 'boolean',
            'paid_by'            => 'nullable|integer|exists:users,id',
            'expense_date'       => 'nullable|date',
            'notes'              => 'nullable|string|max:500',
        ];

        if ($convertToExpense) {
            $rules['title'] = 'nullable|string|max:255';
            $rules['category_id'] = 'required|integer|exists:expense_categories,id';
            $rules['total_amount'] = 'required|numeric|gt:0|max:9999999.99';
            $rules['payment_source'] = 'required|integer|in:1,2,3';
            $rules['payment_mode'] = 'required|integer|in:1,2,3,4';
            $rules['monthly_pool_id'] = 'nullable|integer|exists:monthly_pools,id';
            $rules['cash_advance_id'] = 'nullable|integer|exists:cash_advances,id';
            $rules['split_type'] = 'required|integer|in:1,2,3';
            $rules['selected_user_ids'] = 'nullable|array';
            $rules['bill_image'] = 'nullable|file|mimes:jpg,jpeg,png,gif,pdf|max:5120';
        }

        $validated = $request->validate($rules);

        try {
            $result = $this->groceryService->markBoughtAndConvertToExpense(
                $validated,
                $billFile,
                (int) $user->id
            );

            $expense = $result['expense'];
            $message = $expense instanceof Expense
                ? "{$result['updated_count']} item(s) restocked & added to expenses ({$expense->expense_code})."
                : "{$result['updated_count']} item(s) marked as bought and back in stock.";

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data'    => [
                    'updated_count' => $result['updated_count'],
                    'items'         => collect($result['items'])
                        ->map(fn(InventoryItem $item) => $this->formatItem($item))
                        ->values(),
                    'expense'       => $expense ? [
                        'id'           => $expense->id,
                        'expense_code' => $expense->expense_code,
                        'title'        => $expense->title,
                        'total_amount' => (float) $expense->total_amount,
                    ] : null,
                ],
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function whatsappList(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('grocery list')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Shopping list ready for sharing.',
            'data'    => $this->groceryService->getWhatsappShoppingList(),
        ]);
    }

    public function seedDefaults(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('grocery add')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $createdCount = $this->groceryService->seedDefaultItems((int) $user->id);
            $message = $createdCount > 0
                ? "{$createdCount} default household staple(s) added."
                : 'All default household staples already exist.';

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data'    => [
                    'created_count' => $createdCount,
                ],
            ]);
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
        if (!$user || !$user->can('grocery delete')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized access.',
            ], 403);
        }

        try {
            $this->groceryService->deleteItem($id, (int) $user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Stock item deleted successfully.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Stock item not found.',
            ], 404);
        } catch (Exception $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    private function formatItem(InventoryItem $item): array
    {
        return [
            'id'                  => $item->id,
            'item_name'           => $item->item_name ?: '-',
            'category_id'         => $item->category_id ? (int) $item->category_id : null,
            'category_name'       => $item->category?->name ?? '-',
            'category_color'      => $item->category?->color_code ?? '#64748B',
            'stock_status'        => (int) $item->stock_status,
            'stock_status_label'  => $item->stock_status_label,
            'priority'            => (int) $item->priority,
            'priority_label'      => $item->priority_label,
            'suggested_quantity'  => $item->suggested_quantity,
            'estimated_cost'      => $item->estimated_cost !== null ? (float) $item->estimated_cost : null,
            'last_bought_at'      => $item->last_bought_at?->format('Y-m-d') ?? '-',
            'last_bought_by_name' => $item->lastBoughtBy?->name ?? '-',
            'last_expense_id'     => $item->last_expense_id ? (int) $item->last_expense_id : null,
            'last_expense_code'   => $item->lastExpense?->expense_code ?? '-',
            'notes'               => $item->notes,
            'added_by_name'       => $item->creator?->name ?? '-',
        ];
    }
}
