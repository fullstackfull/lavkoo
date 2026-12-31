<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** A unit of measure as Odoo keeps it. The figures are text and are worked out with bcmath, never as floats. */
class TradeUnit extends Model
{
    protected $table = 'odoo_trade_units';

    protected $fillable = ['scope_id', 'remote_id', 'name', 'family', 'numerator', 'denominator', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
