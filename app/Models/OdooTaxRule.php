<?php

namespace App\Models;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxMethod;
use App\Enums\Odoo\TaxRounding;
use App\Enums\Odoo\TaxRuleState;
use App\Enums\Odoo\TaxTreatment;
use App\Models\Scopes\StaffCountryCompanyRowScope;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * One tax rule of one company in one country, with its source, its first and last day and who checked it. A rule of company 0 is a proposal of the
 * register: it is shown and copied, and never decides anything. A rule that has decided something is not edited; it gets a next version.
 */
class OdooTaxRule extends Model
{
    public const REGISTER = 0;

    /** What a decision keeps of the rule it was made by. */
    private const FROZEN = [
        'id', 'code', 'version', 'title', 'country', 'treatment', 'method', 'rate', 'rate_currency', 'sequence', 'enters_next_base', 'rounding',
        'deductible_percent', 'correction_days', 'state', 'source_title', 'source_url', 'source_article', 'begins_on', 'ends_on', 'approved_by',
    ];

    protected $table = 'odoo_tax_rules';

    protected $guarded = [];

    protected $casts = [
        'legal_entity_id' => 'integer',
        'version' => 'integer',
        'tax_kind' => TaxKind::class,
        'direction' => TaxDirection::class,
        'conditions' => 'array',
        'treatment' => TaxTreatment::class,
        'method' => TaxMethod::class,
        'sequence' => 'integer',
        'enters_next_base' => 'boolean',
        'rounding' => TaxRounding::class,
        'needs_registration' => 'boolean',
        'correction_days' => 'integer',
        'state' => TaxRuleState::class,
        'is_on' => 'boolean',
        'begins_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'last_checked_on' => 'date:Y-m-d',
        'source_seen_on' => 'date:Y-m-d',
        'examples' => 'array',
        'approved_by' => 'integer',
        'approved_at' => 'datetime',
    ];

    /** A restricted employee reads only the rows of their own companies; a run in the background reads all. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }

    public function decides(): bool
    {
        return $this->legal_entity_id !== self::REGISTER && $this->is_on && $this->approved_at !== null && $this->state->decides();
    }

    /** Both days count: a rule applies on its first day and on its last. */
    public function covers(string $day): bool
    {
        return $this->begins_on !== null
            && $this->begins_on->format('Y-m-d') <= $day
            && ($this->ends_on === null || $this->ends_on->format('Y-m-d') >= $day);
    }

    /** @return array<string, mixed> */
    public function frozen(): array
    {
        $whole = array_intersect_key($this->attributesToArray(), array_flip(self::FROZEN));
        // SQLite answers a decimal as a number and MariaDB as text; what is kept as evidence reads the same everywhere.
        $whole['rate'] = Money::ofNullable($this->rate)?->toScale(8);
        $whole['deductible_percent'] = Money::ofNullable($this->deductible_percent)?->toScale(4);

        return $whole + ['conditions' => $this->conditions ?? []];
    }
}
