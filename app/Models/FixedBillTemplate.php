<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedBillTemplate extends Model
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

    protected $table = 'fixed_bill_templates';

    protected $fillable = [
        'bill_name',
        'bill_type',
        'default_payment_source',
        'expense_category_id',
        'default_amount',
        'default_per_unit_rate',
        'due_day',
        'icon',
        'notes',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'bill_type'              => 'integer',
            'default_payment_source' => 'integer',
            'expense_category_id'    => 'integer',
            'default_amount'         => 'decimal:2',
            'default_per_unit_rate'  => 'decimal:2',
            'due_day'                => 'integer',
            'status'                 => 'integer',
            'added_by'               => 'integer',
            'updated_by'             => 'integer',
        ];
    }

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(FixedBill::class, 'template_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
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

    public function getDefaultPaymentSourceLabelAttribute(): string
    {
        return match ((int) $this->default_payment_source) {
            self::PAYMENT_SOURCE_MONTHLY_POOL  => 'Monthly Pool',
            self::PAYMENT_SOURCE_PERSONAL      => 'Personal Out-of-Pocket',
            self::PAYMENT_SOURCE_DIRECT_SHARES => 'Direct Member Shares',
            default                            => '-',
        };
    }
}
