<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing of a sending: how many were sent, and how many a person counted when it arrived. */
class CarrierGoodsSentLine extends Model
{
    protected $table = 'carrier_goods_sent_lines';

    protected $guarded = [];

    protected $casts = [
        'carrier_goods_sent_id' => 'integer',
        'product_id' => 'integer',
        'units' => 'integer',
        'units_arrived' => 'integer',
        'units_unfit' => 'integer',
        'expiry_date' => 'date',
    ];
}
