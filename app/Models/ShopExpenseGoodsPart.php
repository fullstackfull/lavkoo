<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one line of a purchase order would bear of an expense, by the answer of the owner. It changes no price and no cost of a product. */
class ShopExpenseGoodsPart extends Model
{
    protected $table = 'shop_expense_goods_parts';

    protected $guarded = ['id'];

    protected $casts = [
        'expense_id' => 'integer',
        'choice_id' => 'integer',
        'purchase_order_id' => 'integer',
        'purchase_order_item_id' => 'integer',
        'product_id' => 'integer',
        'quantity' => 'integer',
        'weight' => 'decimal:6',
        'cost' => 'decimal:6',
    ];
}
