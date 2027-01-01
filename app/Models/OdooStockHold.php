<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Units Odoo was asked to keep for a customer who is paying. */
class OdooStockHold extends Model
{
    public const ASKED = 'asked';

    public const HELD = 'held';

    public const REFUSED = 'refused';

    public const LETTING_GO = 'letting_go';

    public const GONE = 'gone';

    protected $table = 'odoo_stock_holds';

    protected $guarded = [];

    protected $casts = [
        'scope_id' => 'integer',
        'place_id' => 'integer',
        'customer_id' => 'integer',
        'is_guest' => 'boolean',
        'lines' => 'array',
        'placed_orders' => 'array',
        'remote_id' => 'integer',
        'expires_at' => 'datetime',
    ];
}
