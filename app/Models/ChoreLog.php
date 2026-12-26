<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ChoreLog extends Model
{
    use HasFactory;

    public const DUTY_STATUS_PENDING = 1;
    public const DUTY_STATUS_DONE = 2;
    public const DUTY_STATUS_SWAPPED = 3;
    public const DUTY_STATUS_FINED = 4;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'chore_logs';

    protected $fillable = [
        'chore_id',
        'assigned_user_id',
        'duty_date',
        'duty_status',
        'proof_image',
        'completed_at',
        'swapped_with_user_id',
        'karma_awarded',
        'notes',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'chore_id'             => 'integer',
            'assigned_user_id'     => 'integer',
            'duty_date'            => 'date',
            'duty_status'          => 'integer',
            'completed_at'         => 'datetime',
            'swapped_with_user_id' => 'integer',
            'karma_awarded'        => 'integer',
            'status'               => 'integer',
            'added_by'             => 'integer',
            'updated_by'           => 'integer',
        ];
    }

    public function chore(): BelongsTo
    {
        return $this->belongsTo(Chore::class, 'chore_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function swappedWithUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'swapped_with_user_id');
    }

    public function swaps(): HasMany
    {
        return $this->hasMany(DutySwap::class, 'chore_log_id');
    }

    public function penalty(): HasOne
    {
        return $this->hasOne(Penalty::class, 'chore_log_id')->where('status', Penalty::STATUS_ACTIVE);
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getDutyStatusLabelAttribute(): string
    {
        return match ((int) $this->duty_status) {
            self::DUTY_STATUS_PENDING => 'Pending',
            self::DUTY_STATUS_DONE    => 'Done',
            self::DUTY_STATUS_SWAPPED => 'Swapped',
            self::DUTY_STATUS_FINED   => 'Fined',
            default                   => '-',
        };
    }

    public function getProofImageUrlAttribute(): ?string
    {
        if (!$this->proof_image) {
            return null;
        }

        return app(\App\Services\CloudStorageService::class)->getFileUrl('uploads/chores', $this->proof_image);
    }
}
