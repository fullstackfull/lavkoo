<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Whether the owner gave one account a role, and what proves that its contract has it. Empty is "nobody said". */
class CarrierAccountRole extends Model
{
    protected $table = 'carrier_account_roles';

    protected $guarded = ['id'];

    protected $casts = [
        'account_id' => 'integer',
        'is_proved' => 'boolean',
        'proved_on' => 'date',
        'is_chosen' => 'boolean',
    ];
}
