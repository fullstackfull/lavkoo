<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** By which SKU a company knows the goods of one line in one parcel. How many they are is in the shared book ({@see CarrierParcelUnit}). */
class EntrustedParcelUnit extends Model
{
    protected $table = 'entrusted_parcel_units';

    protected $guarded = ['id'];
}
