<?php

namespace App\Services\Wallet;

use App\Models\Admin;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;

/**
 * Which country's wallet an administrator may put money into by hand (E-01, F-14).
 *
 * While no country keeps wallets of its own there is one balance, in the platform's money, and nobody is asked: the credit is the default
 * storefront's, whose balance it is. Once one does, the credit has to say which wallet it goes into, and only the countries that have one open are
 * offered: those that keep their own, and those that sell in the platform's money and share the one balance. An employee is offered their own.
 */
final readonly class MarketsOfAHandMadeCredit
{
    public function __construct(
        private MarketBalanceAuthority $authority,
        private StorefrontCurrency $currencies,
        private StaffCountryScope $staff,
    ) {
    }

    public function mustBeNamed(): bool
    {
        return StorefrontResolver::fromConfig()->isEnabled() && $this->authority->marketsWritingToTheirAccount() !== [];
    }

    /** @return array<string, string> the currency an amount is in, by the country it may be put into; empty while nobody is asked */
    public function offeredTo(?Admin $admin): array
    {
        if (!$this->mustBeNamed()) {
            return [];
        }

        $resolver = StorefrontResolver::fromConfig();
        $countries = array_filter($resolver->countriesServed(), $resolver->servesStorefront(...));
        $held = $this->staff->countriesOf(admin: $admin);
        $offered = [];

        foreach ($held === null ? $countries : array_intersect($countries, $held) as $country) {
            $currency = $this->currencies->within(
                country: $country,
                callback: fn (): ?string => $this->currencies->hasAWallet() ? $this->currencies->currencyCodeInForce() ?? getCurrencyCode() : null,
            );

            if ($currency !== null) {
                $offered[$country] = $currency;
            }
        }

        return $offered;
    }

    /** The country the ledger row of the credit names: the one that was chosen, the default storefront's while nobody is asked, and none with storefronts off. */
    public function marketOf(?string $chosen): ?string
    {
        if ($this->mustBeNamed()) {
            return $chosen;
        }

        $resolver = StorefrontResolver::fromConfig();

        return $resolver->isEnabled() ? $resolver->defaultCountry() : null;
    }
}
