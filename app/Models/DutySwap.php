<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DutySwap extends Model
{
    use HasFactory;

    public const SWAP_STATUS_OPEN = 1;
    public const SWAP_STATUS_ACCEPTED = 2;
    public const SWAP_STATUS_REJECTED = 3;
    public const SWAP_STATUS_CANCELLED = 4;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'duty_swaps';

    protected $fillable = [
        'chore_log_id',
        'requested_by',
        'target_user_id',
        'accepted_by',
        'swap_status',
        'reason',
        'responded_at',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'chore_log_id'   => 'integer',
            'requested_by'   => 'integer',
            'target_user_id' => 'integer',
            'accepted_by'    => 'integer',
            'swap_status'    => 'integer',
            'responded_at'   => 'datetime',
            'status'         => 'integer',
            'added_by'       => 'integer',
            'updated_by'     => 'integer',
        ];
    }

    public function choreLog(): BelongsTo
    {
        return $this->belongsTo(ChoreLog::class, 'chore_log_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function accepter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getSwapStatusLabelAttribute(): string
    {
        return match ((int) $this->swap_status) {
            self::SWAP_STATUS_OPEN      => 'Open',
            self::SWAP_STATUS_ACCEPTED  => 'Accepted',
            self::SWAP_STATUS_REJECTED  => 'Rejected',
            self::SWAP_STATUS_CANCELLED => 'Cancelled',
            default                     => '-',
        };
    }
}
