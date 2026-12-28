<?php

namespace App\Services\Markets;

use App\Contracts\Repositories\ShippingMethodRepositoryInterface;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontShippingMethods;
use Closure;

/**
 * The shipping methods of a market that was added from the panel, on the screen the methods of the platform are kept on. A method made there belongs to the market
 * the platform started in unless it names another, and only a market that was added can be named: the others are given theirs the way they always were.
 *
 * The cost of such a method is an amount of its own market: it is typed, kept and shown in that market's currency and never converted.
 */
final class NewMarketShipping
{
    public function __construct(
        private readonly StorefrontCurrency $money,
        private readonly StorefrontShippingMethods $methods,
        private readonly StaffCountryScope $staff,
        private readonly ShippingMethodRepositoryInterface $methodsOfThePlatform,
    ) {
    }

    /** @return array<string, string> the added markets the signed-in person may give a method to, by code, each with its name */
    public function marketsToChooseFrom(): array
    {
        $codes = array_filter(
            StorefrontResolver::fromConfig()->configuredCountries(),
            fn (string $code): bool => MarketRegister::added($code) && !MarketRegister::isRetired($code) && $this->staff->allows(country: $code),
        );

        return $codes === [] || !$this->methods->tableCarriesAMarket()
            ? []
            : array_combine($codes, array_map(static fn (string $code): string => StorefrontChoice::nameOf(country: $code), $codes));
    }

    /** The added market a person is restricted to, whose methods are of that market whether they name it or not, or null for everybody else. */
    public function marketOfWhoWorksForNoOther(): ?string
    {
        $country = $this->staff->countryOfNewShippingRow();

        return $country !== null && MarketRegister::added($country) ? $country : null;
    }

    /** The added market a method that exists was made for, or null for a method of any other market. */
    public function marketOfTheMethod(int|string|null $id): ?string
    {
        if ($id === null || MarketRegister::addedCountries() === []) {
            return null;
        }

        $recorded = (string) $this->methodsOfThePlatform->getFirstWhere(params: ['id' => $id])?->{StorefrontShippingMethods::COLUMN};

        return MarketRegister::added($recorded) ? $recorded : null;
    }

    /** Whether an amount typed for this market would be kept as it is typed: not before the market trades in its own currency, or it would be converted as riyals are. */
    public function canBePricedIn(string $storefront): bool
    {
        $storefronts = StorefrontResolver::fromConfig();

        return StorefrontCountry::of($storefront) === $storefronts->defaultCountry()
            || $this->inItsMoney(storefront: $storefront, callback: fn (): ?string => $this->money->currencyCodeInForce()) === $storefronts->currencyOf($storefront);
    }

    /**
     * @template TAnswer
     * @param Closure(): TAnswer $callback
     * @return TAnswer run in the money of the market the method names, where that market was added, and otherwise as it always was
     */
    public function inItsMoney(?string $storefront, Closure $callback): mixed
    {
        return $storefront !== null && MarketRegister::added($storefront) ? $this->money->within(country: $storefront, callback: $callback) : $callback();
    }

    /**
     * The cost of a method that stands is charged in the money its market trades in, whether that market was added from the panel or was there from the first day,
     * so a Kuwaiti method is shown, and taken back from its form, in dinars and their three decimals.
     *
     * @template TAnswer
     * @param Closure(): TAnswer $callback
     * @return TAnswer
     */
    public function asItsCustomersPay(?string $storefront, Closure $callback): mixed
    {
        return $storefront === null ? $callback() : $this->money->within(country: $storefront, callback: $callback);
    }
}
