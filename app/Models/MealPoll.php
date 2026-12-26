<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealPoll extends Model
{
    use HasFactory;

    public const MEAL_TYPE_LUNCH = 1;
    public const MEAL_TYPE_DINNER = 2;

    public const MEAL_STATUS_EATING = 1;
    public const MEAL_STATUS_OUT = 2;
    public const MEAL_STATUS_FASTING = 3;

    public const LOCK_STATUS_OPEN = 1;
    public const LOCK_STATUS_LOCKED = 2;

    public const OVERRIDE_NORMAL = 1;
    public const OVERRIDE_ADMIN = 2;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'meal_polls';

    protected $fillable = [
        'user_id',
        'poll_date',
        'meal_type',
        'meal_status',
        'lock_status',
        'locked_at',
        'locked_by',
        'override_flag',
        'notes',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'user_id'       => 'integer',
            'poll_date'     => 'date',
            'meal_type'     => 'integer',
            'meal_status'   => 'integer',
            'lock_status'   => 'integer',
            'locked_at'     => 'datetime',
            'locked_by'     => 'integer',
            'override_flag' => 'integer',
            'status'        => 'integer',
            'added_by'      => 'integer',
            'updated_by'    => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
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

    public function scopeForDate($query, string $date)
    {
        return $query->whereDate('poll_date', $date);
    }

    public function scopeForMealType($query, int $mealType)
    {
        return $query->where('meal_type', $mealType);
    }

    public function getMealTypeLabelAttribute(): string
    {
        return match ((int) $this->meal_type) {
            self::MEAL_TYPE_LUNCH  => 'Lunch',
            self::MEAL_TYPE_DINNER => 'Dinner',
            default                => '-',
        };
    }

    public function getMealStatusLabelAttribute(): string
    {
        return match ((int) $this->meal_status) {
            self::MEAL_STATUS_EATING  => 'Eating',
            self::MEAL_STATUS_OUT     => 'Out / Skipping',
            self::MEAL_STATUS_FASTING => 'Fasting',
            default                   => '-',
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

    public function getOverrideLabelAttribute(): string
    {
        return match ((int) $this->override_flag) {
            self::OVERRIDE_NORMAL => 'Normal',
            self::OVERRIDE_ADMIN  => 'Admin Override',
            default               => '-',
        };
    }
}
