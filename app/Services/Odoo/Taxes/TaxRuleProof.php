<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\TaxRounding;
use App\Models\OdooTaxRule;
use App\Services\OperationalCosts\Support\Money;
use Throwable;

/**
 * Tries a rule on examples a person worked out by hand, before it may be approved. The days at its edges are tried by the rule itself: the day before
 * its first, the first, the last and the day after.
 */
class TaxRuleProof
{
    /** One for each side a price can be on is asked of a rule with a rate. */
    private const EXAMPLES_OF_A_RATE = 2;

    public function __construct(private readonly TaxCalculator $calculator)
    {
    }

    /** @return list<string> names of words; nothing when the rule holds */
    public function failuresOf(OdooTaxRule $rule): array
    {
        if (!$this->holdsAtItsEdges($rule)) {
            return ['tax_proof_days'];
        }
        if (!$rule->treatment->hasARate()) {
            return [];
        }
        $examples = $rule->examples ?? [];
        $sides = array_unique(array_map(static fn (array $example): bool => (bool) ($example['includes_tax'] ?? false), $examples));
        if (count($examples) < self::EXAMPLES_OF_A_RATE || ($this->calculator->isInsideThePrice($rule) && count($sides) < 2)) {
            return ['tax_proof_examples_missing'];
        }
        foreach ($examples as $example) {
            if (!$this->holds($rule, $example)) {
                return ['tax_proof_example_differs'];
            }
        }

        return [];
    }

    /** @param array<string, mixed> $example amount, includes_tax, decimals, quantity, tax: the figure worked out by hand */
    public function holds(OdooTaxRule $rule, array $example): bool
    {
        try {
            $worked = $this->calculator->exact(
                amount: (string) $example['amount'],
                priceIncludesTax: (bool) ($example['includes_tax'] ?? false),
                rules: [$rule->tax_kind->value => $rule],
                quantity: (string) ($example['quantity'] ?? '1'),
            );

            return Money::of($worked['taxes'][$rule->tax_kind->value])->round((int) ($example['decimals'] ?? 2))->equals((string) $example['tax']);
        } catch (Throwable) {
            // An example that cannot be worked out proves nothing, whatever was typed into it.
            return false;
        }
    }

    private function holdsAtItsEdges(OdooTaxRule $rule): bool
    {
        if ($rule->begins_on === null || !in_array($rule->rounding, TaxRounding::cases(), true)) {
            return false;
        }
        $first = $rule->begins_on->copy();
        $holds = !$rule->covers($first->copy()->subDay()->format('Y-m-d')) && $rule->covers($first->format('Y-m-d'));

        return $rule->ends_on === null
            ? $holds
            : $holds && $rule->covers($rule->ends_on->format('Y-m-d')) && !$rule->covers($rule->ends_on->copy()->addDay()->format('Y-m-d'));
    }
}
