<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** One Odoo database, whatever address or key it is reached with. */
class OdooDatabase extends Model
{
    protected $table = 'odoo_databases';

    protected $guarded = [];
}
