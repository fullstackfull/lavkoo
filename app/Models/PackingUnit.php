<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A carton or a pack of a product: how many pieces are in it, its own barcode, its weight and sides. */
class PackingUnit extends Model
{
    protected $table = 'packing_units';

    protected $guarded = [];

    protected $casts = [
        'product_id' => 'integer',
        'units' => 'integer',
    ];
}
