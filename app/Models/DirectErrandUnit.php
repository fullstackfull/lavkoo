<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Units one errand brings back, or brings in their place. */
class DirectErrandUnit extends Model
{
    protected $table = 'direct_errand_units';

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'goes_back' => 'boolean'];
}
