<?php

namespace App\Services\Payments\Engine\Data;

use App\Services\Payments\Engine\AmountNotExact;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * An amount in the unit a provider is told, which is the amount of the order or nothing: what the provider has no unit for is refused and never rounded.
 *
 * `places` is how many decimals the provider counts and `step` the smallest move it takes, both facts of the connector: Ziina counts dinars in
 * thousandths and takes only whole tens of them, so 1.230 KWD is 1230 and 1.234 KWD is refused; a terminal of whole pounds has no places at all.
 */
final readonly class ExactAmount
{
    private function __construct(public string $amount, public string $currency, public int $units)
    {
    }

    /** @throws AmountNotExact */
    public static function of(string $amount, string $currency, int $places, int $step = 1): self
    {
        $decimal = BigDecimal::of($amount);
        $units = $decimal->multipliedBy(10 ** $places)->strippedOfTrailingZeros();

        if ($units->getScale() > 0 || !$units->toBigInteger()->mod($step)->isZero()) {
            throw new AmountNotExact(amount: $amount, currency: $currency);
        }

        return new self(amount: (string) $decimal, currency: strtoupper($currency), units: $units->toScale(0, RoundingMode::UNNECESSARY)->toInt());
    }
}
