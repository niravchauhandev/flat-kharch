<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppNotification extends Model
{
    use HasFactory;

    public const TYPE_TIFFIN_MENU_REMINDER = 1;
    public const TYPE_KATHOL_SOAK_REMINDER = 2;
    public const TYPE_URGENT_SOAK_REMINDER = 3;
    public const TYPE_GENERAL = 4;
    public const TYPE_CHORE_REMINDER = 5;
    public const TYPE_CHORE_FINE = 6;
    public const TYPE_DUTY_SWAP = 7;
    public const TYPE_LEAVE_UPDATE = 8;
    public const TYPE_GROCERY_LOW_STOCK = 9;
    public const TYPE_ROOM_RULE = 10;
    public const TYPE_EXPENSE_ADDED = 11;

    public const READ_STATUS_UNREAD = 1;
    public const READ_STATUS_READ = 2;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'app_notifications';

    protected $fillable = [
        'user_id',
        'notification_type',
        'title',
        'message',
        'action_url',
        'reference_date',
        'reference_id',
        'read_status',
        'read_at',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'user_id'           => 'integer',
            'notification_type' => 'integer',
            'reference_date'    => 'date',
            'reference_id'      => 'integer',
            'read_status'       => 'integer',
            'read_at'           => 'datetime',
            'status'            => 'integer',
            'added_by'          => 'integer',
            'updated_by'        => 'integer',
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

    public function scopeUnread($query)
    {
        return $query->where('read_status', self::READ_STATUS_UNREAD);
    }

    public function getNotificationTypeLabelAttribute(): string
    {
        return match ((int) $this->notification_type) {
            self::TYPE_TIFFIN_MENU_REMINDER => 'Tiffin Menu',
            self::TYPE_KATHOL_SOAK_REMINDER => 'Kathol Soak',
            self::TYPE_URGENT_SOAK_REMINDER => 'Urgent Soak',
            self::TYPE_GENERAL              => 'General',
            self::TYPE_CHORE_REMINDER       => 'Chore Reminder',
            self::TYPE_CHORE_FINE           => 'Chore Fine',
            self::TYPE_DUTY_SWAP            => 'Duty Swap',
            self::TYPE_LEAVE_UPDATE         => 'Away / Leave',
            self::TYPE_GROCERY_LOW_STOCK    => 'Low Stock',
            self::TYPE_ROOM_RULE            => 'Room Rule',
            self::TYPE_EXPENSE_ADDED        => 'Expense Added',
            default                         => '-',
        };
    }
}
