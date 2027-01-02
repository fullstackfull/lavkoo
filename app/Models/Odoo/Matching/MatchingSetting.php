<?php

namespace App\Models\Odoo\Matching;

use Illuminate\Database\Eloquent\Model;

/** What a scope switched on. No row is off. */
class MatchingSetting extends Model
{
    protected $table = 'odoo_matching_settings';

    protected $guarded = [];

    protected $casts = [
        'is_on' => 'boolean',
        'runs_daily' => 'boolean',
        'shows_on_records' => 'boolean',
        'held_since' => 'datetime',
    ];
}
