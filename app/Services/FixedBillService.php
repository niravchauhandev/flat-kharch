<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FixedBill;
use App\Models\FixedBillShare;
use App\Models\FixedBillTemplate;
use App\Models\MonthlyPool;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use App\Services\CloudStorageService;
use Illuminate\Support\Str;
use Throwable;

class FixedBillService
{
    public const TIMEZONE = 'Asia/Kolkata';
    private const UPLOAD_DIRECTORY = 'uploads/fixed-bills';
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'pdf'];

    public function __construct(
        protected ExpenseService $expenseService,
        protected MonthlyPoolService $monthlyPoolService,
        protected AppNotificationService $notificationService
    ) {}

    public function getPaginatedBills(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));
        $search = trim((string) ($filters['search'] ?? ''));
        $targetMonth = (int) ($filters['target_month'] ?? 0);
        $targetYear = (int) ($filters['target_year'] ?? 0);
        $billStatus = (int) ($filters['bill_status'] ?? 0);
        $paymentSource = (int) ($filters['payment_source'] ?? 0);

        $query = FixedBill::with([
            'template',
            'monthlyPool',
            'expense',
            'expenseCategory',
            'payer',
            'shares' => function ($shareQuery) {
                $shareQuery->where('status', FixedBillShare::STATUS_ACTIVE)->with('user');
            },
        ])->where('status', FixedBill::STATUS_ACTIVE);

        if ($targetMonth >= 1 && $targetMonth <= 12) {
            $query->where('target_month', $targetMonth);
        }

        if ($targetYear >= 2020 && $targetYear <= 2100) {
            $query->where('target_year', $targetYear);
        }

        if ($billStatus >= FixedBill::BILL_STATUS_DRAFT && $billStatus <= FixedBill::BILL_STATUS_PAID) {
            $query->where('bill_status', $billStatus);
        }

        if ($paymentSource >= FixedBill::PAYMENT_SOURCE_MONTHLY_POOL && $paymentSource <= FixedBill::PAYMENT_SOURCE_DIRECT_SHARES) {
            $query->where('payment_source', $paymentSource);
        }

        if ($search !== '') {
            $query->where(function ($searchQuery) use ($search) {
                $searchQuery->where('bill_code', 'like', "%{$search}%")
                    ->orWhere('bill_name', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('payer', function ($payerQuery) use ($search) {
                        $payerQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    public function findBillById(int $billId): ?FixedBill
    {
        return FixedBill::with([
            'template',
            'monthlyPool',
            'expense',
            'expenseCategory',
            'payer',
            'shares' => function ($shareQuery) {
                $shareQuery->where('status', FixedBillShare::STATUS_ACTIVE)->with('user');
            },
        ])
            ->where('status', FixedBill::STATUS_ACTIVE)
            ->find($billId);
    }

    public function getActiveTemplates(): Collection
    {
        return FixedBillTemplate::with('expenseCategory')
            ->where('status', FixedBillTemplate::STATUS_ACTIVE)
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
            ->orderByDesc('target_year')
            ->orderByDesc('target_month')
            ->orderByDesc('id')
            ->get();
    }

    public function getActiveCategories(): Collection
    {
        return ExpenseCategory::where('status', ExpenseCategory::STATUS_ACTIVE)
            ->orderByDesc('id')
            ->get();
    }

    public function getSummary(int $targetMonth, int $targetYear): array
    {
        $bills = FixedBill::with([
            'shares' => function ($shareQuery) {
                $shareQuery->where('status', FixedBillShare::STATUS_ACTIVE);
            },
        ])
            ->where('status', FixedBill::STATUS_ACTIVE)
            ->where('target_month', $targetMonth)
            ->where('target_year', $targetYear)
            ->get();

        $totalBilled = round((float) $bills->sum('total_amount'), 2);
        $totalPaid = 0.00;
        $scheduledPoolBillsTotal = 0.00;
        $draftCount = 0;
        $paidCount = 0;
        $pendingCount = 0;

        foreach ($bills as $bill) {
            if ((int) $bill->bill_status === FixedBill::BILL_STATUS_DRAFT) {
                $draftCount++;
            }

            if ((int) $bill->bill_status === FixedBill::BILL_STATUS_PAID) {
                $paidCount++;
                $totalPaid += (float) $bill->total_amount;
            } else {
                $pendingCount++;
                if ((int) $bill->payment_source === FixedBill::PAYMENT_SOURCE_DIRECT_SHARES) {
                    $totalPaid += (float) $bill->shares->sum('paid_amount');
                } elseif ((int) $bill->payment_source === FixedBill::PAYMENT_SOURCE_MONTHLY_POOL) {
                    $scheduledPoolBillsTotal += (float) $bill->total_amount;
                }
            }
        }

        $totalPaid = round($totalPaid, 2);
        $totalDue = round(max(0.00, $totalBilled - $totalPaid), 2);
        $scheduledPoolBillsTotal = round($scheduledPoolBillsTotal, 2);

        $pool = $this->resolvePoolForPeriod($targetMonth, $targetYear);
        $poolCoverage = null;

        if ($pool) {
            $financial = $this->monthlyPoolService->getPoolFinancialSummary($pool);
            $contributions = $pool->contributions()->where('status', 1)->get();
            $availableBalance = round((float) $financial['closing_balance'], 2);
            $shortfallAmount = round(max(0.00, $scheduledPoolBillsTotal - $availableBalance), 2);

            $poolCoverage = [
                'pool_id'                    => $pool->id,
                'pool_code'                  => $pool->pool_code,
                'month_name'                 => $pool->month_name,
                'target_year'                => (int) $pool->target_year,
                'pool_status'                => (int) $pool->pool_status,
                'total_target'               => round((float) $pool->total_target_amount, 2),
                'total_collected'            => round((float) $financial['total_collected'], 2),
                'available_balance'          => $availableBalance,
                'scheduled_pool_bills_total' => $scheduledPoolBillsTotal,
                'shortfall_amount'           => $shortfallAmount,
                'is_covered'                 => $shortfallAmount <= 0,
                'paid_members_count'         => $contributions->where('payment_status', 1)->count(),
                'total_members_count'        => $contributions->count(),
            ];
        }

        return [
            'target_month'  => $targetMonth,
            'target_year'   => $targetYear,
            'total_bills'   => $bills->count(),
            'total_billed'  => $totalBilled,
            'total_paid'    => $totalPaid,
            'total_due'     => $totalDue,
            'draft_count'   => $draftCount,
            'paid_count'    => $paidCount,
            'pending_count' => $pendingCount,
            'pool_coverage' => $poolCoverage,
        ];
    }

    public function createTemplate(array $data, int $actorUserId): FixedBillTemplate
    {
        $billName = trim((string) ($data['bill_name'] ?? ''));
        if ($billName === '') {
            throw new Exception('Bill name is required.');
        }

        $exists = FixedBillTemplate::where('status', FixedBillTemplate::STATUS_ACTIVE)
            ->whereRaw('LOWER(bill_name) = ?', [strtolower($billName)])
            ->exists();

        if ($exists) {
            throw new Exception("A template named '{$billName}' already exists.");
        }

        $billType = (int) ($data['bill_type'] ?? FixedBillTemplate::BILL_TYPE_FIXED);
        $dueDay = max(1, min(28, (int) ($data['due_day'] ?? 1)));

        DB::beginTransaction();
        try {
            $template = FixedBillTemplate::create([
                'bill_name'              => $billName,
                'bill_type'              => $billType,
                'default_payment_source' => (int) ($data['default_payment_source'] ?? FixedBillTemplate::PAYMENT_SOURCE_MONTHLY_POOL),
                'expense_category_id'    => !empty($data['expense_category_id']) ? (int) $data['expense_category_id'] : null,
                'default_amount'         => isset($data['default_amount']) && $data['default_amount'] !== '' ? round((float) $data['default_amount'], 2) : null,
                'default_per_unit_rate'  => isset($data['default_per_unit_rate']) && $data['default_per_unit_rate'] !== '' ? round((float) $data['default_per_unit_rate'], 2) : null,
                'due_day'                => $dueDay,
                'icon'                   => !empty($data['icon']) ? trim((string) $data['icon']) : null,
                'notes'                  => !empty($data['notes']) ? trim((string) $data['notes']) : null,
                'status'                 => FixedBillTemplate::STATUS_ACTIVE,
                'added_by'               => $actorUserId,
                'updated_by'             => $actorUserId,
            ]);

            DB::commit();
            return $template->fresh('expenseCategory');
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function updateTemplate(int $templateId, array $data, int $actorUserId): FixedBillTemplate
    {
        $template = FixedBillTemplate::where('status', FixedBillTemplate::STATUS_ACTIVE)->findOrFail($templateId);

        $billName = trim((string) ($data['bill_name'] ?? $template->bill_name));
        if ($billName === '') {
            throw new Exception('Bill name is required.');
        }

        $duplicate = FixedBillTemplate::where('status', FixedBillTemplate::STATUS_ACTIVE)
            ->where('id', '!=', $template->id)
            ->whereRaw('LOWER(bill_name) = ?', [strtolower($billName)])
            ->exists();

        if ($duplicate) {
            throw new Exception("A template named '{$billName}' already exists.");
        }

        DB::beginTransaction();
        try {
            $template->update([
                'bill_name'              => $billName,
                'bill_type'              => (int) ($data['bill_type'] ?? $template->bill_type),
                'default_payment_source' => (int) ($data['default_payment_source'] ?? $template->default_payment_source),
                'expense_category_id'    => array_key_exists('expense_category_id', $data) && !empty($data['expense_category_id'])
                    ? (int) $data['expense_category_id']
                    : null,
                'default_amount'         => array_key_exists('default_amount', $data) && $data['default_amount'] !== '' && $data['default_amount'] !== null
                    ? round((float) $data['default_amount'], 2)
                    : null,
                'default_per_unit_rate'  => array_key_exists('default_per_unit_rate', $data) && $data['default_per_unit_rate'] !== '' && $data['default_per_unit_rate'] !== null
                    ? round((float) $data['default_per_unit_rate'], 2)
                    : null,
                'due_day'                => max(1, min(28, (int) ($data['due_day'] ?? $template->due_day))),
                'icon'                   => array_key_exists('icon', $data) ? (trim((string) $data['icon']) ?: null) : $template->icon,
                'notes'                  => array_key_exists('notes', $data) ? (trim((string) $data['notes']) ?: null) : $template->notes,
                'updated_by'             => $actorUserId,
            ]);

            DB::commit();
            return $template->fresh('expenseCategory');
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function deleteTemplate(int $templateId, int $actorUserId): bool
    {
        $template = FixedBillTemplate::where('status', FixedBillTemplate::STATUS_ACTIVE)->findOrFail($templateId);

        DB::beginTransaction();
        try {
            $updated = $template->update([
                'status'     => FixedBillTemplate::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            DB::commit();
            return (bool) $updated;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function seedDefaultTemplates(int $actorUserId): Collection
    {
        $defaults = [
            [
                'bill_name'              => 'Room Rent',
                'bill_type'              => FixedBillTemplate::BILL_TYPE_FIXED,
                'default_payment_source' => FixedBillTemplate::PAYMENT_SOURCE_MONTHLY_POOL,
                'default_amount'         => null,
                'default_per_unit_rate'  => null,
                'due_day'                => 3,
                'icon'                   => '🏠',
            ],
            [
                'bill_name'              => 'Cook / Rasoi',
                'bill_type'              => FixedBillTemplate::BILL_TYPE_FIXED,
                'default_payment_source' => FixedBillTemplate::PAYMENT_SOURCE_MONTHLY_POOL,
                'default_amount'         => null,
                'default_per_unit_rate'  => null,
                'due_day'                => 5,
                'icon'                   => '🍲',
            ],
            [
                'bill_name'              => 'Electricity Bill',
                'bill_type'              => FixedBillTemplate::BILL_TYPE_METERED,
                'default_payment_source' => FixedBillTemplate::PAYMENT_SOURCE_MONTHLY_POOL,
                'default_amount'         => null,
                'default_per_unit_rate'  => null,
                'due_day'                => 10,
                'icon'                   => '⚡',
            ],
            [
                'bill_name'              => 'WiFi / Broadband',
                'bill_type'              => FixedBillTemplate::BILL_TYPE_FIXED,
                'default_payment_source' => FixedBillTemplate::PAYMENT_SOURCE_MONTHLY_POOL,
                'default_amount'         => null,
                'default_per_unit_rate'  => null,
                'due_day'                => 12,
                'icon'                   => '📶',
            ],
            [
                'bill_name'              => 'Maid / Cleaning',
                'bill_type'              => FixedBillTemplate::BILL_TYPE_FIXED,
                'default_payment_source' => FixedBillTemplate::PAYMENT_SOURCE_MONTHLY_POOL,
                'default_amount'         => null,
                'default_per_unit_rate'  => null,
                'due_day'                => 10,
                'icon'                   => '🧹',
            ],
            [
                'bill_name'              => 'Water Cans',
                'bill_type'              => FixedBillTemplate::BILL_TYPE_VARIABLE,
                'default_payment_source' => FixedBillTemplate::PAYMENT_SOURCE_MONTHLY_POOL,
                'default_amount'         => null,
                'default_per_unit_rate'  => null,
                'due_day'                => 15,
                'icon'                   => '💧',
            ],
        ];

        $created = collect();

        DB::beginTransaction();
        try {
            $category = $this->findOrCreateFixedBillsCategory($actorUserId);

            foreach ($defaults as $item) {
                $existing = FixedBillTemplate::where('status', FixedBillTemplate::STATUS_ACTIVE)
                    ->whereRaw('LOWER(bill_name) = ?', [strtolower($item['bill_name'])])
                    ->first();

                if ($existing) {
                    continue;
                }

                $created->push(FixedBillTemplate::create([
                    'bill_name'              => $item['bill_name'],
                    'bill_type'              => $item['bill_type'],
                    'default_payment_source' => $item['default_payment_source'],
                    'expense_category_id'    => $category->id,
                    'default_amount'         => $item['default_amount'],
                    'default_per_unit_rate'  => $item['default_per_unit_rate'],
                    'due_day'                => $item['due_day'],
                    'icon'                   => $item['icon'],
                    'status'                 => FixedBillTemplate::STATUS_ACTIVE,
                    'added_by'               => $actorUserId,
                    'updated_by'             => $actorUserId,
                ]));
            }

            DB::commit();
            return $created;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function generateMonthlyBills(int $targetMonth, int $targetYear, ?int $actorUserId = null): array
    {
        if ($targetMonth < 1 || $targetMonth > 12) {
            throw new Exception('Target month must be between 1 and 12.');
        }

        $templates = FixedBillTemplate::where('status', FixedBillTemplate::STATUS_ACTIVE)
            ->orderBy('due_day', 'asc')
            ->get();

        if ($templates->isEmpty()) {
            return [
                'created_count' => 0,
                'skipped_count' => 0,
                'bills'         => [],
            ];
        }

        $activeMembers = $this->getActiveMembers();
        $memberCount = max(1, $activeMembers->count());
        $pool = $this->resolvePoolForPeriod($targetMonth, $targetYear);

        $createdBills = [];
        $skippedCount = 0;

        DB::beginTransaction();
        try {
            foreach ($templates as $template) {
                $exists = FixedBill::where('status', FixedBill::STATUS_ACTIVE)
                    ->where('template_id', $template->id)
                    ->where('target_month', $targetMonth)
                    ->where('target_year', $targetYear)
                    ->exists();

                if ($exists) {
                    $skippedCount++;
                    continue;
                }

                $dueDay = max(1, min(28, (int) $template->due_day));
                $dueDate = Carbon::createFromDate($targetYear, $targetMonth, $dueDay, self::TIMEZONE)->toDateString();

                $meterPrevious = null;
                $perUnitRate = $template->default_per_unit_rate !== null ? round((float) $template->default_per_unit_rate, 2) : null;
                $totalAmount = 0.00;
                $billStatus = FixedBill::BILL_STATUS_DRAFT;

                if ((int) $template->bill_type === FixedBillTemplate::BILL_TYPE_METERED) {
                    $lastMeterBill = FixedBill::where('status', FixedBill::STATUS_ACTIVE)
                        ->where('template_id', $template->id)
                        ->whereNotNull('meter_current_reading')
                        ->where(function ($periodQuery) use ($targetYear, $targetMonth) {
                            $periodQuery->where('target_year', '<', $targetYear)
                                ->orWhere(function ($sameYearQuery) use ($targetYear, $targetMonth) {
                                    $sameYearQuery->where('target_year', $targetYear)
                                        ->where('target_month', '<', $targetMonth);
                                });
                        })
                        ->orderByDesc('target_year')
                        ->orderByDesc('target_month')
                        ->orderByDesc('id')
                        ->first();

                    $meterPrevious = $lastMeterBill ? round((float) $lastMeterBill->meter_current_reading, 2) : 0.00;
                    $billStatus = FixedBill::BILL_STATUS_DRAFT;
                } else {
                    $defaultAmount = $template->default_amount !== null ? round((float) $template->default_amount, 2) : 0.00;
                    if ($defaultAmount > 0) {
                        $totalAmount = $defaultAmount;
                        $billStatus = FixedBill::BILL_STATUS_SCHEDULED;
                    }
                }

                $perHeadShare = $totalAmount > 0 ? round($totalAmount / $memberCount, 2) : 0.00;

                $bill = FixedBill::create([
                    'bill_code'              => FixedBill::generateUniqueBillCode($targetYear, $targetMonth),
                    'template_id'            => $template->id,
                    'monthly_pool_id'        => $pool?->id,
                    'expense_category_id'    => $template->expense_category_id,
                    'bill_name'              => $template->bill_name,
                    'bill_type'              => (int) $template->bill_type,
                    'payment_source'         => (int) $template->default_payment_source,
                    'target_month'           => $targetMonth,
                    'target_year'            => $targetYear,
                    'total_amount'           => $totalAmount,
                    'meter_previous_reading' => $meterPrevious,
                    'meter_current_reading'  => null,
                    'units_consumed'         => null,
                    'per_unit_rate'          => $perUnitRate,
                    'per_head_share'         => $perHeadShare,
                    'member_count'           => $memberCount,
                    'due_date'               => $dueDate,
                    'bill_status'            => $billStatus,
                    'notes'                  => $template->notes,
                    'status'                 => FixedBill::STATUS_ACTIVE,
                    'added_by'               => $actorUserId,
                    'updated_by'             => $actorUserId,
                ]);

                if ($totalAmount > 0 && $activeMembers->isNotEmpty()) {
                    $shareStatus = (int) $bill->payment_source === FixedBill::PAYMENT_SOURCE_DIRECT_SHARES
                        ? FixedBillShare::PAYMENT_STATUS_PENDING
                        : FixedBillShare::PAYMENT_STATUS_COVERED_BY_POOL;

                    $this->syncBillShares($bill, $activeMembers, $shareStatus, $actorUserId);
                }

                $createdBills[] = $bill;
            }

            if (count($createdBills) > 0) {
                $monthLabel = config("constants.MONTHS.{$targetMonth}") ?? (string) $targetMonth;
                $adminIds = User::where('status', 1)
                    ->where('is_active', 1)
                    ->where('role', 1)
                    ->pluck('id');

                if ($adminIds->isNotEmpty()) {
                    $this->notificationService->notifyUsers(
                        $adminIds,
                        [
                            'notification_type' => AppNotification::TYPE_GENERAL,
                            'title'             => "Fixed bills ready for {$monthLabel} {$targetYear}",
                            'message'           => count($createdBills) . ' recurring bill(s) generated. Fill any pending meter readings and track due dates.',
                            'action_url'        => '/fixed-bills',
                            'reference_date'    => Carbon::createFromDate($targetYear, $targetMonth, 1, self::TIMEZONE)->toDateString(),
                        ],
                        $actorUserId
                    );
                }
            }

            DB::commit();

            return [
                'created_count' => count($createdBills),
                'skipped_count' => $skippedCount,
                'bills'         => $createdBills,
            ];
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function createBill(array $data, ?UploadedFile $billFile, int $actorUserId): FixedBill
    {
        $billName = trim((string) ($data['bill_name'] ?? ''));
        if ($billName === '') {
            throw new Exception('Bill name is required.');
        }

        $targetMonth = (int) ($data['target_month'] ?? Carbon::now(self::TIMEZONE)->month);
        $targetYear = (int) ($data['target_year'] ?? Carbon::now(self::TIMEZONE)->year);
        $billType = (int) ($data['bill_type'] ?? FixedBill::BILL_TYPE_FIXED);
        $paymentSource = (int) ($data['payment_source'] ?? FixedBill::PAYMENT_SOURCE_MONTHLY_POOL);

        $computed = $this->calculateBillAmounts($billType, $data);
        $activeMembers = $this->getActiveMembers();
        $memberCount = max(1, $activeMembers->count());
        $perHeadShare = $computed['total_amount'] > 0 ? round($computed['total_amount'] / $memberCount, 2) : 0.00;

        $monthlyPoolId = !empty($data['monthly_pool_id'])
            ? (int) $data['monthly_pool_id']
            : $this->resolvePoolForPeriod($targetMonth, $targetYear)?->id;

        $dueDate = !empty($data['due_date'])
            ? Carbon::parse($data['due_date'], self::TIMEZONE)->toDateString()
            : Carbon::createFromDate($targetYear, $targetMonth, 1, self::TIMEZONE)->toDateString();

        $billStatus = $computed['total_amount'] > 0
            ? FixedBill::BILL_STATUS_SCHEDULED
            : FixedBill::BILL_STATUS_DRAFT;

        $storedFileName = null;

        DB::beginTransaction();
        try {
            if ($billFile) {
                $storedFileName = $this->storeBillFile($billFile);
            }

            $bill = FixedBill::create([
                'bill_code'              => FixedBill::generateUniqueBillCode($targetYear, $targetMonth),
                'template_id'            => !empty($data['template_id']) ? (int) $data['template_id'] : null,
                'monthly_pool_id'        => $monthlyPoolId,
                'expense_category_id'    => !empty($data['expense_category_id']) ? (int) $data['expense_category_id'] : null,
                'bill_name'              => $billName,
                'bill_type'              => $billType,
                'payment_source'         => $paymentSource,
                'target_month'           => $targetMonth,
                'target_year'            => $targetYear,
                'total_amount'           => $computed['total_amount'],
                'meter_previous_reading' => $computed['meter_previous_reading'],
                'meter_current_reading'  => $computed['meter_current_reading'],
                'units_consumed'         => $computed['units_consumed'],
                'per_unit_rate'          => $computed['per_unit_rate'],
                'per_head_share'         => $perHeadShare,
                'member_count'           => $memberCount,
                'due_date'               => $dueDate,
                'bill_image'             => $storedFileName,
                'bill_status'            => $billStatus,
                'notes'                  => !empty($data['notes']) ? trim((string) $data['notes']) : null,
                'status'                 => FixedBill::STATUS_ACTIVE,
                'added_by'               => $actorUserId,
                'updated_by'             => $actorUserId,
            ]);

            if ($computed['total_amount'] > 0 && $activeMembers->isNotEmpty()) {
                $shareStatus = $paymentSource === FixedBill::PAYMENT_SOURCE_DIRECT_SHARES
                    ? FixedBillShare::PAYMENT_STATUS_PENDING
                    : FixedBillShare::PAYMENT_STATUS_COVERED_BY_POOL;

                $this->syncBillShares($bill, $activeMembers, $shareStatus, $actorUserId);
            }

            DB::commit();
            return $this->findBillById($bill->id);
        } catch (Throwable $exception) {
            DB::rollBack();
            if ($storedFileName) {
                $this->deleteBillFile($storedFileName);
            }
            throw $exception;
        }
    }

    public function updateBill(int $billId, array $data, ?UploadedFile $billFile, int $actorUserId): FixedBill
    {
        $bill = FixedBill::where('status', FixedBill::STATUS_ACTIVE)->findOrFail($billId);

        if ((int) $bill->bill_status === FixedBill::BILL_STATUS_PAID && $bill->expense_id) {
            throw new Exception('Paid bills linked to expenses cannot be edited directly. Delete and re-log if needed.');
        }

        $billType = (int) ($data['bill_type'] ?? $bill->bill_type);
        $paymentSource = (int) ($data['payment_source'] ?? $bill->payment_source);
        $computed = $this->calculateBillAmounts($billType, $data);

        $activeMembers = $this->getActiveMembers();
        $memberCount = max(1, $activeMembers->count());
        $perHeadShare = $computed['total_amount'] > 0 ? round($computed['total_amount'] / $memberCount, 2) : 0.00;

        $oldFileName = $bill->bill_image;
        $newFileName = $oldFileName;
        $uploadedNewFile = null;
        $removeBill = filter_var($data['remove_bill'] ?? false, FILTER_VALIDATE_BOOLEAN);

        DB::beginTransaction();
        try {
            if ($billFile) {
                $uploadedNewFile = $this->storeBillFile($billFile);
                $newFileName = $uploadedNewFile;
            } elseif ($removeBill) {
                $newFileName = null;
            }

            $billStatus = $bill->bill_status;
            if ((int) $bill->bill_status === FixedBill::BILL_STATUS_DRAFT && $computed['total_amount'] > 0) {
                $billStatus = FixedBill::BILL_STATUS_SCHEDULED;
            } elseif ($computed['total_amount'] <= 0) {
                $billStatus = FixedBill::BILL_STATUS_DRAFT;
            }

            $targetMonth = (int) ($data['target_month'] ?? $bill->target_month);
            $targetYear = (int) ($data['target_year'] ?? $bill->target_year);

            $bill->update([
                'monthly_pool_id'        => array_key_exists('monthly_pool_id', $data) && !empty($data['monthly_pool_id'])
                    ? (int) $data['monthly_pool_id']
                    : ($bill->monthly_pool_id ?? $this->resolvePoolForPeriod($targetMonth, $targetYear)?->id),
                'expense_category_id'    => array_key_exists('expense_category_id', $data)
                    ? (!empty($data['expense_category_id']) ? (int) $data['expense_category_id'] : null)
                    : $bill->expense_category_id,
                'bill_name'              => trim((string) ($data['bill_name'] ?? $bill->bill_name)),
                'bill_type'              => $billType,
                'payment_source'         => $paymentSource,
                'target_month'           => $targetMonth,
                'target_year'            => $targetYear,
                'total_amount'           => $computed['total_amount'],
                'meter_previous_reading' => $computed['meter_previous_reading'],
                'meter_current_reading'  => $computed['meter_current_reading'],
                'units_consumed'         => $computed['units_consumed'],
                'per_unit_rate'          => $computed['per_unit_rate'],
                'per_head_share'         => $perHeadShare,
                'member_count'           => $memberCount,
                'due_date'               => !empty($data['due_date'])
                    ? Carbon::parse($data['due_date'], self::TIMEZONE)->toDateString()
                    : $bill->due_date->toDateString(),
                'bill_image'             => $newFileName,
                'bill_status'            => $billStatus,
                'notes'                  => array_key_exists('notes', $data)
                    ? (trim((string) $data['notes']) ?: null)
                    : $bill->notes,
                'updated_by'             => $actorUserId,
            ]);

            if ($computed['total_amount'] > 0 && $activeMembers->isNotEmpty()) {
                $shareStatus = $paymentSource === FixedBill::PAYMENT_SOURCE_DIRECT_SHARES
                    ? FixedBillShare::PAYMENT_STATUS_PENDING
                    : FixedBillShare::PAYMENT_STATUS_COVERED_BY_POOL;

                $this->syncBillShares($bill, $activeMembers, $shareStatus, $actorUserId);
            } else {
                FixedBillShare::where('fixed_bill_id', $bill->id)->update([
                    'status'     => FixedBillShare::STATUS_DELETED,
                    'updated_by' => $actorUserId,
                ]);
            }

            if ($paymentSource === FixedBill::PAYMENT_SOURCE_DIRECT_SHARES && $computed['total_amount'] > 0) {
                $this->recalculateBillCollectionStatus($bill, $actorUserId);
            }

            DB::commit();

            if (($uploadedNewFile || $removeBill) && $oldFileName && $oldFileName !== $newFileName) {
                $this->deleteBillFile($oldFileName);
            }

            return $this->findBillById($bill->id);
        } catch (Throwable $exception) {
            DB::rollBack();
            if ($uploadedNewFile) {
                $this->deleteBillFile($uploadedNewFile);
            }
            throw $exception;
        }
    }

    public function payBill(int $billId, array $data, ?UploadedFile $billFile, int $actorUserId): array
    {
        $bill = FixedBill::where('status', FixedBill::STATUS_ACTIVE)->findOrFail($billId);

        if ((int) $bill->bill_status === FixedBill::BILL_STATUS_PAID) {
            throw new Exception('This fixed bill has already been paid.');
        }

        $totalAmount = round((float) $bill->total_amount, 2);
        if ($totalAmount <= 0) {
            throw new Exception('Enter the bill amount or meter reading before marking this bill as paid.');
        }

        $paymentSource = (int) ($data['payment_source'] ?? $bill->payment_source);
        if (!in_array($paymentSource, [FixedBill::PAYMENT_SOURCE_MONTHLY_POOL, FixedBill::PAYMENT_SOURCE_PERSONAL], true)) {
            throw new Exception('Use individual member share payments for Direct Member Shares bills.');
        }

        $paymentMode = (int) ($data['payment_mode'] ?? FixedBill::PAYMENT_MODE_UPI);
        $paidBy = !empty($data['paid_by']) ? (int) $data['paid_by'] : $actorUserId;
        $paidAt = !empty($data['paid_at'])
            ? Carbon::parse($data['paid_at'], self::TIMEZONE)
            : Carbon::now(self::TIMEZONE);

        $pool = null;
        if (!empty($data['monthly_pool_id'])) {
            $pool = MonthlyPool::where('status', 1)->find((int) $data['monthly_pool_id']);
        }
        if (!$pool && $bill->monthly_pool_id) {
            $pool = MonthlyPool::where('status', 1)->find($bill->monthly_pool_id);
        }
        if (!$pool) {
            $pool = $this->resolvePoolForPeriod((int) $bill->target_month, (int) $bill->target_year);
        }

        if ($paymentSource === FixedBill::PAYMENT_SOURCE_MONTHLY_POOL && !$pool) {
            throw new Exception('No active Monthly Pool found to deduct this bill. Create a Monthly Pool first or record as Personal payment.');
        }

        $oldFileName = $bill->bill_image;
        $uploadedNewFile = null;
        $newFileName = $oldFileName;
        $poolShortfallWarning = null;

        DB::beginTransaction();
        try {
            if ($billFile) {
                $uploadedNewFile = $this->storeBillFile($billFile);
                $newFileName = $uploadedNewFile;
            }

            $categoryId = $bill->expense_category_id;
            if (!$categoryId || !ExpenseCategory::where('id', $categoryId)->where('status', ExpenseCategory::STATUS_ACTIVE)->exists()) {
                $categoryId = $this->findOrCreateFixedBillsCategory($actorUserId)->id;
            }

            $activeMembers = $this->getActiveMembers();
            $expenseNote = "Fixed Bill Ref: {$bill->bill_code}";
            if (!empty($data['notes'])) {
                $expenseNote .= ' — ' . trim((string) $data['notes']);
            }

            $expense = $this->expenseService->createExpense(
                [
                    'title'           => "{$bill->bill_name} ({$bill->month_name} {$bill->target_year})",
                    'category_id'     => $categoryId,
                    'monthly_pool_id' => $paymentSource === FixedBill::PAYMENT_SOURCE_MONTHLY_POOL ? $pool->id : null,
                    'total_amount'    => $totalAmount,
                    'paid_by'         => $paidBy,
                    'expense_date'    => $paidAt->toDateString(),
                    'payment_source'  => $paymentSource === FixedBill::PAYMENT_SOURCE_MONTHLY_POOL
                        ? Expense::PAYMENT_SOURCE_MONTHLY_POOL
                        : Expense::PAYMENT_SOURCE_PERSONAL,
                    'payment_mode'    => $paymentMode,
                    'split_type'      => Expense::SPLIT_TYPE_EQUAL,
                    'notes'           => $expenseNote,
                ],
                null,
                $actorUserId
            );

            $bill->update([
                'monthly_pool_id'     => $pool?->id,
                'expense_id'          => $expense->id,
                'expense_category_id' => $categoryId,
                'payment_source'      => $paymentSource,
                'payment_mode'        => $paymentMode,
                'paid_by'             => $paidBy,
                'paid_at'             => $paidAt,
                'bill_image'          => $newFileName,
                'bill_status'         => FixedBill::BILL_STATUS_PAID,
                'member_count'        => max(1, $activeMembers->count()),
                'per_head_share'      => round($totalAmount / max(1, $activeMembers->count()), 2),
                'notes'               => !empty($data['notes']) ? trim((string) $data['notes']) : $bill->notes,
                'updated_by'          => $actorUserId,
            ]);

            if ($activeMembers->isNotEmpty()) {
                $this->syncBillShares($bill, $activeMembers, FixedBillShare::PAYMENT_STATUS_COVERED_BY_POOL, $actorUserId);
            }

            if ($paymentSource === FixedBill::PAYMENT_SOURCE_MONTHLY_POOL && $pool) {
                $financial = $this->monthlyPoolService->getPoolFinancialSummary($pool);
                $remainingBalance = round((float) $financial['closing_balance'], 2);
                if ($remainingBalance < 0) {
                    $shortAmount = number_format(abs($remainingBalance), 2);
                    $poolShortfallWarning = "Paid from pool. Pool balance is temporarily short by ₹{$shortAmount} until remaining members complete contributions.";
                }
            }

            DB::commit();

            if ($uploadedNewFile && $oldFileName && $oldFileName !== $uploadedNewFile) {
                $this->deleteBillFile($oldFileName);
            }

            return [
                'bill'                   => $this->findBillById($bill->id),
                'expense_code'           => $expense->expense_code,
                'pool_shortfall_warning' => $poolShortfallWarning,
            ];
        } catch (Throwable $exception) {
            DB::rollBack();
            if ($uploadedNewFile) {
                $this->deleteBillFile($uploadedNewFile);
            }
            throw $exception;
        }
    }

    public function recordSharePayment(int $shareId, array $data, int $actorUserId): FixedBillShare
    {
        $share = FixedBillShare::with('fixedBill')
            ->where('status', FixedBillShare::STATUS_ACTIVE)
            ->findOrFail($shareId);

        $bill = $share->fixedBill;
        if (!$bill || (int) $bill->status !== FixedBill::STATUS_ACTIVE) {
            throw new Exception('Parent fixed bill not found.');
        }

        if ((int) $bill->payment_source !== FixedBill::PAYMENT_SOURCE_DIRECT_SHARES) {
            throw new Exception('This bill is managed through Monthly Pool or Personal payment, not direct share collection.');
        }

        $paidAmount = round((float) ($data['paid_amount'] ?? 0), 2);
        if ($paidAmount < 0) {
            throw new Exception('Paid amount cannot be negative.');
        }

        $expectedAmount = round((float) $share->expected_amount, 2);
        if ($paidAmount >= $expectedAmount && $expectedAmount > 0) {
            $paymentStatus = FixedBillShare::PAYMENT_STATUS_PAID;
        } elseif ($paidAmount > 0) {
            $paymentStatus = FixedBillShare::PAYMENT_STATUS_PARTIAL;
        } else {
            $paymentStatus = FixedBillShare::PAYMENT_STATUS_PENDING;
        }

        DB::beginTransaction();
        try {
            $share->update([
                'paid_amount'           => $paidAmount,
                'payment_status'        => $paymentStatus,
                'payment_mode'          => !empty($data['payment_mode']) ? (int) $data['payment_mode'] : null,
                'transaction_reference' => !empty($data['transaction_reference']) ? trim((string) $data['transaction_reference']) : null,
                'payment_date'          => !empty($data['payment_date'])
                    ? Carbon::parse($data['payment_date'], self::TIMEZONE)->toDateString()
                    : Carbon::now(self::TIMEZONE)->toDateString(),
                'notes'                 => array_key_exists('notes', $data) ? (trim((string) $data['notes']) ?: null) : $share->notes,
                'updated_by'            => $actorUserId,
            ]);

            $this->recalculateBillCollectionStatus($bill, $actorUserId);

            DB::commit();
            return $share->fresh(['user', 'fixedBill']);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function deleteBill(int $billId, int $actorUserId): bool
    {
        $bill = FixedBill::where('status', FixedBill::STATUS_ACTIVE)->findOrFail($billId);
        $oldFileName = $bill->bill_image;
        $linkedExpenseId = $bill->expense_id;

        DB::beginTransaction();
        try {
            $bill->update([
                'status'     => FixedBill::STATUS_DELETED,
                'bill_image' => null,
                'expense_id' => null,
                'updated_by' => $actorUserId,
            ]);

            FixedBillShare::where('fixed_bill_id', $bill->id)->update([
                'status'     => FixedBillShare::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);

            if ($linkedExpenseId) {
                $existingExpense = Expense::where('id', $linkedExpenseId)
                    ->where('status', '!=', Expense::STATUS_DELETED)
                    ->exists();
                if ($existingExpense) {
                    $this->expenseService->deleteExpense((int) $linkedExpenseId, $actorUserId);
                }
            }

            DB::commit();

            if ($oldFileName) {
                $this->deleteBillFile($oldFileName);
            }

            return true;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function generateShareWhatsAppUrl(int $shareId): string
    {
        $share = FixedBillShare::with(['fixedBill', 'user'])
            ->where('status', FixedBillShare::STATUS_ACTIVE)
            ->findOrFail($shareId);

        $member = $share->user;
        $bill = $share->fixedBill;

        $phone = preg_replace('/[^0-9]/', '', $member->phone ?? '');
        if (strlen($phone) === 10) {
            $phone = '91' . $phone;
        }

        $expected = number_format((float) $share->expected_amount, 2);
        $paid = number_format((float) $share->paid_amount, 2);
        $pending = number_format(max(0.00, (float) $share->expected_amount - (float) $share->paid_amount), 2);
        $dueLabel = $bill->due_date ? $bill->due_date->format('d M Y') : '-';

        $message = "Hey {$member->name}! 👋\n\n"
            . "Reminder for *{$bill->bill_name}* ({$bill->bill_code}) - {$bill->month_name} {$bill->target_year}.\n"
            . "• Share: ₹{$expected}\n"
            . "• Paid: ₹{$paid}\n"
            . "• Pending: *₹{$pending}*\n"
            . "• Due Date: {$dueLabel}\n\n"
            . "Please clear your share via UPI / Cash. Thank you! 🏠";

        return 'https://api.whatsapp.com/send?phone=' . urlencode($phone) . '&text=' . urlencode($message);
    }

    public function sendDueReminders(?string $referenceDate = null): array
    {
        $today = $referenceDate
            ? Carbon::parse($referenceDate, self::TIMEZONE)->startOfDay()
            : Carbon::now(self::TIMEZONE)->startOfDay();
        $tomorrow = $today->copy()->addDay();

        $dueBills = FixedBill::where('status', FixedBill::STATUS_ACTIVE)
            ->whereIn('bill_status', [FixedBill::BILL_STATUS_DRAFT, FixedBill::BILL_STATUS_SCHEDULED, FixedBill::BILL_STATUS_PARTIAL])
            ->whereDate('due_date', '<=', $tomorrow->toDateString())
            ->orderBy('due_date', 'asc')
            ->get();

        if ($dueBills->isEmpty()) {
            return ['notified_bills' => 0, 'notifications_sent' => 0];
        }

        $adminIds = User::where('status', 1)
            ->where('is_active', 1)
            ->where('role', 1)
            ->pluck('id');

        $notificationsSent = 0;

        foreach ($dueBills as $bill) {
            $dueDate = Carbon::parse($bill->due_date, self::TIMEZONE)->startOfDay();
            $isOverdue = $dueDate->lt($today);
            $isToday = $dueDate->equalTo($today);
            $amountLabel = (float) $bill->total_amount > 0
                ? '₹' . number_format((float) $bill->total_amount, 2)
                : 'Amount pending';

            $prefix = $isOverdue ? 'Overdue' : ($isToday ? 'Due today' : 'Due tomorrow');
            $message = "{$bill->bill_name} ({$amountLabel}) — due {$dueDate->format('d M Y')}.";

            if ($adminIds->isNotEmpty()) {
                $notificationsSent += $this->notificationService->notifyUsers(
                    $adminIds,
                    [
                        'notification_type' => AppNotification::TYPE_GENERAL,
                        'title'             => "{$prefix}: {$bill->bill_name}",
                        'message'           => $message,
                        'action_url'        => '/fixed-bills',
                        'reference_date'    => $today->toDateString(),
                        'reference_id'      => $bill->id,
                    ]
                );
            }
        }

        return [
            'notified_bills'     => $dueBills->count(),
            'notifications_sent' => $notificationsSent,
        ];
    }

    private function calculateBillAmounts(int $billType, array $data): array
    {
        if ($billType === FixedBill::BILL_TYPE_METERED) {
            $previous = isset($data['meter_previous_reading']) && $data['meter_previous_reading'] !== '' && $data['meter_previous_reading'] !== null
                ? round((float) $data['meter_previous_reading'], 2)
                : null;
            $current = isset($data['meter_current_reading']) && $data['meter_current_reading'] !== '' && $data['meter_current_reading'] !== null
                ? round((float) $data['meter_current_reading'], 2)
                : null;
            $rate = isset($data['per_unit_rate']) && $data['per_unit_rate'] !== '' && $data['per_unit_rate'] !== null
                ? round((float) $data['per_unit_rate'], 2)
                : null;

            if ($previous !== null && $current !== null && $current < $previous) {
                throw new Exception('Current meter reading cannot be less than previous meter reading.');
            }

            $units = null;
            $totalAmount = 0.00;

            if ($previous !== null && $current !== null) {
                $units = round($current - $previous, 2);
                if ($rate !== null && $rate > 0) {
                    $totalAmount = round($units * $rate, 2);
                } elseif (isset($data['total_amount']) && (float) $data['total_amount'] > 0) {
                    $totalAmount = round((float) $data['total_amount'], 2);
                }
            } elseif (isset($data['total_amount']) && (float) $data['total_amount'] > 0) {
                $totalAmount = round((float) $data['total_amount'], 2);
            }

            return [
                'total_amount'           => $totalAmount,
                'meter_previous_reading' => $previous,
                'meter_current_reading'  => $current,
                'units_consumed'         => $units,
                'per_unit_rate'          => $rate,
            ];
        }

        $totalAmount = isset($data['total_amount']) && $data['total_amount'] !== '' && $data['total_amount'] !== null
            ? round(max(0.00, (float) $data['total_amount']), 2)
            : 0.00;

        return [
            'total_amount'           => $totalAmount,
            'meter_previous_reading' => null,
            'meter_current_reading'  => null,
            'units_consumed'         => null,
            'per_unit_rate'          => null,
        ];
    }

    private function syncBillShares(FixedBill $bill, Collection $members, int $defaultPaymentStatus, ?int $actorUserId): void
    {
        $totalPaisa = (int) round((float) $bill->total_amount * 100);
        $count = $members->count();
        if ($count === 0 || $totalPaisa <= 0) {
            return;
        }

        $basePaisa = intdiv($totalPaisa, $count);
        $remainder = $totalPaisa % $count;

        $activeUserIds = [];

        foreach ($members->values() as $index => $member) {
            $sharePaisa = $basePaisa + ($index < $remainder ? 1 : 0);
            $expectedAmount = round($sharePaisa / 100, 2);
            $activeUserIds[] = $member->id;

            $existing = FixedBillShare::where('fixed_bill_id', $bill->id)
                ->where('user_id', $member->id)
                ->first();

            if ($existing) {
                $isCovered = $defaultPaymentStatus === FixedBillShare::PAYMENT_STATUS_COVERED_BY_POOL;
                $paidAmount = $isCovered ? $expectedAmount : round((float) $existing->paid_amount, 2);
                $paymentStatus = $isCovered
                    ? FixedBillShare::PAYMENT_STATUS_COVERED_BY_POOL
                    : ((int) $existing->payment_status === FixedBillShare::PAYMENT_STATUS_COVERED_BY_POOL
                        ? FixedBillShare::PAYMENT_STATUS_PENDING
                        : (int) $existing->payment_status);

                if (!$isCovered) {
                    if ($paidAmount >= $expectedAmount && $expectedAmount > 0) {
                        $paymentStatus = FixedBillShare::PAYMENT_STATUS_PAID;
                    } elseif ($paidAmount > 0) {
                        $paymentStatus = FixedBillShare::PAYMENT_STATUS_PARTIAL;
                    } else {
                        $paymentStatus = FixedBillShare::PAYMENT_STATUS_PENDING;
                    }
                }

                $existing->update([
                    'expected_amount' => $expectedAmount,
                    'paid_amount'     => $paidAmount,
                    'payment_status'  => $paymentStatus,
                    'status'          => FixedBillShare::STATUS_ACTIVE,
                    'updated_by'      => $actorUserId,
                ]);
            } else {
                FixedBillShare::create([
                    'fixed_bill_id'   => $bill->id,
                    'user_id'         => $member->id,
                    'expected_amount' => $expectedAmount,
                    'paid_amount'     => $defaultPaymentStatus === FixedBillShare::PAYMENT_STATUS_COVERED_BY_POOL ? $expectedAmount : 0.00,
                    'payment_status'  => $defaultPaymentStatus,
                    'status'          => FixedBillShare::STATUS_ACTIVE,
                    'added_by'        => $actorUserId,
                    'updated_by'      => $actorUserId,
                ]);
            }
        }

        FixedBillShare::where('fixed_bill_id', $bill->id)
            ->whereNotIn('user_id', $activeUserIds)
            ->update([
                'status'     => FixedBillShare::STATUS_DELETED,
                'updated_by' => $actorUserId,
            ]);
    }

    private function recalculateBillCollectionStatus(FixedBill $bill, ?int $actorUserId): void
    {
        $shares = FixedBillShare::where('fixed_bill_id', $bill->id)
            ->where('status', FixedBillShare::STATUS_ACTIVE)
            ->get();

        if ($shares->isEmpty()) {
            return;
        }

        $totalExpected = round((float) $shares->sum('expected_amount'), 2);
        $totalPaid = round((float) $shares->sum('paid_amount'), 2);

        if ($totalExpected > 0 && $totalPaid >= $totalExpected) {
            $newStatus = FixedBill::BILL_STATUS_PAID;
        } elseif ($totalPaid > 0) {
            $newStatus = FixedBill::BILL_STATUS_PARTIAL;
        } else {
            $newStatus = FixedBill::BILL_STATUS_SCHEDULED;
        }

        $bill->update([
            'bill_status' => $newStatus,
            'paid_at'     => $newStatus === FixedBill::BILL_STATUS_PAID ? Carbon::now(self::TIMEZONE) : null,
            'updated_by'  => $actorUserId,
        ]);
    }

    private function resolvePoolForPeriod(int $targetMonth, int $targetYear): ?MonthlyPool
    {
        $exactPool = MonthlyPool::where('status', 1)
            ->where('target_month', $targetMonth)
            ->where('target_year', $targetYear)
            ->orderByDesc('id')
            ->first();

        if ($exactPool) {
            return $exactPool;
        }

        return MonthlyPool::where('status', 1)
            ->where('pool_status', 1)
            ->orderByDesc('id')
            ->first();
    }

    private function findOrCreateFixedBillsCategory(int $actorUserId): ExpenseCategory
    {
        $existing = ExpenseCategory::where('status', ExpenseCategory::STATUS_ACTIVE)
            ->whereRaw('LOWER(name) = ?', ['fixed bills'])
            ->first();

        if ($existing) {
            return $existing;
        }

        return ExpenseCategory::create([
            'name'          => 'Fixed Bills',
            'icon'          => '🏠',
            'color_code'    => '#0EA5E9',
            'category_type' => ExpenseCategory::CATEGORY_TYPE_FIXED,
            'status'        => ExpenseCategory::STATUS_ACTIVE,
            'added_by'      => $actorUserId,
            'updated_by'    => $actorUserId,
        ]);
    }

    private function storeBillFile(UploadedFile $file): string
    {
        return app(CloudStorageService::class)->storeUploadedFile(
            $file,
            self::UPLOAD_DIRECTORY,
            'bill',
            self::ALLOWED_EXTENSIONS,
            'WebP images are not allowed. Allowed file types: jpg, jpeg, png, gif, pdf.'
        );
    }

    private function deleteBillFile(string $fileName): void
    {
        app(CloudStorageService::class)->deleteFile(self::UPLOAD_DIRECTORY, $fileName);
    }
}
