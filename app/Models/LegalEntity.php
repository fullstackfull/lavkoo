<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The company that sells in one storefront country (GCC-13). One row for each country; a row is changed in place and an order keeps a frozen copy. */
class LegalEntity extends Model
{
    protected $table = 'legal_entities';

    protected $fillable = [
        'country',
        'legal_name',
        'trade_name',
        'tax_registration_number',
        'commercial_registration_number',
        'invoice_series_key',
        'invoices_numbered_from',
        'invoice_number_format',
        'address',
        'status',
    ];

    protected $casts = [
        'invoices_numbered_from' => 'date',
        'status' => 'boolean',
    ];
}
