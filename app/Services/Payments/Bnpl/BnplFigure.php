<?php

namespace App\Services\Payments\Bnpl;

use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;

/**
 * Is this a figure that money can be moved by? Asked of what an operator typed and of what a provider answered alike (D2-09).
 */
final class BnplFigure
{
    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    /** Why no money can be moved by this figure, or null when it can. */
    public function refusalFor(string $amount, string $currency): ?string
    {
        if (preg_match('/^-?\d+(\.\d+)?$/D', $amount) !== 1) {
            return BnplOperationResult::UNREADABLE_AMOUNT;
        }

        $figure = BigDecimal::of($amount);

        return match (true) {
            $figure->isNegative() => BnplOperationResult::NEGATIVE_AMOUNT,
            $figure->isZero() => BnplOperationResult::NOTHING_TO_MOVE,
            $figure->stripTrailingZeros()->getScale() > $this->currencies->decimalsOf($currency) => BnplOperationResult::FINER_THAN_THE_CURRENCY,
            default => null,
        };
    }
}
