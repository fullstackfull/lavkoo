<?php

namespace App\Models;

use App\Enums\Fulfillment\ParcelJob;
use App\Enums\Fulfillment\WhoShipsOutcome;
use Illuminate\Database\Eloquent\Model;

/** Who was decided to bring goods of a shipment back, or to exchange them, and why. No name, telephone or address of anybody is in it. */
class WhoShipsReturn extends Model
{
    public $timestamps = false;

    protected $table = 'who_ships_returns';

    protected $guarded = ['id'];

    protected $casts = [
        'order_id' => 'integer',
        'provider_fulfillment_id' => 'integer',
        'job' => ParcelJob::class,
        'outcome' => WhoShipsOutcome::class,
        'account_id' => 'integer',
        'rule_id' => 'integer',
        'version' => 'integer',
        'decision' => 'array',
        'units' => 'array',
        'choice' => 'array',
        'chosen_by' => 'integer',
        'decided_at' => 'datetime',
        'asked_at' => 'datetime',
    ];
}
