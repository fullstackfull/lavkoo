<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the paper. */
class ShopExpenseLine extends Model
{
    protected $table = 'shop_expense_lines';

    protected $guarded = ['id'];

    protected $casts = [
        'quantity' => 'decimal:6',
        'unit_price' => 'decimal:6',
        'net' => 'decimal:6',
        'expense_id' => 'integer',
    ];
}
