<?php

namespace App\Services\Payments\Bnpl\Connectors;

use App\Services\Markets\WorldCurrency;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\ExactAmount;

/** Which currencies are taken is for the register of abilities to say, where a country can be added. An amount is counted in the smallest coin the currency has. */
trait CountsInTheCoinOfItsCurrency
{
    public function amount(string $amount, string $currency): ExactAmount
    {
        $currency = strtoupper($currency);

        return ExactAmount::of(
            amount: $amount,
            currency: $currency,
            places: WorldCurrency::decimalsOf($currency) ?? throw new AmountNotExact(amount: $amount, currency: $currency),
        );
    }
}
