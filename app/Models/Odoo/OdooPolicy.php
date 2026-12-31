<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** What was decided for one domain of one scope. */
class OdooPolicy extends Model
{
    protected $table = 'odoo_policies';

    protected $guarded = [];

    protected $casts = ['scope_id' => 'integer', 'starts_on' => 'date:Y-m-d', 'batch_size' => 'integer', 'every_minutes' => 'integer', 'fields' => 'array', 'operations' => 'array', 'settings' => 'array', 'version' => 'integer', 'previewed_at' => 'datetime', 'preview' => 'array'];
}
