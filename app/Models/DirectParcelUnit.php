<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** So many units of one line of an order, in one parcel of a direct carrier. */
class DirectParcelUnit extends Model
{
    protected $table = 'direct_parcel_units';

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'line_total' => 'float'];
}
