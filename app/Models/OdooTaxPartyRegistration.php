<?php

namespace App\Models;

use App\Enums\Odoo\TaxRegistrationState;
use Illuminate\Database\Eloquent\Model;

/** Whether a seller, or a company that could sell in a shop, is registered for the tax of a country, and from which day. The companies of the books have their own. */
class OdooTaxPartyRegistration extends Model
{
    public const SELLER = 'seller';
    public const COMPANY = 'selling_company';

    protected $table = 'odoo_tax_party_registrations';

    protected $guarded = [];

    protected $casts = [
        'party_id' => 'integer',
        'state' => TaxRegistrationState::class,
        'number' => 'encrypted',
        'begins_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'confirmed_by' => 'integer',
    ];
}
