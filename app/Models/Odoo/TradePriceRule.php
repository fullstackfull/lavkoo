<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** A line of a price list of Odoo, with its market, currency, quantity and days. */
class TradePriceRule extends Model
{
    /** A price for one piece, taken as the price of the product while its days last. */
    public const USE_PRICE = 'price';

    /** A price from a quantity on: kept for the wholesale, and never the price of one piece. */
    public const USE_QUANTITY = 'quantity';

    /** Kept, and not used: `reason` says why. */
    public const USE_NONE = 'none';

    protected $table = 'odoo_trade_price_rules';

    protected $fillable = ['scope_id', 'remote_id', 'pricelist_id', 'storefront_country', 'currency', 'product_id', 'line', 'from_quantity', 'starts_at', 'ends_at', 'price', 'use', 'reason'];

    protected $casts = ['product_id' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
}
