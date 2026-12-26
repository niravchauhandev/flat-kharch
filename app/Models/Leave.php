<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Leave extends Model
{
    use HasFactory;

    public const APPROVAL_APPROVED = 1;
    public const APPROVAL_PENDING = 2;
    public const APPROVAL_REJECTED = 3;

    public const STATUS_ACTIVE = 1;
    public const STATUS_CANCELLED = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'leaves';

    protected $fillable = [
        'user_id',
        'start_date',
        'end_date',
        'destination',
        'reason',
        'approval_status',
        'approved_by',
        'approved_at',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'user_id'         => 'integer',
            'start_date'      => 'date',
            'end_date'        => 'date',
            'approval_status' => 'integer',
            'approved_by'     => 'integer',
            'approved_at'     => 'datetime',
            'status'          => 'integer',
            'added_by'        => 'integer',
            'updated_by'      => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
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

    public function scopeNotDeleted($query)
    {
        return $query->where('status', '!=', self::STATUS_DELETED);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_ACTIVE)
            ->where('approval_status', self::APPROVAL_APPROVED);
    }

    public function scopeCoversDate($query, string $date)
    {
        return $query->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date);
    }

    public function getTotalDaysAttribute(): int
    {
        if (!$this->start_date || !$this->end_date) {
            return 0;
        }

        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }

    public function getApprovalStatusLabelAttribute(): string
    {
        return match ((int) $this->approval_status) {
            self::APPROVAL_APPROVED => 'Approved',
            self::APPROVAL_PENDING  => 'Pending',
            self::APPROVAL_REJECTED => 'Rejected',
            default                 => '-',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ((int) $this->status) {
            self::STATUS_ACTIVE    => 'Active',
            self::STATUS_CANCELLED => 'Cancelled',
            self::STATUS_DELETED   => 'Deleted',
            default                => '-',
        };
    }
}
