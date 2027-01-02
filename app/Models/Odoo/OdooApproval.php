<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** A yes or no of a person to one write, for the version, the target and the values it was asked for. */
class OdooApproval extends Model
{
    protected $table = 'odoo_approvals';

    protected $guarded = [];

    protected $casts = ['scope_id' => 'integer', 'decided_at' => 'datetime'];
}
