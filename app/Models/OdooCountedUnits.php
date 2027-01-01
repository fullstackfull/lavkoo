<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The units of one sale of ours that the last figure of Odoo had taken off already. */
class OdooCountedUnits extends Model
{
    protected $table = 'odoo_counted_units';

    protected $guarded = [];

    protected $casts = [
        'place_id' => 'integer',
        'product_id' => 'integer',
        'sale_id' => 'integer',
        'units' => 'integer',
        'has_left' => 'boolean',
    ];
}
