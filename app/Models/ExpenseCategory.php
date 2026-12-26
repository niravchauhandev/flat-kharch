<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategory extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    public const CATEGORY_TYPE_VARIABLE = 1;
    public const CATEGORY_TYPE_FIXED = 2;

    protected $table = 'expense_categories';

    protected $fillable = [
        'name',
        'icon',
        'color_code',
        'category_type',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'category_type' => 'integer',
            'status'        => 'integer',
            'added_by'      => 'integer',
            'updated_by'    => 'integer',
        ];
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'category_id');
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

    public function getCategoryTypeLabelAttribute(): string
    {
        return match ((int) $this->category_type) {
            self::CATEGORY_TYPE_VARIABLE => 'Variable / Perishable',
            self::CATEGORY_TYPE_FIXED    => 'Fixed / Overhead',
            default                      => '-',
        };
    }
}
