<?php

namespace App\Services\MyFatoorah;

use App\Enums\MyFatoorah\GatewayStatus;

/**
 * An immutable read of ONE MyFatoorah connection as it is right now: the merchant account a call is made
 * as, and everything that is only true of that account.
 *
 * There are two kinds, and every reader of one can tell them apart by `accountId`:
 *
 *   the PLATFORM's connection, null, built by GatewayConfigRepository from the one settings row -- the
 *   account of every payment that names no other;
 *
 *   a COMPANY's connection, the id of its row in `payment_gateway_accounts`, built by CompanyConnection:
 *   its own key and webhook secret, the host listed for its country, its market's currency, and only the
 *   method list, test result and lookup proof learned from that very account.
 *
 * Secrets are already decrypted here, so an instance of this must never be serialised into a response,
 * a log line, a queued job payload or an exception message. `toDisplayArray()` is the only shape that
 * may leave the server, and it reports which secrets EXIST without revealing any of them.
 */
final class GatewayConfig
{
    public function __construct(
        public readonly bool $activeInAdmin,
        public readonly string $mode,                 // 'test' | 'live'
        public readonly ?string $apiKey,              // the key for $mode only
        public readonly ?string $webhookSecret,       // the webhook secret for $mode only
        public readonly string $baseUrl,
        public readonly string $currency,
        public readonly string $title,
        public readonly array $enabledMethods,        // ApiName list the admin chose to display, [] = all
        public readonly array $accountMethods,        // last known catalogue from MyFatoorah, cached
        public readonly ?string $lastTestAt,
        public readonly ?string $lastTestResult,      // 'ok' | 'failed'
        public readonly ?string $lastTestMessage,
        public readonly ?string $accountStatus,
        /**
         * When each invoice-lookup path last answered successfully ON THIS CONNECTION: endpoint key =>
         * ISO timestamp. A path that has never answered is simply absent from the map.
         *
         * MyFatoorah publishes no literal path for "Get Invoice by InvoiceId" or "Get Invoice by
         * ExternalIdentifier", so until one of them has actually worked a 404 from it is equally "no
         * such invoice", "no such path" and "not permitted".
         *
         * Held per path, not per mode, because they are separate paths with separate permissions: one of
         * them answering says nothing about the other. And only for the connection it was earned on —
         * a proof whose API key, host or path template no longer match is dropped when it is read
         * (`fingerprint()`), because a different key may be a different merchant and a different path is
         * a different request.
         *
         * @var array<string, string>
         */
        public readonly array $invoiceLookupProof,
        /** The company gateway account this connection is, or null for the platform's own. */
        public readonly ?int $accountId = null,
        /** The storefront country the payment is of, or null for the platform's own. */
        public readonly ?string $country = null,
        /** The country that account is of at MyFatoorah, whose host alone its key goes to. Another than the payment's only where assignments govern it. */
        public readonly ?string $homeOfTheAccount = null,
    ) {
    }

    /** Is this one company's own merchant account, rather than the platform's? */
    public function isACompanyAccount(): bool
    {
        return $this->accountId !== null;
    }

    /**
     * The identity of the connection something was learned on.
     *
     * Everything that decides what a request to this path hits, and who it is sent as: the environment, the host, the path template
     * (env-overridable, so it can change under us) and the API key. Change any of them and what was learned is void -- a different key may
     * be a different merchant with different permissions, and a different path is simply a different request.
     *
     * One rule for the platform's connection and for a company's, so a lookup proof, a method list or a test result can only ever be read
     * back on the connection it came from. Hashed, because the API key is one of the inputs and this value is stored beside settings that
     * are not secret.
     */
    public static function fingerprint(string $mode, string $baseUrl, ?string $apiKey, string $endpointKey): string
    {
        return hash('sha256', implode("\n", [
            $mode,
            $baseUrl,
            (string) config('myfatoorah.endpoints.' . $endpointKey, ''),
            (string) $apiKey,
        ]));
    }

    /**
     * Has this invoice-lookup path ever answered, on the connection in use now? Only then does a 404
     * from it mean the invoice is not there.
     */
    public function invoiceLookupIsProven(string $endpointKey): bool
    {
        return isset($this->invoiceLookupProof[$endpointKey]);
    }

    public function invoiceLookupProvenAt(string $endpointKey): ?string
    {
        return $this->invoiceLookupProof[$endpointKey] ?? null;
    }

    public function hasApiKey(): bool
    {
        return is_string($this->apiKey) && $this->apiKey !== '';
    }

    /** Is it known where this account is called? Not for real payments in a country whose production host nobody has entered (`myfatoorah.account_hosts`). */
    public function hasHost(): bool
    {
        return $this->baseUrl !== '';
    }

    public function hasWebhookSecret(): bool
    {
        return is_string($this->webhookSecret) && $this->webhookSecret !== '';
    }

    public function isSandbox(): bool
    {
        return $this->mode !== 'live';
    }

    /**
     * Why the gateway can or cannot take a payment right now, in the order a human would check.
     *
     * The webhook secret is treated as mandatory on purpose: without it a delivery cannot be
     * authenticated, and an integration that accepts unauthenticated payment notifications is worse
     * than one that is switched off. `digital_payment` is the store-wide switch that already gates
     * every other gateway, and it is honoured here so MyFatoorah cannot be the one exception.
     */
    /**
     * @param list<string>|null $activeCurrencies the store's active currency codes, or null if they
     *                                            could not be read — see GatewayAvailability
     */
    public function status(bool $environmentEnabled, bool $digitalPaymentOn, ?array $activeCurrencies): GatewayStatus
    {
        if (!$environmentEnabled) {
            return GatewayStatus::DisabledByEnvironment;
        }

        if (!$this->activeInAdmin) {
            return GatewayStatus::DisabledInAdmin;
        }

        if (!$digitalPaymentOn) {
            return GatewayStatus::DigitalPaymentOff;
        }

        if (!$this->hasHost()) {
            return GatewayStatus::NoHostForThisCountry;
        }

        if (!$this->hasApiKey()) {
            return GatewayStatus::MissingApiKey;
        }

        if (!$this->hasWebhookSecret() && (bool) config('myfatoorah.webhook.require_signature', true)) {
            return GatewayStatus::MissingWebhookSecret;
        }

        // null only: an empty list is a real answer (the store has no currency this gateway can settle
        // in) and must fail, while "could not be read" must not take a working method off the checkout.
        if ($activeCurrencies !== null && !in_array($this->currency, $activeCurrencies, true)) {
            return GatewayStatus::UnsupportedCurrency;
        }

        return GatewayStatus::Ready;
    }

    /**
     * Safe for the admin panel, for logs and for any API: settings and the PRESENCE of secrets, never a
     * secret itself and never a partially masked one (a prefix of an API key is still a clue).
     */
    public function toDisplayArray(): array
    {
        return [
            'active' => $this->activeInAdmin,
            'mode' => $this->mode,
            'base_url' => $this->baseUrl,
            'currency' => $this->currency,
            'title' => $this->title,
            'has_api_key' => $this->hasApiKey(),
            'has_webhook_secret' => $this->hasWebhookSecret(),
            'enabled_methods' => $this->enabledMethods,
            'account_methods' => $this->accountMethods,
            'last_test_at' => $this->lastTestAt,
            'last_test_result' => $this->lastTestResult,
            'last_test_message' => $this->lastTestMessage,
            'account_status' => $this->accountStatus,
            // Which lookup paths have been seen to work here, and when. No fingerprints: those are
            // derived from the API key and are nobody's business outside this class.
            'invoice_lookup_proof' => $this->invoiceLookupProof,
        ];
    }
}
