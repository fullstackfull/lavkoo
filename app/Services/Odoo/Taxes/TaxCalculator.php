<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxMethod;
use App\Enums\Odoo\TaxTreatment;
use App\Models\OdooTaxRule;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Works out the taxes of one line exactly, before any rounding. Every tax inside the price is a multiple of the net price plus a constant, so a price
 * that already holds them is opened by one division and never by trying.
 */
class TaxCalculator
{
    private const SCALE = 24;

    /**
     * @param array<string, OdooTaxRule> $rules by kind of tax
     * @return array{net: BigDecimal, taxes: array<string, BigDecimal>} the net before rounding, and each tax by its kind
     */
    public function exact(string $amount, bool $priceIncludesTax, array $rules, ?string $quantity): array
    {
        $inside = array_filter($rules, fn (OdooTaxRule $rule): bool => $this->isInsideThePrice($rule));
        uasort($inside, static fn (OdooTaxRule $one, OdooTaxRule $other): int => $one->sequence <=> $other->sequence);

        $baseFactor = BigDecimal::one();
        $baseConstant = BigDecimal::zero();
        $wholeFactor = BigDecimal::one();
        $wholeConstant = BigDecimal::zero();
        $shares = [];

        foreach ($inside as $kind => $rule) {
            [$factor, $constant] = $this->share($rule, $baseFactor, $baseConstant, $quantity);
            $shares[$kind] = [$factor, $constant];
            $wholeFactor = $wholeFactor->plus($factor);
            $wholeConstant = $wholeConstant->plus($constant);
            if ($rule->enters_next_base) {
                $baseFactor = $baseFactor->plus($factor);
                $baseConstant = $baseConstant->plus($constant);
            }
        }

        $priced = BigDecimal::of($amount);
        $net = $priceIncludesTax ? $priced->minus($wholeConstant)->dividedBy($wholeFactor, self::SCALE, RoundingMode::HALF_UP) : $priced;

        foreach (array_diff_key($rules, $inside) as $kind => $rule) {
            $shares[$kind] = $this->share($rule, BigDecimal::one(), BigDecimal::zero(), $quantity);
        }

        return [
            'net' => $net,
            'taxes' => array_map(
                static fn (array $share): BigDecimal => $net->multipliedBy($share[0])->plus($share[1])->toScale(self::SCALE, RoundingMode::HALF_UP),
                $shares,
            ),
        ];
    }

    /** A tax the buyer owes by itself, and one kept back from what is paid, are no part of the price. */
    public function isInsideThePrice(OdooTaxRule $rule): bool
    {
        return $rule->tax_kind !== TaxKind::Withholding && $rule->treatment !== TaxTreatment::ReverseCharge;
    }

    /** @return array{0: BigDecimal, 1: BigDecimal} the multiple of the net price and the constant */
    private function share(OdooTaxRule $rule, BigDecimal $baseFactor, BigDecimal $baseConstant, ?string $quantity): array
    {
        if (!$rule->treatment->hasARate() || $rule->method === TaxMethod::None) {
            return [BigDecimal::zero(), BigDecimal::zero()];
        }
        if ($rule->method === TaxMethod::Fixed) {
            return [BigDecimal::zero(), BigDecimal::of((string) $rule->rate)->multipliedBy((string) $quantity)];
        }
        $rate = BigDecimal::of((string) $rule->rate)->dividedBy(100, self::SCALE, RoundingMode::HALF_UP);

        return [$baseFactor->multipliedBy($rate), $baseConstant->multipliedBy($rate)];
    }
}
