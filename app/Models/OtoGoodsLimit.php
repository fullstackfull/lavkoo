<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Whether a carrier takes such goods, as the owner confirmed it with the carrier. Where nothing is written the carrier is not offered. */
class OtoGoodsLimit extends Model
{
    protected $table = 'oto_goods_limits';

    protected $guarded = ['id'];

    protected $casts = ['is_taken' => 'boolean'];
}
