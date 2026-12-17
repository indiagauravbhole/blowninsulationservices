<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LedgerTransaction extends Model
{
    protected $fillable = [
        'employee_id',
        'contract_id',
        'transaction_date',
        'type',
        'category',
        'expense_type',
        'amount',
        'balance',
        'vendor_name',
        'bill_number',
        'bill_image',
        'reference_no',
        'description',
        'created_by',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'amount'           => 'decimal:2',
        'balance'          => 'decimal:2',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Model Events
    |--------------------------------------------------------------------------
    */

    protected static function booted()
    {
        static::creating(function (self $transaction) {
            if ($transaction->balance === null) {
                $transaction->balance = 0;
            }

            if (auth()->check() && empty($transaction->created_by)) {
                $transaction->created_by = auth()->id();
            }
        });

        static::saved(function (self $transaction) {
            $originalEmployeeId = $transaction->getOriginal('employee_id');

            if ($originalEmployeeId && (int) $originalEmployeeId !== (int) $transaction->employee_id) {
                self::recalculateBalancesForEmployee((int) $originalEmployeeId);
            }

            if ($transaction->employee_id) {
                self::recalculateBalancesForEmployee((int) $transaction->employee_id);
                $transaction->refresh();
            }
        });

        static::deleted(function (self $transaction) {
            if ($transaction->employee_id) {
                self::recalculateBalancesForEmployee((int) $transaction->employee_id);
            }
        });
    }

    /**
     * Recalculate running balances chronologically for a single employee.
     * Debit  = Money Given / Expense (increases balance owed/advanced)
     * Credit = Money Received / Settlement (decreases balance)
     */
    public static function recalculateBalancesForEmployee(int $employeeId): void
    {
        $running = 0.0;

        $transactions = self::query()
            ->where('employee_id', $employeeId)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        foreach ($transactions as $txn) {
            $amount = (float) $txn->amount;
            $running = $txn->type === 'debit'
                ? round($running + $amount, 2)
                : round($running - $amount, 2);

            if ((float) $txn->balance !== $running) {
                $txn->updateQuietly(['balance' => $running]);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    public function getFormattedAmountAttribute(): string
    {
        return '₹' . number_format($this->amount, 2);
    }

    public function getFormattedBalanceAttribute(): string
    {
        return '₹' . number_format($this->balance, 2);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    public function isDebit(): bool
    {
        return $this->type === 'debit';
    }

    public function isCredit(): bool
    {
        return $this->type === 'credit';
    }
}