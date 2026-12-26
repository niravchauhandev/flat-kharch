<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TiffinPlan extends Model
{
    use HasFactory;

    public const NEEDS_SOAKING_NO = 1;
    public const NEEDS_SOAKING_YES = 2;

    public const SOAK_STATUS_NOT_REQUIRED = 1;
    public const SOAK_STATUS_PENDING = 2;
    public const SOAK_STATUS_SOAKED = 3;

    public const LOCK_STATUS_OPEN = 1;
    public const LOCK_STATUS_LOCKED = 2;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'tiffin_plans';

    protected $fillable = [
        'plan_date',
        'menu_name',
        'ready_by_time',
        'needs_soaking',
        'soak_item_name',
        'soak_assigned_user_id',
        'soak_status',
        'soaked_by',
        'soaked_at',
        'lock_status',
        'locked_at',
        'locked_by',
        'notes',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'plan_date'             => 'date',
            'needs_soaking'         => 'integer',
            'soak_assigned_user_id' => 'integer',
            'soak_status'           => 'integer',
            'soaked_by'             => 'integer',
            'soaked_at'             => 'datetime',
            'lock_status'           => 'integer',
            'locked_at'             => 'datetime',
            'locked_by'             => 'integer',
            'status'                => 'integer',
            'added_by'              => 'integer',
            'updated_by'            => 'integer',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(TiffinOrder::class, 'tiffin_plan_id');
    }

    public function soakAssignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'soak_assigned_user_id');
    }

    public function soakedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'soaked_by');
    }

    public function lockedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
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

    public function getNeedsSoakingLabelAttribute(): string
    {
        return match ((int) $this->needs_soaking) {
            self::NEEDS_SOAKING_NO  => 'No',
            self::NEEDS_SOAKING_YES => 'Yes',
            default                 => '-',
        };
    }

    public function getSoakStatusLabelAttribute(): string
    {
        return match ((int) $this->soak_status) {
            self::SOAK_STATUS_NOT_REQUIRED => 'Not Required',
            self::SOAK_STATUS_PENDING      => 'Pending',
            self::SOAK_STATUS_SOAKED       => 'Soaked',
            default                        => '-',
        };
    }

    public function getLockStatusLabelAttribute(): string
    {
        return match ((int) $this->lock_status) {
            self::LOCK_STATUS_OPEN   => 'Open',
            self::LOCK_STATUS_LOCKED => 'Locked',
            default                  => '-',
        };
    }
}
