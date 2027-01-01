<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Units one errand brings back, or brings in their place. */
class EntrustedErrandUnit extends Model
{
    protected $table = 'entrusted_errand_units';

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'goes_back' => 'boolean'];
}
