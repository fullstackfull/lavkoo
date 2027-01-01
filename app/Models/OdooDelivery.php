<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A transfer of Odoo that belongs to a sale of ours: a delivery, a part of one, what was left for later, or goods that came back. */
class OdooDelivery extends Model
{
    public const OUT = 'out';

    public const BACK = 'back';

    protected $table = 'odoo_deliveries';

    protected $guarded = [];

    protected $casts = [
        'scope_id' => 'integer',
        'remote_id' => 'integer',
        'sale_id' => 'integer',
        'return_shipment_id' => 'integer',
        'backorder_of' => 'integer',
        'return_of' => 'integer',
        'lines' => 'array',
        'done_at' => 'datetime',
    ];
}
