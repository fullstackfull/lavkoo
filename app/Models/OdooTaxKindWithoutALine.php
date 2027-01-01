<?php

namespace App\Models;

use App\Enums\Odoo\TaxTreatment;
use App\Models\Scopes\StaffCountryCompanyRowScope;
use Illuminate\Database\Eloquent\Model;

/** A person said that a set of books in Odoo has no tax line for this kind. */
class OdooTaxKindWithoutALine extends Model
{
    protected $table = 'odoo_tax_kinds_without_a_line';

    protected $guarded = [];

    protected $casts = [
        'scope_id' => 'integer',
        'legal_entity_id' => 'integer',
        'treatment' => TaxTreatment::class,
        'confirmed_by' => 'integer',
    ];

    /** A restricted employee reads only the rows of their own companies; a run in the background reads all. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }
}
