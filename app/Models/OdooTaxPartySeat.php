<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The country a supplier or a seller is in, as a person wrote it. */
class OdooTaxPartySeat extends Model
{
    public const SUPPLIER = 'supplier';
    public const SELLER = 'seller';

    protected $table = 'odoo_tax_party_seats';

    protected $guarded = [];

    protected $casts = [
        'party_id' => 'integer',
        'written_by' => 'integer',
    ];
}
