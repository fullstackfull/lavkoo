<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** Which record here is which record there. */
class OdooLink extends Model
{
    protected $table = 'odoo_links';

    protected $guarded = [];

    protected $casts = ['remote_id' => 'integer', 'agreed' => 'array', 'agreed_at' => 'datetime'];
}
