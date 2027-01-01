<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** The fields one model has on one server, as that server says. */
class OdooShape extends Model
{
    protected $table = 'odoo_shapes';

    protected $guarded = [];

    protected $casts = ['is_there' => 'boolean', 'fields' => 'array', 'read_at' => 'datetime'];
}
