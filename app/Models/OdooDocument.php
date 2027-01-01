<?php

namespace App\Models;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Models\Scopes\StaffCountryCompanyRowScope;
use Illuminate\Database\Eloquent\Model;

/** Where one document stands between the shop and Odoo, in one scope. */
class OdooDocument extends Model
{
    protected $table = 'odoo_documents';

    protected $guarded = [];

    protected $casts = [
        'scope_id' => 'integer',
        'legal_entity_id' => 'integer',
        'order_id' => 'integer',
        'odoo_id' => 'integer',
        'kind' => DocumentKind::class,
        'state' => DocumentState::class,
        'amount_told' => 'string',
        'amount_total' => 'string',
        'amount_tax' => 'string',
        'amount_open' => 'string',
        'issued_on' => 'date',
        'due_on' => 'date',
        'read_at' => 'datetime',
    ];

    /** A restricted employee reads only the rows of their own countries and companies; a run in the background reads all. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }
}
