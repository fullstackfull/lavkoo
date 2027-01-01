<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryCompanyRowScope;
use Illuminate\Database\Eloquent\Model;

/** Which tax and fiscal position of Odoo carry out one of our rules, and what Odoo said of them when they were last read. */
class OdooTaxTie extends Model
{
    protected $table = 'odoo_tax_ties';

    protected $guarded = [];

    protected $casts = [
        'scope_id' => 'integer',
        'legal_entity_id' => 'integer',
        'rule_id' => 'integer',
        'odoo_company_id' => 'integer',
        'odoo_tax_id' => 'integer',
        'odoo_fiscal_position_id' => 'integer',
        'last_read' => 'array',
        'differences' => 'array',
        'read_at' => 'datetime',
        'confirmed_by' => 'integer',
        'confirmed_at' => 'datetime',
    ];

    /** A restricted employee reads only the rows of their own companies; a run in the background reads all. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }
}
