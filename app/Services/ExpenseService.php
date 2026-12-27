<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseSplit;
use App\Models\MonthlyPool;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\CloudStorageService;
use Illuminate\Support\Str;
use Throwable;

class ExpenseService
{
    public function __construct(
        protected CashAdvanceService $cashAdvanceService,
        protected LeaveService $leaveService,
        protected AppNotificationService $notificationService
    ) {}

    public function getPaginatedExpenses(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));
        $search = trim((string) ($filters['search'] ?? ''));
        $categoryId = (int) ($filters['category_id'] ?? 0);
        $monthlyPoolId = (int) ($filters['monthly_pool_id'] ?? 0);
        $paidBy = (int) ($filters['paid_by'] ?? 0);
        $paymentSource = (int) ($filters['payment_source'] ?? 0);
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));

        $query = Expense::with([
            'category',
            'payer',
            'monthlyPool',
            'cashAdvance',
            'splits' => function ($splitQuery) {
                $splitQuery->where('status', ExpenseSplit::STATUS_ACTIVE)->with('user');
            },
        ])->where('status', '!=', Expense::STATUS_DELETED);

        if ($categoryId > 0) {
            $query->where('category_id', $categoryId);
        }

        if ($monthlyPoolId > 0) {
            $query->where('monthly_pool_id', $monthlyPoolId);
        }

        if ($paidBy > 0) {
            $query->where('paid_by', $paidBy);
        }

        if ($paymentSource >= Expense::PAYMENT_SOURCE_MONTHLY_POOL && $paymentSource <= Expense::PAYMENT_SOURCE_CASH_ADVANCE) {
            $query->where('payment_source', $paymentSource);
        }

        if ($dateFrom !== '') {
            $query->whereDate('expense_date', '>=', Carbon::parse($dateFrom)->toDateString());
        }

        if ($dateTo !== '') {
            $query->whereDate('expense_date', '<=', Carbon::parse($dateTo)->toDateString());
        }

        if ($search !== '') {
            $query->where(function ($searchQuery) use ($search) {
                $searchQuery->where('expense_code', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('payer', function ($payerQuery) use ($search) {
                        $payerQuery->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('category', function ($categoryQuery) use ($search) {
                        $categoryQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    public function findExpenseById(int $expenseId): ?Expense
    {
        return Expense::with([
            'category',
            'payer',
            'monthlyPool',
            'cashAdvance',
            'splits' => function ($splitQuery) {
                $splitQuery->where('status', ExpenseSplit::STATUS_ACTIVE)->with('user');
            },
        ])
            ->where('status', '!=', Expense::STATUS_DELETED)
            ->find($expenseId);
    }

    public function getActiveCategories(): Collection
    {
        return ExpenseCategory::where('status', ExpenseCategory::STATUS_ACTIVE)
            ->orderByDesc('id')
            ->get();
    }

    public function getActiveMembers(): Collection
    {
        return User::where('status', 1)
            ->where('is_active', 1)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'phone']);
    }

    public function getAvailablePools(): Collection
    {
        return MonthlyPool::where('status', 1)
            ->orderByDesc('id')
            ->get(['id', 'pool_code', 'target_month', 'target_year', 'pool_status']);
    }

    public function getAvailableAdvances(): Collection
    {
        return CashAdvance::with('user')
            ->where('status', CashAdvance::STATUS_ACTIVE)
            ->orderByDesc('id')
            ->get(['id', 'advance_code', 'user_id', 'monthly_pool_id', 'advance_amount', 'purpose', 'advance_status']);
    }

    public function getSummary(array $filters = []): array
    {
        $categoryId = (int) ($filters['category_id'] ?? 0);
        $monthlyPoolId = (int) ($filters['monthly_pool_id'] ?? 0);
        $paidBy = (int) ($filters['paid_by'] ?? 0);
        $paymentSource = (int) ($filters['payment_source'] ?? 0);
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));

        $query = Expense::where('status', Expense::STATUS_ACTIVE);

        if ($categoryId > 0) {
            $query->where('category_id', $categoryId);
        }

        if ($monthlyPoolId > 0) {
            $query->where('monthly_pool_id', $monthlyPoolId);
        }

        if ($paidBy > 0) {
            $query->where('paid_by', $paidBy);
        }

        if ($paymentSource >= Expense::PAYMENT_SOURCE_MONTHLY_POOL && $paymentSource <= Expense::PAYMENT_SOURCE_CASH_ADVANCE) {
            $query->where('payment_source', $paymentSource);
        }

        if ($dateFrom !== '') {
            $query->whereDate('expense_date', '>=', Carbon::parse($dateFrom)->toDateString());
        }

        if ($dateTo !== '') {
            $query->whereDate('expense_date', '<=', Carbon::parse($dateTo)->toDateString());
        }

        $records = $query->get(['total_amount', 'payment_source']);
        $activeMemberCount = User::where('status', 1)->where('is_active', 1)->count();

        $totalAmount = round((float) $records->sum('total_amount'), 2);
        $poolSpend = round((float) $records->where('payment_source', Expense::PAYMENT_SOURCE_MONTHLY_POOL)->sum('total_amount'), 2);
        $personalSpend = round((float) $records->where('payment_source', Expense::PAYMENT_SOURCE_PERSONAL)->sum('total_amount'), 2);
        $advanceSpend = round((float) $records->where('payment_source', Expense::PAYMENT_SOURCE_CASH_ADVANCE)->sum('total_amount'), 2);
        $averagePerMember = $activeMemberCount > 0 ? round($totalAmount / $activeMemberCount, 2) : 0.00;

        return [
            'total_records'      => $records->count(),
            'total_amount'       => $totalAmount,
            'pool_spend'         => $poolSpend,
            'personal_spend'     => $personalSpend,
            'advance_spend'      => $advanceSpend,
            'active_members'     => $activeMemberCount,
            'average_per_member' => $averagePerMember,
        ];
    }

    public function createCategory(array $data, int $actorUserId): ExpenseCategory
    {
        $name = trim((string) ($data['name'] ?? ''));
        $icon = isset($data['icon']) && trim((string) $data['icon']) !== '' ? trim((string) $data['icon']) : null;
        $colorCode = isset($data['color_code']) && trim((string) $data['color_code']) !== '' ? trim((string) $data['color_code']) : '#0EA5E9';
        $categoryType = in_array((int) ($data['category_type'] ?? ExpenseCategory::CATEGORY_TYPE_VARIABLE), [ExpenseCategory::CATEGORY_TYPE_VARIABLE, ExpenseCategory::CATEGORY_TYPE_FIXED], true)
            ? (int) $data['category_type']
            : ExpenseCategory::CATEGORY_TYPE_VARIABLE;

        if ($name === '') {
            throw new Exception('Category name is required.');
        }

        DB::beginTransaction();
        try {
            $existing = ExpenseCategory::whereRaw('LOWER(name) = ?', [Str::lower($name)])->first();

            if ($existing) {
                if ((int) $existing->status !== ExpenseCategory::STATUS_DELETED) {
                    throw new Exception('An expense category with this name already exists.');
                }

                $existing->update([
                    'name'          => $name,
                    'icon'          => $icon,
                    'color_code'    => $colorCode,
                    'category_type' => $categoryType,
                    'status'        => ExpenseCategory::STATUS_ACTIVE,
                    'updated_by'    => $actorUserId,
                ]);

                DB::commit();
                return $existing->fresh();
            }

            $category = ExpenseCategory::create([
                'name'          => $name,
                'icon'          => $icon,
                'color_code'    => $colorCode,
                'category_type' => $categoryType,
                'status'        => ExpenseCategory::STATUS_ACTIVE,
                'added_by'      => $actorUserId,
                'updated_by'    => $actorUserId,
            ]);

            DB::commit();
            return $category;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function updateCategory(int $categoryId, array $data, int $actorUserId): ExpenseCategory
    {
        DB::beginTransaction();
        try {
            $category = ExpenseCategory::where('status', '!=', ExpenseCategory::STATUS_DELETED)->findOrFail($categoryId);
            $name = isset($data['name']) ? trim((string) $data['name']) : $category->name;

            if ($name === '') {
                throw new Exception('Category name is required.');
            }

            $duplicate = ExpenseCategory::whereRaw('LOWER(name) = ?', [Str::lower($name)])
                ->where('id', '!=', $category->id)
                ->where('status', '!=', ExpenseCategory::STATUS_DELETED)
                ->exists();

            if ($duplicate) {
                throw new Exception('Another expense category with this name already exists.');
            }

            $categoryType = isset($data['category_type']) && in_array((int) $data['category_type'], [ExpenseCategory::CATEGORY_TYPE_VARIABLE, ExpenseCategory::CATEGORY_TYPE_FIXED], true)
                ? (int) $data['category_type']
                : (int) $category->category_type;

            $category->update([
                'name'          => $name,
                'icon'          => array_key_exists('icon', $data) ? (trim((string) ($data['icon'] ?? '')) !== '' ? trim((string) $data['icon']) : null) : $category->icon,
                'color_code'    => array_key_exists('color_code', $data) ? (trim((string) ($data['color_code'] ?? '')) !== '' ? trim((string) $data['color_code']) : '#0EA5E9') : $category->color_code,
                'category_type' => $categoryType,
                'updated_by'    => $actorUserId,
            ]);

            DB::commit();
            return $category->fresh();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function deleteCategory(int $categoryId, int $actorUserId): bool
    {
        DB::beginTransaction();
        try {
            $category = ExpenseCategory::where('status', '!=', ExpenseCategory::STATUS_DELETED)->findOrFail($categoryId);

            $inUse = Expense::where('category_id', $category->id)
                ->where('status', '!=', Expense::STATUS_DELETED)
                ->exists();

            if ($inUse) {
                throw new Exception('Cannot delete this category because it is linked to active expenses.');
            }

            $category->update([
                'status'     => ExpenseCategory::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            DB::commit();
            return true;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function createExpense(array $data, ?UploadedFile $billFile, int $actorUserId): Expense
    {
        $title = trim((string) ($data['title'] ?? ''));
        $totalAmount = round((float) ($data['total_amount'] ?? 0), 2);
        $categoryId = (int) ($data['category_id'] ?? 0);
        $paidBy = (int) ($data['paid_by'] ?? 0);
        $expenseDate = !empty($data['expense_date']) ? Carbon::parse($data['expense_date']) : Carbon::now();
        $paymentSource = (int) ($data['payment_source'] ?? Expense::PAYMENT_SOURCE_MONTHLY_POOL);
        $paymentMode = (int) ($data['payment_mode'] ?? Expense::PAYMENT_MODE_CASH);
        $splitType = (int) ($data['split_type'] ?? Expense::SPLIT_TYPE_EQUAL);
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null;

        if ($title === '') {
            throw new Exception('Expense title is required.');
        }

        if ($totalAmount <= 0) {
            throw new Exception('Total amount must be greater than zero.');
        }

        $category = ExpenseCategory::where('status', ExpenseCategory::STATUS_ACTIVE)->find($categoryId);
        if (!$category) {
            throw new Exception('Selected expense category is not available.');
        }

        $payer = User::where('status', 1)->where('is_active', 1)->find($paidBy);
        if (!$payer) {
            throw new Exception('Selected payer flatmate is not active.');
        }

        [$monthlyPoolId, $cashAdvanceId] = $this->resolvePaymentLinks(
            $paymentSource,
            !empty($data['monthly_pool_id']) ? (int) $data['monthly_pool_id'] : null,
            !empty($data['cash_advance_id']) ? (int) $data['cash_advance_id'] : null
        );

        $computedSplits = $this->computeSplits($splitType, $totalAmount, $data, $category, $expenseDate->toDateString());

        $storedBillName = null;
        if ($billFile) {
            $storedBillName = $this->storeBillFile($billFile);
        }

        DB::beginTransaction();
        try {
            $expense = Expense::create([
                'title'           => $title,
                'category_id'     => $category->id,
                'monthly_pool_id' => $monthlyPoolId,
                'cash_advance_id' => $cashAdvanceId,
                'total_amount'    => $totalAmount,
                'paid_by'         => $payer->id,
                'expense_date'    => $expenseDate->toDateString(),
                'payment_source'  => $paymentSource,
                'payment_mode'    => $paymentMode,
                'split_type'      => $splitType,
                'bill_image'      => $storedBillName,
                'notes'           => $notes,
                'status'          => Expense::STATUS_ACTIVE,
                'added_by'        => $actorUserId,
                'updated_by'      => $actorUserId,
            ]);

            $this->syncSplits($expense, $computedSplits, $actorUserId);

            if ($cashAdvanceId !== null) {
                $this->cashAdvanceService->syncFromLinkedExpenses($cashAdvanceId, $actorUserId);
            }

            DB::commit();
            $createdExpense = $this->findExpenseById($expense->id);
            $this->notifyMembersAboutNewExpense($createdExpense, $actorUserId);

            return $createdExpense;
        } catch (Throwable $exception) {
            DB::rollBack();
            if ($storedBillName) {
                $this->deleteBillFile($storedBillName);
            }
            throw $exception;
        }
    }

    protected function notifyMembersAboutNewExpense(?Expense $expense, int $actorUserId): void
    {
        if (!$expense) {
            return;
        }

        try {
            $recipientIds = User::where('status', 1)
                ->where('is_active', 1)
                ->where('id', '!=', $actorUserId)
                ->pluck('id');

            if ($recipientIds->isEmpty()) {
                return;
            }

            $actorName = User::where('id', $actorUserId)->value('name') ?: ($expense->payer?->name ?: '-');
            $payerName = $expense->payer?->name ?: $actorName;
            $amount = (float) $expense->total_amount;
            $formattedAmount = fmod($amount, 1.0) === 0.0
                ? number_format($amount, 0)
                : number_format($amount, 2);

            $message = $actorUserId === (int) $expense->paid_by
                ? "{$payerName} added \"{$expense->title}\" (₹{$formattedAmount})."
                : "{$actorName} added \"{$expense->title}\" (₹{$formattedAmount}, paid by {$payerName}).";

            $this->notificationService->notifyUsers(
                $recipientIds,
                [
                    'notification_type' => AppNotification::TYPE_EXPENSE_ADDED,
                    'title'             => "New Expense: ₹{$formattedAmount}",
                    'message'           => $message,
                    'action_url'        => '/expenses',
                    'reference_date'    => $expense->expense_date?->toDateString() ?? Carbon::now('Asia/Kolkata')->toDateString(),
                    'reference_id'      => $expense->id,
                ],
                $actorUserId
            );
        } catch (Throwable $exception) {
            Log::warning('Failed to notify members for new expense.', [
                'expense_id' => $expense->id,
                'error'      => $exception->getMessage(),
            ]);
        }
    }

    public function updateExpense(int $expenseId, array $data, ?UploadedFile $billFile, int $actorUserId): Expense
    {
        $expense = Expense::where('status', '!=', Expense::STATUS_DELETED)->findOrFail($expenseId);

        $title = isset($data['title']) ? trim((string) $data['title']) : $expense->title;
        $totalAmount = isset($data['total_amount']) ? round((float) $data['total_amount'], 2) : (float) $expense->total_amount;
        $categoryId = isset($data['category_id']) ? (int) $data['category_id'] : (int) $expense->category_id;
        $paidBy = isset($data['paid_by']) ? (int) $data['paid_by'] : (int) $expense->paid_by;
        $expenseDate = !empty($data['expense_date']) ? Carbon::parse($data['expense_date']) : $expense->expense_date;
        $paymentSource = isset($data['payment_source']) ? (int) $data['payment_source'] : (int) $expense->payment_source;
        $paymentMode = isset($data['payment_mode']) ? (int) $data['payment_mode'] : (int) $expense->payment_mode;
        $splitType = isset($data['split_type']) ? (int) $data['split_type'] : (int) $expense->split_type;
        $notes = array_key_exists('notes', $data)
            ? (trim((string) ($data['notes'] ?? '')) !== '' ? trim((string) $data['notes']) : null)
            : $expense->notes;
        $removeBill = filter_var($data['remove_bill'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($title === '') {
            throw new Exception('Expense title is required.');
        }

        if ($totalAmount <= 0) {
            throw new Exception('Total amount must be greater than zero.');
        }

        $category = ExpenseCategory::where('status', ExpenseCategory::STATUS_ACTIVE)->find($categoryId);
        if (!$category) {
            throw new Exception('Selected expense category is not available.');
        }

        $payer = User::where('status', 1)->where('is_active', 1)->find($paidBy);
        if (!$payer && $paidBy !== (int) $expense->paid_by) {
            throw new Exception('Selected payer flatmate is not active.');
        }

        [$monthlyPoolId, $cashAdvanceId] = $this->resolvePaymentLinks(
            $paymentSource,
            array_key_exists('monthly_pool_id', $data)
                ? (!empty($data['monthly_pool_id']) ? (int) $data['monthly_pool_id'] : null)
                : $expense->monthly_pool_id,
            array_key_exists('cash_advance_id', $data)
                ? (!empty($data['cash_advance_id']) ? (int) $data['cash_advance_id'] : null)
                : $expense->cash_advance_id,
            $expense->monthly_pool_id
        );

        $computedSplits = $this->computeSplits($splitType, $totalAmount, $data, $category, $expenseDate->toDateString());

        $oldBillName = $expense->bill_image;
        $previousCashAdvanceId = $expense->cash_advance_id ? (int) $expense->cash_advance_id : null;
        $newBillName = $oldBillName;
        $uploadedFileName = null;

        if ($billFile) {
            $uploadedFileName = $this->storeBillFile($billFile);
            $newBillName = $uploadedFileName;
        } elseif ($removeBill) {
            $newBillName = null;
        }

        DB::beginTransaction();
        try {
            $expense->update([
                'title'           => $title,
                'category_id'     => $category->id,
                'monthly_pool_id' => $monthlyPoolId,
                'cash_advance_id' => $cashAdvanceId,
                'total_amount'    => $totalAmount,
                'paid_by'         => $paidBy,
                'expense_date'    => $expenseDate->toDateString(),
                'payment_source'  => $paymentSource,
                'payment_mode'    => $paymentMode,
                'split_type'      => $splitType,
                'bill_image'      => $newBillName,
                'notes'           => $notes,
                'updated_by'      => $actorUserId,
            ]);

            $this->syncSplits($expense, $computedSplits, $actorUserId);

            if ($previousCashAdvanceId !== null && $previousCashAdvanceId !== $cashAdvanceId) {
                $this->cashAdvanceService->syncFromLinkedExpenses($previousCashAdvanceId, $actorUserId);
            }

            if ($cashAdvanceId !== null) {
                $this->cashAdvanceService->syncFromLinkedExpenses($cashAdvanceId, $actorUserId);
            }

            DB::commit();

            if ($oldBillName && $oldBillName !== $newBillName) {
                $this->deleteBillFile($oldBillName);
            }

            return $this->findExpenseById($expense->id);
        } catch (Throwable $exception) {
            DB::rollBack();
            if ($uploadedFileName) {
                $this->deleteBillFile($uploadedFileName);
            }
            throw $exception;
        }
    }

    public function deleteExpense(int $expenseId, int $actorUserId): bool
    {
        DB::beginTransaction();
        try {
            $expense = Expense::where('status', '!=', Expense::STATUS_DELETED)->findOrFail($expenseId);
            $oldBillName = $expense->bill_image;
            $previousCashAdvanceId = $expense->cash_advance_id ? (int) $expense->cash_advance_id : null;

            ExpenseSplit::where('expense_id', $expense->id)->update([
                'status'     => ExpenseSplit::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            $expense->update([
                'bill_image' => null,
                'status'     => Expense::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            if ($previousCashAdvanceId !== null) {
                $this->cashAdvanceService->syncFromLinkedExpenses($previousCashAdvanceId, $actorUserId);
            }

            DB::commit();

            if ($oldBillName) {
                $this->deleteBillFile($oldBillName);
            }

            return true;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    private function resolvePaymentLinks(
        int $paymentSource,
        ?int $monthlyPoolId,
        ?int $cashAdvanceId,
        ?int $existingPoolId = null
    ): array {
        $validSources = [
            Expense::PAYMENT_SOURCE_MONTHLY_POOL,
            Expense::PAYMENT_SOURCE_PERSONAL,
            Expense::PAYMENT_SOURCE_CASH_ADVANCE,
        ];

        if (!in_array($paymentSource, $validSources, true)) {
            throw new Exception('Invalid payment source selected.');
        }

        if ($monthlyPoolId !== null && $monthlyPoolId !== $existingPoolId) {
            $poolExists = MonthlyPool::where('status', 1)->where('id', $monthlyPoolId)->exists();
            if (!$poolExists) {
                throw new Exception('Selected monthly pool cycle was not found.');
            }
        }

        if ($paymentSource === Expense::PAYMENT_SOURCE_CASH_ADVANCE) {
            if ($cashAdvanceId === null) {
                throw new Exception('Please select a cash advance record for this payment source.');
            }

            $advance = CashAdvance::where('status', CashAdvance::STATUS_ACTIVE)->find($cashAdvanceId);
            if (!$advance) {
                throw new Exception('Selected cash advance record was not found.');
            }

            if ($monthlyPoolId === null && $advance->monthly_pool_id !== null) {
                $monthlyPoolId = (int) $advance->monthly_pool_id;
            }

            return [$monthlyPoolId, $advance->id];
        }

        return [$monthlyPoolId, null];
    }

    private function computeSplits(
        int $splitType,
        float $totalAmount,
        array $data,
        ?ExpenseCategory $category = null,
        ?string $expenseDate = null
    ): array {
        $validSplitTypes = [
            Expense::SPLIT_TYPE_EQUAL,
            Expense::SPLIT_TYPE_SELECTIVE_EQUAL,
            Expense::SPLIT_TYPE_CUSTOM_AMOUNT,
        ];

        if (!in_array($splitType, $validSplitTypes, true)) {
            throw new Exception('Invalid split type selected.');
        }

        $totalPaise = (int) round($totalAmount * 100);

        if ($splitType === Expense::SPLIT_TYPE_EQUAL) {
            $memberIds = User::where('status', 1)
                ->where('is_active', 1)
                ->orderBy('id', 'asc')
                ->pluck('id')
                ->all();

            if (count($memberIds) === 0) {
                throw new Exception('No active flatmates found to split this expense.');
            }

            if ($category && (int) $category->category_type === ExpenseCategory::CATEGORY_TYPE_VARIABLE && $expenseDate) {
                $awayUserIds = $this->leaveService->getAwayUserIdsForDate($expenseDate);
                if (count($awayUserIds) > 0) {
                    $presentMemberIds = array_values(array_diff($memberIds, $awayUserIds));
                    if (count($presentMemberIds) === 0) {
                        throw new Exception('All active flatmates are marked away on this date. Use selective split or update away dates.');
                    }
                    $memberIds = $presentMemberIds;
                }
            }

            return $this->distributeEqually($memberIds, $totalPaise);
        }

        if ($splitType === Expense::SPLIT_TYPE_SELECTIVE_EQUAL) {
            $rawMemberIds = $data['split_member_ids'] ?? [];
            if (is_string($rawMemberIds)) {
                $decoded = json_decode($rawMemberIds, true);
                $rawMemberIds = is_array($decoded) ? $decoded : [];
            }

            $memberIds = collect($rawMemberIds)
                ->map(fn($memberId) => (int) $memberId)
                ->filter(fn($memberId) => $memberId > 0)
                ->unique()
                ->values()
                ->all();

            if (count($memberIds) === 0) {
                throw new Exception('Select at least one flatmate for selective split.');
            }

            $validIds = User::where('status', 1)
                ->where('is_active', 1)
                ->whereIn('id', $memberIds)
                ->orderBy('id', 'asc')
                ->pluck('id')
                ->all();

            if (count($validIds) !== count($memberIds)) {
                throw new Exception('One or more selected flatmates are invalid or inactive.');
            }

            return $this->distributeEqually($validIds, $totalPaise);
        }

        $rawCustomSplits = $data['custom_splits'] ?? [];
        if (is_string($rawCustomSplits)) {
            $decoded = json_decode($rawCustomSplits, true);
            $rawCustomSplits = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($rawCustomSplits) || count($rawCustomSplits) === 0) {
            throw new Exception('Provide custom split amounts for at least one flatmate.');
        }

        $memberShares = [];
        $totalAssignedPaise = 0;

        foreach ($rawCustomSplits as $splitEntry) {
            $userId = (int) ($splitEntry['user_id'] ?? 0);
            $shareAmount = round((float) ($splitEntry['share_amount'] ?? 0), 2);
            $sharePaise = (int) round($shareAmount * 100);

            if ($userId <= 0 || $sharePaise <= 0) {
                continue;
            }

            $memberShares[$userId] = ($memberShares[$userId] ?? 0) + $sharePaise;
            $totalAssignedPaise += $sharePaise;
        }

        if (count($memberShares) === 0) {
            throw new Exception('Enter positive share amounts for at least one flatmate.');
        }

        $validIds = User::where('status', 1)
            ->where('is_active', 1)
            ->whereIn('id', array_keys($memberShares))
            ->pluck('id')
            ->all();

        if (count($validIds) !== count($memberShares)) {
            throw new Exception('One or more flatmates in custom split are invalid or inactive.');
        }

        if ($totalAssignedPaise !== $totalPaise) {
            $differenceAmount = number_format(abs($totalPaise - $totalAssignedPaise) / 100, 2);
            throw new Exception("Custom split total must equal the expense amount (difference: ₹{$differenceAmount}).");
        }

        $computedSplits = [];
        foreach ($memberShares as $userId => $sharePaise) {
            $computedSplits[] = [
                'user_id'      => $userId,
                'share_amount' => round($sharePaise / 100, 2),
            ];
        }

        return $computedSplits;
    }

    private function distributeEqually(array $memberIds, int $totalPaise): array
    {
        $memberCount = count($memberIds);
        $baseSharePaise = intdiv($totalPaise, $memberCount);
        $remainderPaise = $totalPaise % $memberCount;

        $computedSplits = [];
        foreach (array_values($memberIds) as $index => $userId) {
            $sharePaise = $baseSharePaise + ($index < $remainderPaise ? 1 : 0);
            $computedSplits[] = [
                'user_id'      => (int) $userId,
                'share_amount' => round($sharePaise / 100, 2),
            ];
        }

        return $computedSplits;
    }

    private function syncSplits(Expense $expense, array $computedSplits, int $actorUserId): void
    {
        $activeUserIds = [];

        foreach ($computedSplits as $splitData) {
            $userId = (int) $splitData['user_id'];
            $activeUserIds[] = $userId;

            $existingSplit = ExpenseSplit::where('expense_id', $expense->id)
                ->where('user_id', $userId)
                ->first();

            if ($existingSplit) {
                $existingSplit->update([
                    'share_amount' => $splitData['share_amount'],
                    'status'       => ExpenseSplit::STATUS_ACTIVE,
                    'updated_by'   => $actorUserId,
                ]);
            } else {
                ExpenseSplit::create([
                    'expense_id'        => $expense->id,
                    'user_id'           => $userId,
                    'share_amount'      => $splitData['share_amount'],
                    'settlement_status' => ExpenseSplit::SETTLEMENT_STATUS_PENDING,
                    'settled_at'        => null,
                    'status'            => ExpenseSplit::STATUS_ACTIVE,
                    'added_by'          => $actorUserId,
                    'updated_by'        => $actorUserId,
                ]);
            }
        }

        ExpenseSplit::where('expense_id', $expense->id)
            ->whereNotIn('user_id', $activeUserIds)
            ->update([
                'status'     => ExpenseSplit::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);
    }

    private function storeBillFile(UploadedFile $file): string
    {
        return app(CloudStorageService::class)->storeUploadedFile(
            $file,
            'uploads/bills',
            'bill',
            ['jpg', 'jpeg', 'png', 'gif', 'pdf'],
            'Allowed file types: jpg, jpeg, png, gif, pdf.'
        );
    }

    private function deleteBillFile(string $filename): void
    {
        app(CloudStorageService::class)->deleteFile('uploads/bills', $filename);
    }
}
