<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A company that could sell in a shop. Which of them does is an answer with a day, and is not kept here. */
class OdooTaxSellingCompany extends Model
{
    protected $table = 'odoo_tax_selling_companies';

    protected $guarded = [];

    protected $casts = ['legal_entity_id' => 'integer', 'written_by' => 'integer'];

    public function registrations(): HasMany
    {
        return $this->hasMany(OdooTaxPartyRegistration::class, 'party_id')
            ->where('party', OdooTaxPartyRegistration::COMPANY)
            ->orderByDesc('begins_on')
            ->orderByDesc('id');
    }
}
