<?php

namespace App\Models;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxTreatment;
use App\Models\Scopes\StaffCountryCompanyRowScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** What was decided about one tax of one line of one document. Decided, it is never worked out again; a correction is a row of its own that names it. */
class OdooTaxDecision extends Model
{
    protected $table = 'odoo_tax_decisions';

    protected $guarded = [];

    protected $casts = [
        'legal_entity_id' => 'integer',
        'tax_kind' => TaxKind::class,
        'direction' => TaxDirection::class,
        'treatment' => TaxTreatment::class,
        'rule_id' => 'integer',
        'rule' => 'array',
        'registration_id' => 'integer',
        'tax_date' => 'date:Y-m-d',
        'decimals' => 'integer',
        'price_includes_tax' => 'boolean',
        'facts' => 'array',
        'corrects_id' => 'integer',
        'replaced_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    /** A restricted employee reads only the rows of their own companies; a run in the background reads all. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('replaced_at'));
    }

    public function scopeOfDocument(Builder $query, int $legalEntityId, string $type, string $id): Builder
    {
        return $query->where('legal_entity_id', $legalEntityId)->where('ref_type', $type)->where('ref_id', $id);
    }
}
