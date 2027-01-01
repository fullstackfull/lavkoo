<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** How far one model was read for one domain of one scope. */
class OdooCursor extends Model
{
    protected $table = 'odoo_cursors';

    protected $guarded = [];

    protected $casts = ['scope_id' => 'integer', 'walk' => 'array', 'claimed_at' => 'datetime', 'finished_at' => 'datetime', 'swept_at' => 'datetime', 'hinted_at' => 'datetime'];
}
