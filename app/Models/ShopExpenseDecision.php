<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one person decided about one state of an expense, sealed with the amount, the payee, the company and the division they saw. */
class ShopExpenseDecision extends Model
{
    protected $table = 'shop_expense_decisions';

    protected $guarded = ['id'];

    protected $casts = [
        'expense_id' => 'integer',
        'version' => 'integer',
        'admin_id' => 'integer',
        'role_id' => 'integer',
    ];
}
