<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Penalty extends Model
{
    use HasFactory;

    public const PENALTY_STATUS_UNPAID = 1;
    public const PENALTY_STATUS_SETTLED = 2;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'penalties';

    protected $fillable = [
        'user_id',
        'chore_log_id',
        'reason',
        'amount',
        'fine_date',
        'penalty_status',
        'settled_at',
        'settled_by',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'user_id'        => 'integer',
            'chore_log_id'   => 'integer',
            'amount'         => 'decimal:2',
            'fine_date'      => 'date',
            'penalty_status' => 'integer',
            'settled_at'     => 'datetime',
            'settled_by'     => 'integer',
            'status'         => 'integer',
            'added_by'       => 'integer',
            'updated_by'     => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function choreLog(): BelongsTo
    {
        return $this->belongsTo(ChoreLog::class, 'chore_log_id');
    }

    public function settledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function commonFundEntry(): HasOne
    {
        return $this->hasOne(CommonFund::class, 'reference_penalty_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getPenaltyStatusLabelAttribute(): string
    {
        return match ((int) $this->penalty_status) {
            self::PENALTY_STATUS_UNPAID  => 'Unpaid',
            self::PENALTY_STATUS_SETTLED => 'Settled',
            default                      => '-',
        };
    }
}
