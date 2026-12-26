<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedBill extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    public const BILL_TYPE_FIXED = 1;
    public const BILL_TYPE_METERED = 2;
    public const BILL_TYPE_VARIABLE = 3;

    public const PAYMENT_SOURCE_MONTHLY_POOL = 1;
    public const PAYMENT_SOURCE_PERSONAL = 2;
    public const PAYMENT_SOURCE_DIRECT_SHARES = 3;

    public const PAYMENT_MODE_CASH = 1;
    public const PAYMENT_MODE_UPI = 2;
    public const PAYMENT_MODE_CARD = 3;
    public const PAYMENT_MODE_BANK_TRANSFER = 4;

    public const BILL_STATUS_DRAFT = 1;
    public const BILL_STATUS_SCHEDULED = 2;
    public const BILL_STATUS_PARTIAL = 3;
    public const BILL_STATUS_PAID = 4;

    protected $table = 'fixed_bills';

    protected $fillable = [
        'bill_code',
        'template_id',
        'monthly_pool_id',
        'expense_id',
        'expense_category_id',
        'bill_name',
        'bill_type',
        'payment_source',
        'payment_mode',
        'target_month',
        'target_year',
        'total_amount',
        'meter_previous_reading',
        'meter_current_reading',
        'units_consumed',
        'per_unit_rate',
        'per_head_share',
        'member_count',
        'due_date',
        'paid_by',
        'paid_at',
        'bill_image',
        'bill_status',
        'notes',
        'status',
        'added_by',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (FixedBill $bill) {
            if (empty($bill->bill_code)) {
                $bill->bill_code = self::generateUniqueBillCode((int) $bill->target_year, (int) $bill->target_month);
            }
        });
    }

    public static function generateUniqueBillCode(int $year, int $month): string
    {
        $monthPadded = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $prefix = "FB-{$year}-{$monthPadded}-";

        $existingCodes = self::where('bill_code', 'like', "{$prefix}%")->pluck('bill_code');

        $maxSequence = 0;
        foreach ($existingCodes as $code) {
            $segments = explode('-', $code);
            $sequence = (int) end($segments);
            if ($sequence > $maxSequence) {
                $maxSequence = $sequence;
            }
        }

        $nextNumber = $maxSequence + 1;
        $candidate = $prefix . str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);

        while (self::where('bill_code', $candidate)->exists()) {
            $nextNumber++;
            $candidate = $prefix . str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    protected function casts(): array
    {
        return [
            'template_id'            => 'integer',
            'monthly_pool_id'        => 'integer',
            'expense_id'             => 'integer',
            'expense_category_id'    => 'integer',
            'bill_type'              => 'integer',
            'payment_source'         => 'integer',
            'payment_mode'           => 'integer',
            'target_month'           => 'integer',
            'target_year'            => 'integer',
            'total_amount'           => 'decimal:2',
            'meter_previous_reading' => 'decimal:2',
            'meter_current_reading'  => 'decimal:2',
            'units_consumed'         => 'decimal:2',
            'per_unit_rate'          => 'decimal:2',
            'per_head_share'         => 'decimal:2',
            'member_count'           => 'integer',
            'due_date'               => 'date',
            'paid_by'                => 'integer',
            'paid_at'                => 'datetime',
            'bill_status'            => 'integer',
            'status'                 => 'integer',
            'added_by'               => 'integer',
            'updated_by'             => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(FixedBillTemplate::class, 'template_id');
    }

    public function monthlyPool(): BelongsTo
    {
        return $this->belongsTo(MonthlyPool::class, 'monthly_pool_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id');
    }

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(FixedBillShare::class, 'fixed_bill_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getMonthNameAttribute(): string
    {
        $months = config('constants.MONTHS', []);
        return $months[$this->target_month] ?? '-';
    }

    public function getBillTypeLabelAttribute(): string
    {
        return match ((int) $this->bill_type) {
            self::BILL_TYPE_FIXED    => 'Fixed Amount',
            self::BILL_TYPE_METERED  => 'Metered Electricity',
            self::BILL_TYPE_VARIABLE => 'Variable Amount',
            default                  => '-',
        };
    }

    public function getPaymentSourceLabelAttribute(): string
    {
        return match ((int) $this->payment_source) {
            self::PAYMENT_SOURCE_MONTHLY_POOL  => 'Monthly Pool',
            self::PAYMENT_SOURCE_PERSONAL      => 'Personal Out-of-Pocket',
            self::PAYMENT_SOURCE_DIRECT_SHARES => 'Direct Member Shares',
            default                            => '-',
        };
    }

    public function getPaymentModeLabelAttribute(): string
    {
        return match ((int) $this->payment_mode) {
            self::PAYMENT_MODE_CASH          => 'Cash',
            self::PAYMENT_MODE_UPI           => 'UPI',
            self::PAYMENT_MODE_CARD          => 'Card',
            self::PAYMENT_MODE_BANK_TRANSFER => 'Bank Transfer',
            default                          => '-',
        };
    }

    public function getBillStatusLabelAttribute(): string
    {
        return match ((int) $this->bill_status) {
            self::BILL_STATUS_DRAFT     => 'Draft',
            self::BILL_STATUS_SCHEDULED => 'Scheduled',
            self::BILL_STATUS_PARTIAL   => 'Partially Collected',
            self::BILL_STATUS_PAID      => 'Paid',
            default                     => '-',
        };
    }

    public function getBillImageUrlAttribute(): string
    {
        if (!$this->bill_image) {
            return '';
        }

        return app(\App\Services\CloudStorageService::class)->getFileUrl('uploads/fixed-bills', $this->bill_image);
    }

    public function getIsBillPdfAttribute(): bool
    {
        if (!$this->bill_image) {
            return false;
        }

        return strtolower(pathinfo($this->bill_image, PATHINFO_EXTENSION)) === 'pdf';
    }
}
