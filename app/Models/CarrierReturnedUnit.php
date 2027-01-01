<?php

namespace App\Models;

use App\Enums\Fulfillment\ConditionOfReturnedGoods;
use Illuminate\Database\Eloquent\Model;

/** Units that came back, in the condition somebody saw them in. */
class CarrierReturnedUnit extends Model
{
    protected $table = 'carrier_returned_units';

    protected $guarded = [];

    protected $casts = ['quantity' => 'integer', 'condition' => ConditionOfReturnedGoods::class, 'seen_at' => 'datetime'];
}
