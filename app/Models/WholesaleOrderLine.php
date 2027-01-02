<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The rule a line of an order was sold by, as it was then. The prices are those of one unit, as the order keeps its money.
 *
 * @property int $order_details_id
 * @property int $order_id
 * @property int $group_id
 * @property string $group_name
 * @property string $rule
 * @property float $list_price before any discount
 * @property float $public_price what everybody else paid that moment
 * @property float $paid_price
 * @property bool $takes_coupons
 */
class WholesaleOrderLine extends Model
{
    protected $fillable = ['order_details_id', 'order_id', 'group_id', 'group_name', 'rule', 'price_id', 'from_quantity', 'percent', 'list_price', 'public_price', 'paid_price', 'takes_coupons'];

    protected $casts = [
        'order_details_id' => 'integer', 'order_id' => 'integer', 'group_id' => 'integer', 'price_id' => 'integer', 'from_quantity' => 'integer',
        'percent' => 'float', 'list_price' => 'float', 'public_price' => 'float', 'paid_price' => 'float', 'takes_coupons' => 'boolean',
    ];

    public function line(): BelongsTo
    {
        return $this->belongsTo(OrderDetail::class, 'order_details_id');
    }
}
