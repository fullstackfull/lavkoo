<?php

namespace App\Services\Shipping;

use App\Enums\Address\AddressAbility;
use App\Enums\GlobalConstant;
use App\Services\Geography\Address\AddressAbilities;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;

/**
 * A country a parcel may be sent to without a shop of ours standing in it. The seller, the currency of the order and the payment account stay those of the
 * market that sells. Such a country is open only where a person recorded the pair: no list of the release and no "every destination" opens it.
 */
final class DestinationsOutsideMarkets
{
    public static function isOn(): bool
    {
        return AddressAbilities::isOn(AddressAbility::DeliveryOutsideMarkets);
    }

    /** Whether a pair, a permission or a rate may name this country as the end of a route. */
    public static function mayBeNamed(string $country): bool
    {
        return self::isAMarket($country) || (self::isOn() && in_array($country, array_column(GlobalConstant::COUNTRIES, 'code'), true));
    }

    public static function isAMarket(string $country): bool
    {
        return in_array($country, StorefrontResolver::fromConfig()->countriesServed(), true);
    }

    /** @return array<string, string> the countries a person may still open a pair towards, by code, as the page names them */
    public static function offeredToOpen(): array
    {
        if (!self::isOn()) {
            return [];
        }

        $names = [];
        foreach (array_diff(array_column(GlobalConstant::COUNTRIES, 'code'), self::named()) as $code) {
            $names[$code] = StorefrontChoice::nameOf(country: $code);
        }
        asort($names, SORT_LOCALE_STRING);

        return $names;
    }

    /** @return list<string> the markets, and after them the other countries a person recorded a pair towards */
    public static function named(): array
    {
        $markets = StorefrontResolver::fromConfig()->countriesServed();

        return self::isOn() ? array_values(array_unique([...$markets, ...CrossBorderPolicy::recordedDestinations()])) : $markets;
    }
}
