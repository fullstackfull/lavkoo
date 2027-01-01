<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** Who changed what of the connection with Odoo, and when. */
class OdooTrailLine extends Model
{
    protected $table = 'odoo_trail';

    protected $guarded = [];

    protected $casts = ['before' => 'array', 'after' => 'array'];
}
