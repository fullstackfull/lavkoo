<?php

namespace App\Services\Odoo\Documents\Entries;

use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;

/** Where a record names its money and not its market. Each market sells in its own currency, so the currency says which it is. */
class MarketOfACurrency
{
    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    /** Null where no market sells in it, or more than one does. */
    public function of(?string $currency): ?string
    {
        if (blank($currency)) {
            return null;
        }
        $markets = array_values(array_filter(
            StorefrontResolver::fromConfig()->countriesServed(),
            fn (string $country): bool => $this->currencies->currencyOfSales($country)?->code === $currency,
        ));

        return count($markets) === 1 ? $markets[0] : null;
    }
}
