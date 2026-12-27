<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FcmToken extends Model
{
    use HasFactory;

    public const DEVICE_WEB = 1;
    public const DEVICE_ANDROID = 2;
    public const DEVICE_IOS = 3;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'fcm_tokens';

    protected $fillable = [
        'user_id',
        'token',
        'token_hash',
        'device_type',
        'device_name',
        'last_used_at',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'user_id'      => 'integer',
            'device_type'  => 'integer',
            'last_used_at' => 'datetime',
            'status'       => 'integer',
            'added_by'     => 'integer',
            'updated_by'   => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getDeviceTypeLabelAttribute(): string
    {
        return match ((int) $this->device_type) {
            self::DEVICE_WEB     => 'Web / Desktop',
            self::DEVICE_ANDROID => 'Android',
            self::DEVICE_IOS     => 'iOS',
            default              => '-',
        };
    }
}
