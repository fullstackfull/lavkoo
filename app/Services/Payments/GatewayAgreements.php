<?php

namespace App\Services\Payments;

use App\Models\Currency;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;

/**
 * What a provider confirmed for a company's own account with it: the currencies the account takes, and the amounts where the provider sets limits
 * (D2-05, D2-09).
 *
 * It is a fact about one account, so it is kept on that account and is asked of the one a new payment would go through. An account that is switched off
 * agrees to nothing here, and neither does one whose merchant was replaced: the account of the merchant that took its place starts with nothing on
 * record, because nobody has confirmed anything for that one yet.
 *
 * WHERE SOMETHING IS ON RECORD IT IS THE WHOLE ANSWER for that account: a currency it does not name is not taken through it, whatever a list of the
 * platform says of the gateway in general. Where nothing is, every question is answered as it was before there was a place to record it, from the
 * register and the lists of config/gcc.php.
 *
 * {@see GatewayAccountWriter::recordAgreement()} is the one writer.
 */
#[Singleton]
final class GatewayAgreements
{
    public function __construct(
        private readonly GatewayAccountRegistry $registry,
        private readonly AccountOfTheSellingCompany $accounts,
        private readonly PaymentGatewayMode $modes,
    ) {
    }

    /**
     * What is on record for the account of this country a new payment would go through, by currency code; empty when that is nothing.
     *
     * @return array<string, array{minimum: ?string, maximum: ?string, confirmed_by: string, confirmed_on: string, reference: ?string}>
     */
    public function inForce(string $gateway, string $country): array
    {
        $gateway = PaymentGatewayCatalog::canonicalKey(strtolower($gateway));

        if (!$this->registry->isEnabled() || !$this->registry->covers(gateway: $gateway)) {
            return [];
        }

        return $this->accounts->of(country: $country, gateway: $gateway, environment: $this->modes->of(gateway: $gateway))?->agreed_currencies ?? [];
    }

    /**
     * The currencies an operator may record for an account of this country: the one its storefront trades in, and every other the platform prices in.
     * None for a country the platform does not sell in any more.
     *
     * @return list<string>
     */
    public function currenciesToRecord(string $country): array
    {
        $storefronts = StorefrontResolver::fromConfig();

        return !in_array($country, $storefronts->countriesServed(), true) ? [] : array_values(array_unique([
            $storefronts->currencyOf($country),
            ...Currency::query()->where('status', 1)->orderBy('code')->pluck('code')->all(),
        ]));
    }

    /**
     * The currencies on record for a payment that starts in this request, in the shape of the platform's own lists. Empty where no market is being
     * served, which is every page of the panel, and where there are no settings to read.
     *
     * @return array<string, string> currency code => the same code
     */
    public function currenciesOfANewPayment(string $gateway): array
    {
        $market = app()->bound('config') ? StorefrontCatalog::country() : null;
        $currencies = $market === null ? [] : array_keys($this->inForce(gateway: $gateway, country: $market));

        return array_combine($currencies, $currencies);
    }
}
