<?php

namespace App\Services\Odoo\Taxes\Data;

use App\Enums\Odoo\TaxGap;
use App\Models\OdooTaxRule;

/** The one rule that speaks for a line, or why there is none. */
final readonly class RuleChoice
{
    private function __construct(public ?OdooTaxRule $rule, public ?TaxGap $gap, public ?string $gapOf)
    {
    }

    public static function of(OdooTaxRule $rule): self
    {
        return new self(rule: $rule, gap: null, gapOf: null);
    }

    public static function none(TaxGap $gap, ?string $gapOf = null): self
    {
        return new self(rule: null, gap: $gap, gapOf: $gapOf);
    }
}
