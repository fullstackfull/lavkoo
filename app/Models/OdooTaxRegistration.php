<?php

namespace App\Models;

use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxRegistrationState;
use App\Models\Scopes\StaffCountryCompanyRowScope;
use Illuminate\Database\Eloquent\Model;

/** Whether a company is registered for a tax in a country, from which day to which, and who confirmed it. */
class OdooTaxRegistration extends Model
{
    protected $table = 'odoo_tax_registrations';

    protected $guarded = [];

    protected $casts = [
        'legal_entity_id' => 'integer',
        'tax_kind' => TaxKind::class,
        'state' => TaxRegistrationState::class,
        'number' => 'encrypted',
        'begins_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'confirmed_by' => 'integer',
        'confirmed_at' => 'datetime',
    ];

    /** A restricted employee reads only the rows of their own companies; a run in the background reads all. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }
}
