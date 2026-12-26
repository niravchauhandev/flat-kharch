<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TiffinOrder extends Model
{
    use HasFactory;

    public const ORDER_STATUS_NEEDED = 1;
    public const ORDER_STATUS_SKIP = 2;

    public const OVERRIDE_NORMAL = 1;
    public const OVERRIDE_ADMIN = 2;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'tiffin_orders';

    protected $fillable = [
        'tiffin_plan_id',
        'user_id',
        'order_status',
        'override_flag',
        'notes',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'tiffin_plan_id' => 'integer',
            'user_id'        => 'integer',
            'order_status'   => 'integer',
            'override_flag'  => 'integer',
            'status'         => 'integer',
            'added_by'       => 'integer',
            'updated_by'     => 'integer',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(TiffinPlan::class, 'tiffin_plan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getOrderStatusLabelAttribute(): string
    {
        return match ((int) $this->order_status) {
            self::ORDER_STATUS_NEEDED => 'Tiffin Needed',
            self::ORDER_STATUS_SKIP   => 'Skip',
            default                   => '-',
        };
    }

    public function getOverrideLabelAttribute(): string
    {
        return match ((int) $this->override_flag) {
            self::OVERRIDE_NORMAL => 'Normal',
            self::OVERRIDE_ADMIN  => 'Admin Override',
            default               => '-',
        };
    }
}
