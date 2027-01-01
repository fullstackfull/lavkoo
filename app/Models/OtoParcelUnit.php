<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How many of one line of an order are in one parcel. */
class OtoParcelUnit extends Model
{
    protected $table = 'oto_parcel_units';

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'line_total' => 'float'];
}
