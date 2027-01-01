<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A place out of OTO's list: its own words for it, and the identity this shop gave it because OTO gives none. */
class OtoPlace extends Model
{
    protected $table = 'oto_places';

    protected $guarded = ['id'];

    protected $casts = ['takes_delivery' => 'boolean', 'takes_pickup' => 'boolean', 'seen_at' => 'datetime', 'missing_since' => 'datetime'];
}
