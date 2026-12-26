<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What one refund took back of one share of a discount.
 *
 * @property int $id
 * @property int $refund_request_id
 * @property int $order_discount_share_id
 * @property int $order_id
 * @property int $order_details_id
 * @property float $platform_amount
 * @property float $shop_amount
 */
class OrderDiscountReturn extends Model
{
    protected $fillable = ['refund_request_id', 'order_discount_share_id', 'order_id', 'order_details_id', 'platform_amount', 'shop_amount'];

    protected $casts = ['platform_amount' => 'float', 'shop_amount' => 'float'];
}
