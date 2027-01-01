<?php

namespace App\Models\Odoo\Matching;

use Illuminate\Database\Eloquent\Model;

/** A limit of rounding that two people agreed to. A new one ends the one before; none is changed. */
class MatchingLimit extends Model
{
    protected $table = 'odoo_matching_limits';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:6',
        'approved_at' => 'datetime',
        'ended_at' => 'datetime',
        'proposed_by' => 'integer',
        'approved_by' => 'integer',
    ];
}
