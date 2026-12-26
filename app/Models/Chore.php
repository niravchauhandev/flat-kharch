<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Chore extends Model
{
    use HasFactory;

    public const FREQUENCY_DAILY = 1;
    public const FREQUENCY_WEEKLY = 2;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'chores';

    protected $fillable = [
        'chore_name',
        'icon',
        'frequency',
        'default_fine_amount',
        'order_seq',
        'description',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'frequency'           => 'integer',
            'default_fine_amount' => 'decimal:2',
            'order_seq'           => 'integer',
            'status'              => 'integer',
            'added_by'            => 'integer',
            'updated_by'          => 'integer',
        ];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ChoreLog::class, 'chore_id');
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

    public function getFrequencyLabelAttribute(): string
    {
        return match ((int) $this->frequency) {
            self::FREQUENCY_DAILY  => 'Daily',
            self::FREQUENCY_WEEKLY => 'Weekly',
            default                => '-',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ((int) $this->status) {
            self::STATUS_ACTIVE   => 'Active',
            self::STATUS_INACTIVE => 'Inactive',
            self::STATUS_DELETED  => 'Deleted',
            default               => '-',
        };
    }
}
