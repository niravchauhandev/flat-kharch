<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryItem;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class GroceryService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        protected ExpenseService $expenseService,
        protected AppNotificationService $notificationService
    ) {}

    public function getPaginatedItems(array $filters): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? 10);
        if ($perPage < 1 || $perPage > 100) {
            $perPage = 10;
        }

        $query = InventoryItem::active()
            ->with([
                'category:id,name,icon,color_code,category_type',
                'lastBoughtBy:id,name',
                'lastExpense:id,expense_code,title,total_amount,expense_date',
                'creator:id,name',
            ]);

        $view = trim((string) ($filters['view'] ?? 'all'));
        if ($view === 'shopping_list') {
            $query->shoppingList();
        }

        $stockStatus = (int) ($filters['stock_status'] ?? 0);
        if (in_array($stockStatus, [
            InventoryItem::STOCK_AVAILABLE,
            InventoryItem::STOCK_RUNNING_LOW,
            InventoryItem::STOCK_OUT_OF_STOCK,
        ], true)) {
            $query->where('stock_status', $stockStatus);
        }

        $priority = (int) ($filters['priority'] ?? 0);
        if (in_array($priority, [
            InventoryItem::PRIORITY_NORMAL,
            InventoryItem::PRIORITY_URGENT,
        ], true)) {
            $query->where('priority', $priority);
        }

        $categoryId = (int) ($filters['category_id'] ?? 0);
        if ($categoryId > 0) {
            $query->where('category_id', $categoryId);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(function ($subQuery) use ($search) {
                $subQuery->where('item_name', 'like', "%{$search}%")
                    ->orWhere('suggested_quantity', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    public function getSummary(): array
    {
        $baseQuery = InventoryItem::active();

        $totalItems = (clone $baseQuery)->count();
        $availableCount = (clone $baseQuery)->where('stock_status', InventoryItem::STOCK_AVAILABLE)->count();
        $runningLowCount = (clone $baseQuery)->where('stock_status', InventoryItem::STOCK_RUNNING_LOW)->count();
        $outOfStockCount = (clone $baseQuery)->where('stock_status', InventoryItem::STOCK_OUT_OF_STOCK)->count();
        $urgentCount = (clone $baseQuery)
            ->shoppingList()
            ->where('priority', InventoryItem::PRIORITY_URGENT)
            ->count();

        $estimatedShoppingCost = (float) (clone $baseQuery)
            ->shoppingList()
            ->sum('estimated_cost');

        return [
            'total_items'             => $totalItems,
            'available_count'         => $availableCount,
            'running_low_count'       => $runningLowCount,
            'out_of_stock_count'      => $outOfStockCount,
            'shopping_list_count'     => $runningLowCount + $outOfStockCount,
            'urgent_count'            => $urgentCount,
            'estimated_shopping_cost' => round($estimatedShoppingCost, 2),
        ];
    }

    public function findItemById(int $itemId): ?InventoryItem
    {
        return InventoryItem::active()
            ->with([
                'category:id,name,icon,color_code,category_type',
                'lastBoughtBy:id,name',
                'lastExpense:id,expense_code,title,total_amount,expense_date',
                'creator:id,name',
            ])
            ->find($itemId);
    }

    public function getActiveCategories(): Collection
    {
        return $this->expenseService->getActiveCategories();
    }

    public function getActiveMembers(): Collection
    {
        return $this->expenseService->getActiveMembers();
    }

    public function getAvailablePools(): Collection
    {
        return $this->expenseService->getAvailablePools();
    }

    public function getAvailableAdvances(): Collection
    {
        return $this->expenseService->getAvailableAdvances();
    }

    public function createItem(array $data, int $actorUserId): InventoryItem
    {
        $itemName = trim((string) ($data['item_name'] ?? ''));
        if ($itemName === '') {
            throw new Exception('Item name is required.');
        }

        $categoryId = !empty($data['category_id']) ? (int) $data['category_id'] : null;
        if ($categoryId !== null) {
            $categoryExists = ExpenseCategory::active()->where('id', $categoryId)->exists();
            if (!$categoryExists) {
                throw new Exception('Selected expense category is not available.');
            }
        }

        $stockStatus = (int) ($data['stock_status'] ?? InventoryItem::STOCK_AVAILABLE);
        if (!in_array($stockStatus, [
            InventoryItem::STOCK_AVAILABLE,
            InventoryItem::STOCK_RUNNING_LOW,
            InventoryItem::STOCK_OUT_OF_STOCK,
        ], true)) {
            $stockStatus = InventoryItem::STOCK_AVAILABLE;
        }

        $priority = (int) ($data['priority'] ?? InventoryItem::PRIORITY_NORMAL);
        if (!in_array($priority, [
            InventoryItem::PRIORITY_NORMAL,
            InventoryItem::PRIORITY_URGENT,
        ], true)) {
            $priority = InventoryItem::PRIORITY_NORMAL;
        }

        $duplicate = InventoryItem::active()
            ->whereRaw('LOWER(item_name) = ?', [mb_strtolower($itemName)])
            ->exists();
        if ($duplicate) {
            throw new Exception('An item with this name already exists in flat stock.');
        }

        $estimatedCost = isset($data['estimated_cost']) && $data['estimated_cost'] !== '' && $data['estimated_cost'] !== null
            ? round((float) $data['estimated_cost'], 2)
            : null;
        $suggestedQuantity = isset($data['suggested_quantity']) && trim((string) $data['suggested_quantity']) !== ''
            ? trim((string) $data['suggested_quantity'])
            : null;
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
            ? trim((string) $data['notes'])
            : null;

        DB::beginTransaction();
        try {
            $item = InventoryItem::create([
                'item_name'          => $itemName,
                'category_id'        => $categoryId,
                'stock_status'       => $stockStatus,
                'priority'           => $priority,
                'suggested_quantity' => $suggestedQuantity,
                'estimated_cost'     => $estimatedCost,
                'notes'              => $notes,
                'status'             => InventoryItem::STATUS_ACTIVE,
                'added_by'           => $actorUserId,
                'updated_by'         => $actorUserId,
            ]);

            if (in_array($stockStatus, [InventoryItem::STOCK_RUNNING_LOW, InventoryItem::STOCK_OUT_OF_STOCK], true)) {
                $this->notifyLowStock($item, $actorUserId);
            }

            DB::commit();
            return $this->findItemById($item->id);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function updateItem(int $itemId, array $data, int $actorUserId): InventoryItem
    {
        $item = InventoryItem::active()->findOrFail($itemId);

        $itemName = trim((string) ($data['item_name'] ?? ''));
        if ($itemName === '') {
            throw new Exception('Item name is required.');
        }

        $duplicate = InventoryItem::active()
            ->where('id', '!=', $item->id)
            ->whereRaw('LOWER(item_name) = ?', [mb_strtolower($itemName)])
            ->exists();
        if ($duplicate) {
            throw new Exception('Another item with this name already exists in flat stock.');
        }

        $categoryId = !empty($data['category_id']) ? (int) $data['category_id'] : null;
        if ($categoryId !== null) {
            $categoryExists = ExpenseCategory::active()->where('id', $categoryId)->exists();
            if (!$categoryExists) {
                throw new Exception('Selected expense category is not available.');
            }
        }

        $stockStatus = (int) ($data['stock_status'] ?? $item->stock_status);
        $priority = (int) ($data['priority'] ?? $item->priority);
        $estimatedCost = array_key_exists('estimated_cost', $data) && $data['estimated_cost'] !== '' && $data['estimated_cost'] !== null
            ? round((float) $data['estimated_cost'], 2)
            : null;
        $suggestedQuantity = array_key_exists('suggested_quantity', $data) && trim((string) $data['suggested_quantity']) !== ''
            ? trim((string) $data['suggested_quantity'])
            : null;
        $notes = array_key_exists('notes', $data) && trim((string) $data['notes']) !== ''
            ? trim((string) $data['notes'])
            : null;

        $previousStatus = (int) $item->stock_status;

        DB::beginTransaction();
        try {
            $item->update([
                'item_name'          => $itemName,
                'category_id'        => $categoryId,
                'stock_status'       => $stockStatus,
                'priority'           => $priority,
                'suggested_quantity' => $suggestedQuantity,
                'estimated_cost'     => $estimatedCost,
                'notes'              => $notes,
                'updated_by'         => $actorUserId,
            ]);

            if (in_array($stockStatus, [InventoryItem::STOCK_RUNNING_LOW, InventoryItem::STOCK_OUT_OF_STOCK], true)
                && $previousStatus !== $stockStatus) {
                $this->notifyLowStock($item->fresh(), $actorUserId);
            } elseif ($stockStatus === InventoryItem::STOCK_AVAILABLE) {
                $this->resolveItemAlerts($item->id, $actorUserId);
            }

            DB::commit();
            return $this->findItemById($item->id);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function updateStockStatus(int $itemId, int $stockStatus, ?int $priority, int $actorUserId): InventoryItem
    {
        if (!in_array($stockStatus, [
            InventoryItem::STOCK_AVAILABLE,
            InventoryItem::STOCK_RUNNING_LOW,
            InventoryItem::STOCK_OUT_OF_STOCK,
        ], true)) {
            throw new Exception('Invalid stock status selected.');
        }

        $item = InventoryItem::active()->findOrFail($itemId);

        $updatePayload = [
            'stock_status' => $stockStatus,
            'updated_by'   => $actorUserId,
        ];

        if ($priority !== null && in_array($priority, [InventoryItem::PRIORITY_NORMAL, InventoryItem::PRIORITY_URGENT], true)) {
            $updatePayload['priority'] = $priority;
        }

        DB::beginTransaction();
        try {
            $item->update($updatePayload);

            if (in_array($stockStatus, [InventoryItem::STOCK_RUNNING_LOW, InventoryItem::STOCK_OUT_OF_STOCK], true)) {
                $this->notifyLowStock($item->fresh(), $actorUserId);
            } else {
                $this->resolveItemAlerts($item->id, $actorUserId);
            }

            DB::commit();
            return $this->findItemById($item->id);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function deleteItem(int $itemId, int $actorUserId): bool
    {
        $item = InventoryItem::active()->findOrFail($itemId);

        DB::beginTransaction();
        try {
            $item->update([
                'status'     => InventoryItem::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            $this->resolveItemAlerts($item->id, $actorUserId);

            DB::commit();
            return true;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function markBoughtAndConvertToExpense(array $data, ?UploadedFile $billFile, int $actorUserId): array
    {
        $itemIds = collect($data['item_ids'] ?? [])
            ->map(fn($id) => (int) $id)
            ->filter(fn(int $id) => $id > 0)
            ->unique()
            ->values();

        if ($itemIds->isEmpty()) {
            throw new Exception('Please select at least one item to mark as bought.');
        }

        $items = InventoryItem::active()
            ->whereIn('id', $itemIds->all())
            ->get();

        if ($items->count() !== $itemIds->count()) {
            throw new Exception('One or more selected items are no longer available.');
        }

        $convertToExpense = filter_var($data['convert_to_expense'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $boughtDate = !empty($data['expense_date'])
            ? Carbon::parse($data['expense_date'], self::TIMEZONE)->toDateString()
            : Carbon::now(self::TIMEZONE)->toDateString();
        $buyerUserId = !empty($data['paid_by']) ? (int) $data['paid_by'] : $actorUserId;

        $buyerExists = User::where('status', 1)->where('is_active', 1)->where('id', $buyerUserId)->exists();
        if (!$buyerExists) {
            throw new Exception('Selected buyer flatmate is not active.');
        }

        $createdExpense = null;

        DB::beginTransaction();
        try {
            if ($convertToExpense) {
                $itemSummary = $items->pluck('item_name')->implode(', ');
                $defaultTitle = $items->count() === 1
                    ? "Grocery: {$items->first()->item_name}"
                    : "Grocery Purchase ({$items->count()} items)";

                $title = trim((string) ($data['title'] ?? '')) !== ''
                    ? trim((string) $data['title'])
                    : $defaultTitle;

                $notes = trim((string) ($data['notes'] ?? ''));
                $combinedNotes = $notes !== ''
                    ? "{$notes} | Items: {$itemSummary}"
                    : "Bought items: {$itemSummary}";

                $createdExpense = $this->expenseService->createExpense(
                    [
                        'title'             => $title,
                        'category_id'       => (int) ($data['category_id'] ?? 0),
                        'total_amount'      => $data['total_amount'] ?? 0,
                        'paid_by'           => $buyerUserId,
                        'expense_date'      => $boughtDate,
                        'payment_source'    => (int) ($data['payment_source'] ?? Expense::PAYMENT_SOURCE_MONTHLY_POOL),
                        'payment_mode'      => (int) ($data['payment_mode'] ?? Expense::PAYMENT_MODE_UPI),
                        'monthly_pool_id'   => !empty($data['monthly_pool_id']) ? (int) $data['monthly_pool_id'] : null,
                        'cash_advance_id'   => !empty($data['cash_advance_id']) ? (int) $data['cash_advance_id'] : null,
                        'split_type'        => (int) ($data['split_type'] ?? Expense::SPLIT_TYPE_EQUAL),
                        'selected_user_ids' => $data['selected_user_ids'] ?? [],
                        'custom_splits'     => $data['custom_splits'] ?? [],
                        'notes'             => $combinedNotes,
                    ],
                    $billFile,
                    $actorUserId
                );
            }

            foreach ($items as $item) {
                $item->update([
                    'stock_status'    => InventoryItem::STOCK_AVAILABLE,
                    'priority'        => InventoryItem::PRIORITY_NORMAL,
                    'last_bought_at'  => $boughtDate,
                    'last_bought_by'  => $buyerUserId,
                    'last_expense_id' => $createdExpense?->id ?? $item->last_expense_id,
                    'updated_by'      => $actorUserId,
                ]);

                $this->resolveItemAlerts($item->id, $actorUserId);
            }

            DB::commit();

            return [
                'updated_count' => $items->count(),
                'items'         => InventoryItem::active()
                    ->with([
                        'category:id,name,icon,color_code,category_type',
                        'lastBoughtBy:id,name',
                        'lastExpense:id,expense_code,title,total_amount,expense_date',
                        'creator:id,name',
                    ])
                    ->whereIn('id', $itemIds->all())
                    ->orderByDesc('id')
                    ->get(),
                'expense'       => $createdExpense,
            ];
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function getWhatsappShoppingList(): array
    {
        $items = InventoryItem::active()
            ->shoppingList()
            ->orderByDesc('priority')
            ->orderByDesc('stock_status')
            ->orderByDesc('id')
            ->get();

        if ($items->isEmpty()) {
            return [
                'count'          => 0,
                'message'        => '',
                'whatsapp_url'   => '',
                'estimated_cost' => 0,
            ];
        }

        $today = Carbon::now(self::TIMEZONE)->format('d M Y');
        $lines = ["*Flat-Kharch Shopping List ({$today})*", ''];

        $totalEstimated = 0.0;
        foreach ($items as $index => $item) {
            $statusBadge = (int) $item->stock_status === InventoryItem::STOCK_OUT_OF_STOCK ? 'OUT' : 'LOW';
            $urgentTag = (int) $item->priority === InventoryItem::PRIORITY_URGENT ? ' [URGENT]' : '';
            $quantityText = $item->suggested_quantity ? " - {$item->suggested_quantity}" : '';
            $estimatedCostText = $item->estimated_cost ? ' (~Rs.' . number_format((float) $item->estimated_cost, 0) . ')' : '';
            $totalEstimated += (float) ($item->estimated_cost ?? 0);

            $lines[] = ($index + 1) . ". [{$statusBadge}]{$urgentTag} {$item->item_name}{$quantityText}{$estimatedCostText}";
        }

        if ($totalEstimated > 0) {
            $lines[] = '';
            $lines[] = 'Estimated Total: Rs.' . number_format($totalEstimated, 2);
        }

        $message = implode("\n", $lines);

        return [
            'count'          => $items->count(),
            'message'        => $message,
            'whatsapp_url'   => 'https://wa.me/?text=' . rawurlencode($message),
            'estimated_cost' => round($totalEstimated, 2),
        ];
    }

    public function seedDefaultItems(int $actorUserId): int
    {
        $groceryCategoryId = ExpenseCategory::active()
            ->where(function ($query) {
                $query->whereRaw('LOWER(name) like ?', ['%grocery%'])
                    ->orWhereRaw('LOWER(name) like ?', ['%provision%'])
                    ->orWhereRaw('LOWER(name) like ?', ['%ration%']);
            })
            ->value('id');

        $defaults = [
            ['item_name' => 'Cooking Oil', 'suggested_quantity' => '5 L', 'estimated_cost' => 850],
            ['item_name' => 'Sugar', 'suggested_quantity' => '2 kg', 'estimated_cost' => 100],
            ['item_name' => 'Tea Powder', 'suggested_quantity' => '500 g', 'estimated_cost' => 260],
            ['item_name' => 'Salt', 'suggested_quantity' => '1 kg', 'estimated_cost' => 30],
            ['item_name' => 'Spices & Masala', 'suggested_quantity' => '1 pack', 'estimated_cost' => 220],
            ['item_name' => 'Laundry Detergent', 'suggested_quantity' => '2 kg', 'estimated_cost' => 320],
            ['item_name' => 'Dishwash Liquid', 'suggested_quantity' => '1 L', 'estimated_cost' => 190],
            ['item_name' => 'Garbage Bags', 'suggested_quantity' => '2 rolls', 'estimated_cost' => 120],
        ];

        $createdCount = 0;

        DB::beginTransaction();
        try {
            foreach ($defaults as $entry) {
                $exists = InventoryItem::active()
                    ->whereRaw('LOWER(item_name) = ?', [mb_strtolower($entry['item_name'])])
                    ->exists();

                if ($exists) {
                    continue;
                }

                InventoryItem::create([
                    'item_name'          => $entry['item_name'],
                    'category_id'        => $groceryCategoryId ? (int) $groceryCategoryId : null,
                    'stock_status'       => InventoryItem::STOCK_AVAILABLE,
                    'priority'           => InventoryItem::PRIORITY_NORMAL,
                    'suggested_quantity' => $entry['suggested_quantity'],
                    'estimated_cost'     => $entry['estimated_cost'],
                    'status'             => InventoryItem::STATUS_ACTIVE,
                    'added_by'           => $actorUserId,
                    'updated_by'         => $actorUserId,
                ]);

                $createdCount++;
            }

            DB::commit();
            return $createdCount;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    private function notifyLowStock(InventoryItem $item, int $actorUserId): void
    {
        $recipientIds = User::where('status', 1)
            ->where('is_active', 1)
            ->where('id', '!=', $actorUserId)
            ->pluck('id');

        if ($recipientIds->isEmpty()) {
            return;
        }

        $actorName = User::where('id', $actorUserId)->value('name') ?: '-';
        $statusText = (int) $item->stock_status === InventoryItem::STOCK_OUT_OF_STOCK
            ? 'Out of Stock'
            : 'Running Low';
        $quantityDetail = $item->suggested_quantity ? " ({$item->suggested_quantity})" : '';
        $urgentPrefix = (int) $item->priority === InventoryItem::PRIORITY_URGENT ? 'Urgent: ' : '';

        $this->notificationService->notifyUsers(
            $recipientIds,
            [
                'notification_type' => AppNotification::TYPE_GROCERY_LOW_STOCK,
                'title'             => "{$urgentPrefix}{$item->item_name} — {$statusText}",
                'message'           => "{$actorName} marked {$item->item_name}{$quantityDetail} as {$statusText}. Added to Flat Shopping List.",
                'action_url'        => '/grocery',
                'reference_date'    => Carbon::now(self::TIMEZONE)->toDateString(),
                'reference_id'      => $item->id,
            ],
            $actorUserId
        );
    }

    private function resolveItemAlerts(int $itemId, int $actorUserId): void
    {
        $now = Carbon::now(self::TIMEZONE);

        AppNotification::active()
            ->unread()
            ->where('notification_type', AppNotification::TYPE_GROCERY_LOW_STOCK)
            ->where('reference_id', $itemId)
            ->update([
                'read_status' => AppNotification::READ_STATUS_READ,
                'read_at'     => $now,
                'updated_by'  => $actorUserId,
                'updated_at'  => $now,
            ]);
    }
}
