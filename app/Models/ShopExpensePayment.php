<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money that has left the company for an expense, or gone back to the employee who had paid it. It is a record of a payment and never makes one. */
class ShopExpensePayment extends Model
{
    protected $table = 'shop_expense_payments';

    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'decimal:6',
        'expense_id' => 'integer',
        'paid_on' => 'date',
    ];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ShopExpense::class, 'expense_id');
    }
}
