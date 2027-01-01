<?php

namespace App\Services\MyFatoorah;

use App\Enums\MyFatoorah\AccountRefusal;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;

/**
 * One company's own MyFatoorah account as a connection a call can be made on, or the reason it cannot be one.
 *
 * Everything that is only true of that merchant comes from that merchant: its key and webhook secret from its row, its host from the list
 * for its country (AccountHosts), its currency from its market, and its method list, test result and lookup proof from what was learned on
 * it (ConnectionFacts). The platform row answers the two things that are the platform's: whether the gateway is switched on at all, and
 * the name it is shown under.
 *
 * It never fills a gap from the platform's account. An account with no key of its own, or of a country with no host listed, is refused:
 * the platform's key is another company's, and another country's host is where this key must not go.
 */
final class CompanyConnection
{
    public function __construct(
        private readonly GatewayConfigRepository $platform,
        private readonly GatewayAccountSecrets $secrets,
        private readonly ConnectionFacts $facts,
    ) {
    }

    /**
     * @param string|null $country     the shop the payment recorded for this account, or null to read the account's own
     * @param string|null $environment the environment the payment recorded for it, or null to read the account's own
     */
    public function of(PaymentGatewayAccount $account, ?string $country = null, ?string $environment = null): GatewayConfig|AccountRefused
    {
        $country = StorefrontCountry::of($country ?? (string) $account->storefront_country);
        $environment = GatewayAccountRegistry::environment($environment ?? (string) $account->environment);
        $apiKey = $this->secrets->read(account: $account, name: 'api_key');

        if ($apiKey === null) {
            return new AccountRefused(reason: AccountRefusal::NoApiKey, accountId: (int) $account->id);
        }

        // An account that assignments govern may take the money of several shops, and its merchant is still known at the host of its own country alone.
        $home = $account->isGovernedByAssignments() ? StorefrontCountry::of((string) $account->storefront_country) : $country;
        $baseUrl = AccountHosts::baseUrlFor(country: $home, environment: $environment);

        if ($baseUrl === null) {
            return new AccountRefused(reason: AccountRefusal::HostNotListed, accountId: (int) $account->id);
        }

        $platform = $this->platform->forMode($environment);
        $learned = $this->facts->learnedOn(account: $account, mode: $environment, baseUrl: $baseUrl, apiKey: $apiKey);

        return new GatewayConfig(
            activeInAdmin: $platform->activeInAdmin,
            mode: $environment,
            apiKey: $apiKey,
            webhookSecret: $this->secrets->webhookSecret(account: $account),
            baseUrl: $baseUrl,
            currency: $this->currencyOf(country: $country),
            title: $platform->title,
            // The subset an operator picked on the platform's page is made of the methods of the PLATFORM's merchant, so it is not applied to this one.
            enabledMethods: [],
            accountMethods: $learned['methods'],
            lastTestAt: $learned['test']['at'] ?? null,
            lastTestResult: $learned['test']['result'] ?? null,
            lastTestMessage: $learned['test']['message'] ?? null,
            accountStatus: $learned['test']['account_status'] ?? null,
            invoiceLookupProof: $learned['lookup_proof'],
            accountId: (int) $account->id,
            country: $country,
            homeOfTheAccount: $home,
        );
    }

    /** The currency of the market the account sells in, which is the one it settles in. Empty, so equal to no payment's, for a country not configured. */
    private function currencyOf(string $country): string
    {
        $storefronts = StorefrontResolver::fromConfig();

        return in_array($country, $storefronts->countriesServed(), true) ? strtoupper($storefronts->currencyOf($country)) : '';
    }
}
