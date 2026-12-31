<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** This shop, as every Odoo it meets knows it. One row. */
class OdooInstallation extends Model
{
    protected $table = 'odoo_installations';

    protected $guarded = [];

    protected $casts = ['is_on' => 'boolean'];
}
