<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommonFund extends Model
{
    use HasFactory;

    public const TYPE_PENALTY_INFLOW = 1;
    public const TYPE_PARTY_SPEND = 2;
    public const TYPE_DEEP_CLEANING = 3;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'common_funds';

    protected $fillable = [
        'transaction_type',
        'amount',
        'reference_penalty_id',
        'transaction_date',
        'notes',
        'logged_by',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'transaction_type'     => 'integer',
            'amount'               => 'decimal:2',
            'reference_penalty_id' => 'integer',
            'transaction_date'     => 'date',
            'logged_by'            => 'integer',
            'status'               => 'integer',
            'added_by'             => 'integer',
            'updated_by'           => 'integer',
        ];
    }

    public function penalty(): BelongsTo
    {
        return $this->belongsTo(Penalty::class, 'reference_penalty_id');
    }

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getTransactionTypeLabelAttribute(): string
    {
        return match ((int) $this->transaction_type) {
            self::TYPE_PENALTY_INFLOW => 'Penalty Inflow',
            self::TYPE_PARTY_SPEND    => 'Party Spend',
            self::TYPE_DEEP_CLEANING  => 'Deep Cleaning',
            default                   => '-',
        };
    }
}
