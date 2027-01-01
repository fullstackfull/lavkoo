<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryCompanyRowScope;
use Illuminate\Database\Eloquent\Model;

/** Who would send a company's documents to the tax authority of a country, and since when it must. It sends nothing: a trial only says what is missing. */
class OdooTaxSendingSetting extends Model
{
    protected $table = 'odoo_tax_sending_settings';

    protected $guarded = [];

    protected $casts = [
        'legal_entity_id' => 'integer',
        'duty_begins_on' => 'date:Y-m-d',
        'last_trial' => 'array',
        'tried_at' => 'datetime',
    ];

    /** A restricted employee reads only the rows of their own companies; a run in the background reads all. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }
}
