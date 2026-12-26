<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomRule extends Model
{
    use HasFactory;

    public const APPROVAL_PENDING = 1;
    public const APPROVAL_ACCEPTED = 2;
    public const APPROVAL_REJECTED = 3;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'room_rules';

    protected $fillable = [
        'title',
        'description',
        'display_order',
        'approval_status',
        'suggested_by',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'display_order'   => 'integer',
            'approval_status' => 'integer',
            'suggested_by'    => 'integer',
            'reviewed_by'     => 'integer',
            'reviewed_at'     => 'datetime',
            'status'          => 'integer',
            'added_by'        => 'integer',
            'updated_by'      => 'integer',
        ];
    }

    public function suggestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'suggested_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeAccepted($query)
    {
        return $query->where('approval_status', self::APPROVAL_ACCEPTED);
    }

    public function scopePending($query)
    {
        return $query->where('approval_status', self::APPROVAL_PENDING);
    }

    public function scopeRejected($query)
    {
        return $query->where('approval_status', self::APPROVAL_REJECTED);
    }

    public function getApprovalStatusLabelAttribute(): string
    {
        return match ((int) $this->approval_status) {
            self::APPROVAL_PENDING  => 'Pending',
            self::APPROVAL_ACCEPTED => 'Accepted',
            self::APPROVAL_REJECTED => 'Rejected',
            default                 => '-',
        };
    }
}
