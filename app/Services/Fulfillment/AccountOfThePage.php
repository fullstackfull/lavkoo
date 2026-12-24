<?php

namespace App\Services\Fulfillment;

use App\Models\IntegrationSetting;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Http\Request;

/**
 * Which account of a carrier a page of the Integration Center is about: the platform-wide one, or one country's own (g:342).
 *
 * The address says it (`?account=KW`), and every form and link of the page says it again, so a page opened for Kuwait saves, tests and syncs
 * Kuwait's account and no other. An address that names none is about the platform-wide account, which is what every address of these pages was
 * about while there was one account per carrier.
 *
 * This is the ONE reader of that choice. The staff country scope judges a request by what it answers and the controller opens what it answers, so
 * what was allowed is what is opened.
 */
final class AccountOfThePage
{
    public const FIELD = 'account';

    private function __construct(public readonly string $country)
    {
    }

    /** The account a request is about, or null when it names one this platform could not have: that page does not exist. */
    public static function in(Request $request): ?self
    {
        $named = $request->input(self::FIELD) ?? ProviderConnectionManager::PLATFORM_WIDE;

        return $named === ProviderConnectionManager::PLATFORM_WIDE || in_array($named, self::countries(), true) ? new self($named) : null;
    }

    /**
     * The accounts the signed-in person may choose between: the platform-wide one, where the page is one they may open for it, then the one of
     * each country they work with, opened or not.
     *
     * @return list<self>
     */
    public static function choices(bool $withThePlatformWideOne): array
    {
        $countries = array_map(
            static fn (string $country): self => new self($country),
            app(StaffCountryScope::class)->narrow(countries: self::countries()),
        );

        return $withThePlatformWideOne ? [new self(ProviderConnectionManager::PLATFORM_WIDE), ...$countries] : $countries;
    }

    /**
     * The countries a carrier may have an account of its own for: every one the platform has a shop in, open or not, because an account is prepared before its
     * storefront opens. Without markets, or before what an account keeps can be told from another's, only the ones that have one already.
     *
     * @return list<string>
     */
    private static function countries(): array
    {
        $configured = StorefrontResolver::fromConfig()->countriesServed();
        $mayBeOpened = ProductCountry::isTracked() && FulfillmentSchema::shipmentsNameTheirAccount() && FulfillmentSchema::accountsKeepTheirOwnLists();

        return $mayBeOpened ? $configured : array_values(array_intersect($configured, IntegrationSetting::query()->get()->pluck('country')->all()));
    }

    public function isPlatformWide(): bool
    {
        return $this->country === ProviderConnectionManager::PLATFORM_WIDE;
    }

    public function is(self $other): bool
    {
        return $this->country === $other->country;
    }

    /** This page's account of one carrier, opened or not: what a call, a sync or a save of the page is done under. */
    public function of(ProviderIdentity $provider): ProviderAccount
    {
        return ProviderAccount::ofCountry(provider: $provider, country: $this->country);
    }

    /**
     * What that account is set to. Never the platform-wide one's settings in place of a country's that has none yet: the page would show one
     * company's and save them as another's.
     */
    public function configOf(ProviderIdentity $provider): ProviderConfig
    {
        return app(ProviderConnectionManager::class)->forAccount($this->of($provider))->config($provider);
    }

    /**
     * The address of a page or an action for this same account.
     *
     * @param array<int|string, mixed> $parameters
     */
    public function url(string $route, array $parameters = []): string
    {
        return route($route, $this->isPlatformWide() ? $parameters : $parameters + [self::FIELD => $this->country]);
    }

    /** How a page names the account beside the others. */
    public function label(): string
    {
        return $this->isPlatformWide() ? translate('all_markets_platform_default') : ProductCountry::label(country: $this->country);
    }

    /** A carrier's name on a page about this account: with the country where it is one country's, alone where there is nothing to tell apart. */
    public function titled(string $carrier): string
    {
        return $this->isPlatformWide() ? $carrier : $carrier . ' · ' . $this->label();
    }
}
