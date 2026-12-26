<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashAdvance extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED = 3;

    public const ADVANCE_STATUS_ISSUED = 1;
    public const ADVANCE_STATUS_PARTIALLY_SETTLED = 2;
    public const ADVANCE_STATUS_FULLY_SETTLED = 3;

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

    protected static function booted(): void
    {
        static::creating(function (CashAdvance $advance) {
            if (empty($advance->advance_code)) {
                $issuedDate = $advance->issued_date
                    ? Carbon::parse($advance->issued_date)
                    : Carbon::now();
                $advance->advance_code = self::generateUniqueAdvanceCode($issuedDate);
            }
        });
    }

    public static function generateUniqueAdvanceCode(?Carbon $issuedDate = null): string
    {
        $date = $issuedDate ?? Carbon::now();
        $prefix = 'ADV-' . $date->format('Y-m') . '-';

        $existingCodes = self::where('advance_code', 'like', "{$prefix}%")
            ->pluck('advance_code');

        $maxSequence = 0;
        foreach ($existingCodes as $advanceCode) {
            $segments = explode('-', $advanceCode);
            $sequence = (int) end($segments);
            if ($sequence > $maxSequence) {
                $maxSequence = $sequence;
            }
        }

        $nextNumber = $maxSequence + 1;
        $candidateCode = $prefix . str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);

        while (self::where('advance_code', $candidateCode)->exists()) {
            $nextNumber++;
            $candidateCode = $prefix . str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);
        }

        return $candidateCode;
    }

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
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function isIssued(): bool
    {
        return (int) $this->advance_status === self::ADVANCE_STATUS_ISSUED;
    }

    public function isPartiallySettled(): bool
    {
        return (int) $this->advance_status === self::ADVANCE_STATUS_PARTIALLY_SETTLED;
    }

    public function isSettled(): bool
    {
        return (int) $this->advance_status === self::ADVANCE_STATUS_FULLY_SETTLED;
    }

    public function getAdvanceStatusLabelAttribute(): string
    {
        return match ((int) $this->advance_status) {
            self::ADVANCE_STATUS_ISSUED            => 'Issued',
            self::ADVANCE_STATUS_PARTIALLY_SETTLED => 'Partially Settled',
            self::ADVANCE_STATUS_FULLY_SETTLED     => 'Fully Settled',
            default                                => '-',
        };
    }

    public function getRemainingToAccountAttribute(): float
    {
        $unaccountedAmount = (float) $this->advance_amount
            - (float) $this->settled_spend_amount
            - (float) $this->unspent_returned_amount;

        return max(0.00, round($unaccountedAmount, 2));
    }
}
