<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** A pack of a product with the barcode printed on it. A pack of one is the barcode of a variant, for which the product itself has no place. */
class TradePack extends Model
{
    protected $table = 'odoo_trade_packs';

    protected $fillable = ['scope_id', 'model', 'remote_id', 'product_id', 'line', 'name', 'barcode', 'quantity', 'is_active'];

    protected $casts = ['product_id' => 'integer', 'is_active' => 'boolean'];
}
