<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the customer pays for one parcel and what the contract said it costs when it was decided. For the staff of the platform only. */
class WhoShipsPrice extends Model
{
    protected $table = 'who_ships_prices';

    protected $guarded = ['id'];

    protected $casts = [
        'decision_id' => 'integer',
        'order_id' => 'integer',
        'tariff' => 'array',
        'why_unknown' => 'array',
    ];
}
