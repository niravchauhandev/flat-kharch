<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashAdvance extends Model
{
    use HasFactory;

    protected $table = 'cash_advances';

    protected $fillable = [
        'advance_code',
        'user_id',
        'monthly_pool_id',
        'advance_amount',
        'purpose',
        'issued_date',
        'settled_spend_amount',
        'unspent_returned_amount',
        'reimbursement_due',
        'settled_date',
        'advance_status',
        'approved_by',
        'notes',
        'status',
        'added_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'user_id'                 => 'integer',
            'monthly_pool_id'         => 'integer',
            'advance_amount'          => 'decimal:2',
            'issued_date'             => 'date',
            'settled_spend_amount'    => 'decimal:2',
            'unspent_returned_amount' => 'decimal:2',
            'reimbursement_due'       => 'decimal:2',
            'settled_date'            => 'date',
            'advance_status'          => 'integer',
            'approved_by'             => 'integer',
            'status'                  => 'integer',
            'added_by'                => 'integer',
            'updated_by'              => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function monthlyPool(): BelongsTo
    {
        return $this->belongsTo(MonthlyPool::class, 'monthly_pool_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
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
        return $query->where('status', 1);
    }

    public function isIssued(): bool
    {
        return (int) $this->advance_status === 1;
    }

    public function isPartiallySettled(): bool
    {
        return (int) $this->advance_status === 2;
    }

    public function isSettled(): bool
    {
        return (int) $this->advance_status === 3;
    }

    public function getAdvanceStatusLabelAttribute(): string
    {
        return match ((int) $this->advance_status) {
            1       => 'Issued',
            2       => 'Partially Settled',
            3       => 'Fully Settled',
            default => '-',
        };
    }

    public function getRemainingToAccountAttribute(): float
    {
        $unaccounted = (float) $this->advance_amount
            - (float) $this->settled_spend_amount
            - (float) $this->unspent_returned_amount;

        return max(0.00, round($unaccounted, 2));
    }
}
