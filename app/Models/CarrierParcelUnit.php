<?php

namespace App\Models;

use App\Models\Concerns\StaysAsItWasBooked;
use Illuminate\Database\Eloquent\Model;

/** How many of one line of an order are in one parcel. */
class CarrierParcelUnit extends Model
{
    use StaysAsItWasBooked;

    protected $table = 'carrier_parcel_units';

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'line_total' => 'float'];
}
