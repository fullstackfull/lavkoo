<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Who has to approve an expense, from which amount on. Every rule that fits is asked. */
class ShopExpenseRule extends Model
{
    protected $table = 'shop_expense_rules';

    protected $guarded = ['id'];

    protected $casts = [
        'from_amount' => 'decimal:6',
        'role_id' => 'integer',
        'approvers' => 'integer',
        'is_active' => 'boolean',
    ];
}
