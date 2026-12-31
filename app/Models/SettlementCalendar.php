<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** On which days the settlements of one shop are drawn. A row without a rhythm follows the platform's own days and only remembers the last turn. */
class SettlementCalendar extends Model
{
    protected $fillable = ['seller_id', 'seller_is', 'rhythm', 'weekday', 'day_of_month', 'last_turn_on'];

    protected $casts = [
        'seller_id' => 'integer',
        'weekday' => 'integer',
        'day_of_month' => 'integer',
        'last_turn_on' => 'date',
    ];
}
