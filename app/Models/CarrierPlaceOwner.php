<?php

namespace App\Models;

use App\Enums\Fulfillment\OwnerOfTheCount;
use Illuminate\Database\Eloquent\Model;

/** Whose count is the true one for one thing in one place, where it is not what the place says. */
class CarrierPlaceOwner extends Model
{
    protected $table = 'carrier_place_owners';

    protected $guarded = [];

    protected $casts = [
        'carrier_place_id' => 'integer',
        'product_id' => 'integer',
        'owner' => OwnerOfTheCount::class,
        'updated_by' => 'integer',
    ];
}
