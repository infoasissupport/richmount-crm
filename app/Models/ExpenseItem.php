<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a supplier invoice booked as an expense.
 * gross = quantity × rate, vat_amount = gross × the expense's VAT rate, amount = gross + vat_amount.
 */
class ExpenseItem extends Model
{
    protected $fillable = [
        'expense_id',
        'description',
        'quantity',
        'rate',
        'gross',
        'vat_amount',
        'amount',
        'sort_order',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'rate' => 'decimal:2',
        'gross' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
