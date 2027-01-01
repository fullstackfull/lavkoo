<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one carrier calls a place of ours, where a person approved it. It counts in its scope and says nothing to the customers' search or to another carrier. */
class CarrierPlaceName extends Model
{
    protected $table = 'carrier_place_names';

    protected $guarded = [];

    protected $casts = ['scope_id' => 'integer', 'place_id' => 'integer', 'created_by' => 'integer'];
}
