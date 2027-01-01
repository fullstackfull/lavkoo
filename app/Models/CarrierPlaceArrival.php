<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A place a carrier has just listed, kept aside until its whole list has come: a list that was cut never touches the one in use. */
class CarrierPlaceArrival extends Model
{
    public $timestamps = false;

    protected $table = 'carrier_place_arrivals';

    protected $guarded = [];

    protected $casts = ['place' => 'array', 'page' => 'integer'];
}
