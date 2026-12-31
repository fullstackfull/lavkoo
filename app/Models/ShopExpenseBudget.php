<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What may be spent on one category in a month (2027-07) or a year (2027), in the currency of the company. */
class ShopExpenseBudget extends Model
{
    protected $table = 'shop_expense_budgets';

    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'decimal:6',
        'created_by' => 'integer',
    ];
}
