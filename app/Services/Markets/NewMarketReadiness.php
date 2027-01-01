<?php

namespace App\Services\Markets;

use App\Models\InventoryLocation;
use App\Services\Payments\StorefrontPaymentReadiness;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontCatalogueReadiness;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\StorefrontThemeResolver;
use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Schema;

/**
 * What a market that was added from the panel needs before it sells, on top of its legal texts, their review and its tax.
 *
 * For the markets the configuration describes, several of these questions are asked only once the owner turns them on. For a new market there is no switch:
 * nobody has sold there yet, so a company, a currency, a way to pay, a way to deliver, a shelf and a product are asked for from the first day, and an answer
 * such as "not asked" or "one set for the whole platform" is not an answer here.
 */
#[Singleton]
final class NewMarketReadiness
{
    public function __construct(
        private readonly LegalEntityRegistry $companies,
        private readonly StorefrontCurrency $currencies,
        private readonly StorefrontPaymentReadiness $gateways,
        private readonly StorefrontPaymentMethods $waysToPay,
        private readonly StorefrontCatalogueReadiness $catalogue,
        private readonly StorefrontThemeResolver $themes,
        private readonly MarketConfirmations $confirmations,
        private readonly UnitsOfTheCurrency $units,
    ) {
    }

    /** @return array<string, Closure(): bool> the questions of the preflight that are asked differently of a new market, and the one only it is asked */
    public function checks(string $storefront, string $currencyCode): array
    {
        return [
            StorefrontPreflight::CURRENCY => fn (): bool => $this->tradesInItsOwnCurrency(storefront: $storefront, currencyCode: $currencyCode) && $this->units->agreeIn($storefront),
            StorefrontPreflight::LEGAL_ENTITY => fn (): bool => $this->standsWhereThePlatformStarted($storefront) || $this->companies->forCountry(StorefrontCountry::of($storefront)) !== null,
            StorefrontPreflight::PAYMENT_ACCOUNT => fn (): bool => $this->aWayToPayIsConfirmed(storefront: $storefront, currencyCode: $currencyCode),
            StorefrontPreflight::CATALOGUE => fn (): bool => (int) $this->catalogue->sellableProductCountOf(country: $storefront) > 0,
            StorefrontPreflight::THEME => fn (): bool => $this->themes->isServedOnEverySurfaceBy(storefront: $storefront),
            StorefrontPreflight::SHIPPING => fn (): bool => $this->confirmations->stands(kind: MarketConfirmations::SHIPPING, storefront: $storefront),
            StorefrontPreflight::WAREHOUSE => fn (): bool => $this->hasAShelf(storefront: $storefront),
        ];
    }

    /** The currency is in the list, switched on, shown with all its decimals, and it is what the storefront really prices in. */
    private function tradesInItsOwnCurrency(string $storefront, string $currencyCode): bool
    {
        return $this->standsWhereThePlatformStarted($storefront) || (
            $this->currencies->isEnabled()
            && $this->currencies->isReady(country: $storefront, currencyCode: $currencyCode)
            && $this->currencies->showsEnoughDecimalsFor(currencyCode: $currencyCode)
        );
    }

    private function aWayToPayIsConfirmed(string $storefront, string $currencyCode): bool
    {
        if ($this->waysToPay->isOfferedIn(storefront: $storefront, method: StorefrontPaymentMethods::DIGITAL_PAYMENT)
            && $this->gateways->anEligibleGateway(country: StorefrontCountry::of($storefront), currencyCode: $currencyCode) !== null) {
            return true;
        }

        foreach (MarketConfirmations::WAYS_TO_PAY as $method) {
            if ($this->waysToPay->isOfferedIn(storefront: $storefront, method: $method)) {
                return true;
            }
        }

        return false;
    }

    private function hasAShelf(string $storefront): bool
    {
        return Schema::hasColumn('inventory_locations', StorefrontMarketRows::COLUMN)
            && InventoryLocation::query()->withoutGlobalScopes()->active()->where(StorefrontMarketRows::COLUMN, strtoupper($storefront))->exists();
    }

    /** A second shop in the country the platform started in sells for the same company and in the same currency as the first. */
    private function standsWhereThePlatformStarted(string $storefront): bool
    {
        return StorefrontCountry::of($storefront) === StorefrontResolver::fromConfig()->defaultCountry();
    }
}
