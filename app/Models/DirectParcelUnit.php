<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How many units of one line of an order lie in one parcel, and by which SKU its company knows them. */
class DirectParcelUnit extends Model
{
    protected $table = 'direct_parcel_units';

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'line_total' => 'float'];
}
