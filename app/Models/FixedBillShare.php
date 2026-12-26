<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FixedBillShare extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    public const PAYMENT_STATUS_PAID = 1;
    public const PAYMENT_STATUS_PENDING = 2;
    public const PAYMENT_STATUS_PARTIAL = 3;
    public const PAYMENT_STATUS_COVERED_BY_POOL = 4;

    public const PAYMENT_MODE_CASH = 1;
    public const PAYMENT_MODE_UPI = 2;
    public const PAYMENT_MODE_CARD = 3;
    public const PAYMENT_MODE_BANK_TRANSFER = 4;

    protected $table = 'fixed_bill_shares';

    protected $fillable = [
        'fixed_bill_id',
        'user_id',
        'expected_amount',
        'paid_amount',
        'payment_status',
        'payment_mode',
        'transaction_reference',
        'payment_date',
        'notes',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'fixed_bill_id'   => 'integer',
            'user_id'         => 'integer',
            'expected_amount' => 'decimal:2',
            'paid_amount'     => 'decimal:2',
            'payment_status'  => 'integer',
            'payment_mode'    => 'integer',
            'payment_date'    => 'date',
            'status'          => 'integer',
            'added_by'        => 'integer',
            'updated_by'      => 'integer',
        ];
    }

    public function fixedBill(): BelongsTo
    {
        return $this->belongsTo(FixedBill::class, 'fixed_bill_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getPaymentStatusLabelAttribute(): string
    {
        return match ((int) $this->payment_status) {
            self::PAYMENT_STATUS_PAID            => 'Paid',
            self::PAYMENT_STATUS_PENDING         => 'Pending',
            self::PAYMENT_STATUS_PARTIAL         => 'Partial',
            self::PAYMENT_STATUS_COVERED_BY_POOL => 'Covered by Pool',
            default                              => '-',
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
}
