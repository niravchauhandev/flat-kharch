<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'karma_points',
        'avatar',
        'is_active',
        'status',
        'added_by',
        'updated_by',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => 'integer',
            'karma_points' => 'integer',
            'is_active' => 'integer',
            'status' => 'integer',
            'added_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(self::class, 'added_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(self::class, 'updated_by');
    }

    public function isAdmin(): bool
    {
        return (int) $this->role === 1;
    }

    public function isMember(): bool
    {
        return (int) $this->role === 2;
    }

    public function isActive(): bool
    {
        return (int) $this->is_active === 1 && (int) $this->status === 1;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1)->where('status', 1);
    }

    public function scopeNotDeleted($query)
    {
        return $query->where('status', '!=', 3);
    }

    public function getAvatarUrlAttribute(): string
    {
        return get_user_avatar($this->avatar, $this->name);
    }
}
