<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Units of one line of an order that lie in one parcel. */
class OrderFulfillmentLine extends Model
{
    protected $fillable = ['order_fulfillment_id', 'order_detail_id', 'units'];

    protected $casts = ['order_fulfillment_id' => 'integer', 'order_detail_id' => 'integer', 'units' => 'integer'];
}
