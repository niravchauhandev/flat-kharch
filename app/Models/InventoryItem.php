<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryItem extends Model
{
    use HasFactory;

    public const STOCK_AVAILABLE = 1;
    public const STOCK_RUNNING_LOW = 2;
    public const STOCK_OUT_OF_STOCK = 3;

    public const PRIORITY_NORMAL = 1;
    public const PRIORITY_URGENT = 2;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    protected $table = 'inventory_items';

    protected $fillable = [
        'item_name',
        'category_id',
        'stock_status',
        'priority',
        'suggested_quantity',
        'estimated_cost',
        'last_bought_at',
        'last_bought_by',
        'last_expense_id',
        'notes',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'category_id'     => 'integer',
            'stock_status'    => 'integer',
            'priority'        => 'integer',
            'estimated_cost'  => 'decimal:2',
            'last_bought_at'  => 'date',
            'last_bought_by'  => 'integer',
            'last_expense_id' => 'integer',
            'status'          => 'integer',
            'added_by'        => 'integer',
            'updated_by'      => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function lastBoughtBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_bought_by');
    }

    public function lastExpense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'last_expense_id');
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

    public function scopeShoppingList($query)
    {
        return $query->whereIn('stock_status', [
            self::STOCK_RUNNING_LOW,
            self::STOCK_OUT_OF_STOCK,
        ]);
    }

    public function getStockStatusLabelAttribute(): string
    {
        return match ((int) $this->stock_status) {
            self::STOCK_AVAILABLE    => 'Available',
            self::STOCK_RUNNING_LOW  => 'Running Low',
            self::STOCK_OUT_OF_STOCK => 'Out of Stock',
            default                  => '-',
        };
    }

    public function getPriorityLabelAttribute(): string
    {
        return match ((int) $this->priority) {
            self::PRIORITY_NORMAL => 'Normal',
            self::PRIORITY_URGENT => 'Urgent',
            default               => '-',
        };
    }
}
