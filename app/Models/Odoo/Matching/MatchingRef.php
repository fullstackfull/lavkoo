<?php

namespace App\Models\Odoo\Matching;

use Illuminate\Database\Eloquent\Model;

/** A record an item speaks of. */
class MatchingRef extends Model
{
    protected $table = 'odoo_matching_refs';

    protected $guarded = [];

    protected $casts = [
        'odoo_scope_id' => 'integer',
    ];

    public $timestamps = false;
}
