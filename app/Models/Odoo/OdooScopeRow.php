<?php

namespace App\Models\Odoo;

use App\Services\Odoo\Data\OdooScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One account, one Odoo company, one market and channel of ours. */
class OdooScopeRow extends Model
{
    protected $table = 'odoo_scopes';

    protected $guarded = [];

    protected $casts = ['account_id' => 'integer', 'database_id' => 'integer', 'company_id' => 'integer', 'legal_entity_id' => 'integer', 'is_open' => 'boolean'];

    public function database(): BelongsTo
    {
        return $this->belongsTo(OdooDatabase::class, 'database_id');
    }

    public function asScope(string $installation): OdooScope
    {
        return new OdooScope(
            id: (int) $this->id,
            installation: $installation,
            accountId: $this->account_id,
            database: (string) $this->database?->identity,
            companyId: $this->company_id,
            legalEntityId: $this->legal_entity_id,
            storefrontCountry: (string) $this->storefront_country,
            channel: (string) $this->channel,
        );
    }
}
