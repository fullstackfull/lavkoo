<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One answer of the owner about a tax, from the day it begins. It is never changed; the next one is another row. */
class OdooTaxAnswer extends Model
{
    protected $table = 'odoo_tax_answers';

    protected $guarded = [];

    protected $casts = ['seller_id' => 'integer', 'begins_on' => 'date:Y-m-d', 'confirmed_by' => 'integer'];
}
