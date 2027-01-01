<?php

namespace App\Services\Geography\Address;

use App\Enums\GlobalConstant;
use App\Models\DeliveryCountryCode;
use App\Services\Address\AddressCountry;
use App\Services\Shipping\CrossBorderPolicy;
use App\Services\Shipping\ShippingEligibility;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use Locale;

/**
 * The countries this shop sends to, which is not the market it sells in: the market decides the seller, the currency and the payment account, and none of the
 * three moves when an address does.
 */
class DeliveryCountries
{
    /** @return list<string> ISO codes the shop of this request may deliver to */
    public function codes(): array
    {
        $codes = ShippingEligibility::isOn() && StorefrontCatalog::country() !== null
            ? CrossBorderPolicy::destinationsOpenTo(StorefrontCatalog::country())
            : array_column(GlobalConstant::COUNTRIES, 'code');

        if (!getWebConfig(name: 'delivery_country_restriction')) {
            return array_values($codes);
        }

        return array_values(array_intersect($codes, DeliveryCountryCode::query()->pluck('country_code')->all()));
    }

    public function includes(string $country): bool
    {
        return in_array($country, $this->codes(), true);
    }

    /** The market of the sale, or null where the request belongs to no shop (a panel). */
    public function market(): ?string
    {
        return StorefrontCatalog::country();
    }

    /** @return list<array{code: string, name: string, name_ar: string, name_en: string, is_market: bool}> */
    public function listed(): array
    {
        $served = StorefrontResolver::fromConfig()->countriesServed();
        $allowed = array_flip($this->codes());
        $countries = array_filter(GlobalConstant::COUNTRIES, static fn (array $country): bool => isset($allowed[$country['code']]));

        return array_map(static fn (array $country): array => [
            'code' => $country['code'],
            'name' => $country['label'],
            'name_ar' => Locale::getDisplayRegion("-{$country['code']}", 'ar'),
            'name_en' => $country['name'],
            'is_market' => in_array($country['code'], $served, true),
        ], AddressCountry::inTheLanguageOfThePage($countries));
    }
}
