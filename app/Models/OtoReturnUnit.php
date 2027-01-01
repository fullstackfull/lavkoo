<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How many of one line come back in one return. */
class OtoReturnUnit extends Model
{
    protected $table = 'oto_return_units';

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer'];
}
