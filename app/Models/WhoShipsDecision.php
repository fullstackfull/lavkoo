<?php

namespace App\Models;

use App\Enums\Fulfillment\WhoShipsOutcome;
use Illuminate\Database\Eloquent\Model;

/** Who was decided to ship one parcel of an order, and why. No name, telephone or address of anybody is in it. */
class WhoShipsDecision extends Model
{
    public $timestamps = false;

    protected $table = 'who_ships_decisions';

    protected $guarded = ['id'];

    protected $casts = [
        'order_id' => 'integer',
        'provider_fulfillment_id' => 'integer',
        'outcome' => WhoShipsOutcome::class,
        'account_id' => 'integer',
        'rule_id' => 'integer',
        'version' => 'integer',
        'decision' => 'array',
        'goods' => 'array',
        'choice' => 'array',
        'chosen_by' => 'integer',
        'chosen_by_role' => 'integer',
        'decided_at' => 'datetime',
        'checked_at' => 'datetime',
        'booked_at' => 'datetime',
    ];
}
