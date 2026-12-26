<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Expense extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    public const PAYMENT_SOURCE_MONTHLY_POOL = 1;
    public const PAYMENT_SOURCE_PERSONAL = 2;
    public const PAYMENT_SOURCE_CASH_ADVANCE = 3;

    public const PAYMENT_MODE_CASH = 1;
    public const PAYMENT_MODE_UPI = 2;
    public const PAYMENT_MODE_CARD = 3;
    public const PAYMENT_MODE_BANK_TRANSFER = 4;

    public const SPLIT_TYPE_EQUAL = 1;
    public const SPLIT_TYPE_SELECTIVE_EQUAL = 2;
    public const SPLIT_TYPE_CUSTOM_AMOUNT = 3;

    protected $table = 'expenses';

    protected $fillable = [
        'expense_code',
        'title',
        'category_id',
        'monthly_pool_id',
        'cash_advance_id',
        'total_amount',
        'paid_by',
        'expense_date',
        'payment_source',
        'payment_mode',
        'split_type',
        'bill_image',
        'notes',
        'status',
        'added_by',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (Expense $expense) {
            if (empty($expense->expense_code)) {
                $expenseDate = $expense->expense_date
                    ? Carbon::parse($expense->expense_date)
                    : Carbon::now();
                $expense->expense_code = self::generateUniqueExpenseCode($expenseDate);
            }
        });
    }

    public static function generateUniqueExpenseCode(?Carbon $expenseDate = null): string
    {
        $date = $expenseDate ?? Carbon::now();
        $prefix = 'EXP-' . $date->format('Y-m') . '-';

        $existingCodes = self::where('expense_code', 'like', "{$prefix}%")
            ->pluck('expense_code');

        $maxSequence = 0;
        foreach ($existingCodes as $expenseCode) {
            $segments = explode('-', $expenseCode);
            $sequence = (int) end($segments);
            if ($sequence > $maxSequence) {
                $maxSequence = $sequence;
            }
        }

        $nextNumber = $maxSequence + 1;
        $candidateCode = $prefix . str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);

        while (self::where('expense_code', $candidateCode)->exists()) {
            $nextNumber++;
            $candidateCode = $prefix . str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);
        }

        return $candidateCode;
    }

    protected function casts(): array
    {
        return [
            'category_id'     => 'integer',
            'monthly_pool_id' => 'integer',
            'cash_advance_id' => 'integer',
            'total_amount'    => 'decimal:2',
            'paid_by'         => 'integer',
            'expense_date'    => 'date',
            'payment_source'  => 'integer',
            'payment_mode'    => 'integer',
            'split_type'      => 'integer',
            'status'          => 'integer',
            'added_by'        => 'integer',
            'updated_by'      => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function monthlyPool(): BelongsTo
    {
        return $this->belongsTo(MonthlyPool::class, 'monthly_pool_id');
    }

    public function cashAdvance(): BelongsTo
    {
        return $this->belongsTo(CashAdvance::class, 'cash_advance_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function splits(): HasMany
    {
        return $this->hasMany(ExpenseSplit::class, 'expense_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getPaymentSourceLabelAttribute(): string
    {
        return match ((int) $this->payment_source) {
            self::PAYMENT_SOURCE_MONTHLY_POOL => 'Monthly Pool',
            self::PAYMENT_SOURCE_PERSONAL     => 'Personal Out-of-Pocket',
            self::PAYMENT_SOURCE_CASH_ADVANCE => 'Cash Advance',
            default                           => '-',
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

    public function getSplitTypeLabelAttribute(): string
    {
        return match ((int) $this->split_type) {
            self::SPLIT_TYPE_EQUAL           => 'Equal Split',
            self::SPLIT_TYPE_SELECTIVE_EQUAL => 'Selective Equal',
            self::SPLIT_TYPE_CUSTOM_AMOUNT   => 'Custom Amount',
            default                          => '-',
        };
    }

    public function getBillImageUrlAttribute(): string
    {
        if (!$this->bill_image) {
            return '';
        }

        return app(\App\Services\CloudStorageService::class)->getFileUrl('uploads/bills', $this->bill_image);
    }

    public function getIsBillPdfAttribute(): bool
    {
        if (!$this->bill_image) {
            return false;
        }

        return strtolower(pathinfo($this->bill_image, PATHINFO_EXTENSION)) === 'pdf';
    }
}
