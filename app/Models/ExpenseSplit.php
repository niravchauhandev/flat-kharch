<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseSplit extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    public const SETTLEMENT_STATUS_PENDING = 1;
    public const SETTLEMENT_STATUS_SETTLED = 2;

    protected $table = 'expense_splits';

    protected $fillable = [
        'expense_id',
        'user_id',
        'share_amount',
        'settlement_status',
        'settled_at',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'expense_id'        => 'integer',
            'user_id'           => 'integer',
            'share_amount'      => 'decimal:2',
            'settlement_status' => 'integer',
            'settled_at'        => 'datetime',
            'status'            => 'integer',
            'added_by'          => 'integer',
            'updated_by'        => 'integer',
        ];
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getSettlementStatusLabelAttribute(): string
    {
        return match ((int) $this->settlement_status) {
            self::SETTLEMENT_STATUS_PENDING => 'Pending',
            self::SETTLEMENT_STATUS_SETTLED => 'Settled',
            default                         => '-',
        };
    }
}
