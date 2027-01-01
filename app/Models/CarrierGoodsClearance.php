<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A kind of goods a shipping company has said it takes, for one of its services and roads, with what proves it. */
class CarrierGoodsClearance extends Model
{
    protected $table = 'carrier_goods_clearances';

    protected $guarded = ['id'];

    protected $casts = ['valid_until' => 'date', 'cleared_by' => 'integer'];
}
