<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A road of one account and service, with its three facts side by side: what the terms say, what was proved, what the owner chose. */
class CarrierAccountRoad extends Model
{
    protected $table = 'carrier_account_roads';

    protected $guarded = ['id'];

    protected $casts = [
        'account_id' => 'integer',
        'terms_say' => 'boolean',
        'terms_read_on' => 'date',
        'is_proved' => 'boolean',
        'proved_on' => 'date',
        'is_chosen' => 'boolean',
        'valid_from' => 'date',
        'valid_until' => 'date',
        'cash_terms_say' => 'boolean',
        'cash_is_proved' => 'boolean',
        'cash_is_chosen' => 'boolean',
    ];
}
