<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The number one parcel was sent to M5AZN under. It is never given to another of the same account, whatever became of the parcel. */
class M5aznOrderNumber extends Model
{
    protected $table = 'm5azn_order_numbers';

    protected $fillable = ['account_id', 'number', 'order_id', 'provider_fulfillment_id'];

    protected $casts = ['account_id' => 'integer', 'number' => 'integer', 'order_id' => 'integer', 'provider_fulfillment_id' => 'integer'];
}
