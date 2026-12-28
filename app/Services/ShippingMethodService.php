<?php

namespace App\Services;

use App\Services\Markets\NewMarketShipping;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontShippingMethods;

class ShippingMethodService
{
    public function __construct(private readonly NewMarketShipping $newMarkets)
    {
    }

    /**
     * @param object $request
     * @param string $addedBy
     * @param string|null $market the market that was added from the panel the method is for, or null for a method that names none
     * @param string|null $pricedIn the market of a method that stands already: its cost was shown in the money its customers pay, so what is sent back is that money
     * @return array
     */
    public function addShippingMethodData(object $request, string $addedBy, ?string $market = null, ?string $pricedIn = null): array
    {
        $country = $market ?? $this->marketOfANewMethod();

        return [
            'creator_id' => $addedBy == 'seller' ? auth('seller')->id() : auth('admin')->id(),
            'creator_type' => $addedBy,
            'title' => $request['title'],
            'duration' => $request['duration'],
            'cost' => $pricedIn === null
                ? $this->newMarkets->inItsMoney(storefront: $country, callback: static fn (): float|int => currencyConverter($request['cost']))
                : $this->newMarkets->asItsCustomersPay(storefront: $pricedIn, callback: static fn (): float|int => currencyConverter($request['cost'])),
            'created_at' => now(),
            'updated_at' => now()
        ] + ($country === null ? [] : [StorefrontShippingMethods::COLUMN => $country]);
    }

    /**
     * The market a method created now belongs to when it names none itself, or null (H1-14, GCC-14c slice 6).
     *
     * Null is what every request wrote before this and what every unnarrowed request still writes: no market, which makes the
     * method the DEFAULT storefront's. An employee restricted to one country creates in that country, because a row of no market is a row
     * they could not touch again afterwards. It is null as well for a table that has not had the migration run, which has no column for it.
     */
    private function marketOfANewMethod(): ?string
    {
        return app(StorefrontShippingMethods::class)->tableCarriesAMarket() ? app(StaffCountryScope::class)->countryOfNewShippingRow() : null;
    }
}
