<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A place of the list a company keeps for one account, with what has to be sent for it, word for word. */
class EntrustedPlace extends Model
{
    protected $table = 'entrusted_places';

    protected $guarded = ['id'];

    protected $casts = ['fields' => 'array', 'takes_delivery' => 'boolean', 'takes_pickup' => 'boolean', 'seen_at' => 'datetime', 'missing_since' => 'datetime'];
}
