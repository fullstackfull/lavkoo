<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** One field that both sides changed since they last agreed. */
class OdooConflict extends Model
{
    protected $table = 'odoo_conflicts';

    protected $guarded = [];

    protected $casts = ['scope_id' => 'integer', 'remote_id' => 'integer', 'decided_at' => 'datetime'];
}
