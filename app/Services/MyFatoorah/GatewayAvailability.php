<?php

namespace App\Services\MyFatoorah;

use App\Enums\MyFatoorah\GatewayStatus;
use App\Models\Currency;
use App\Models\MyFatoorahPaymentAttempt;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\ThreeDecimalGateways;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontPaymentMethods;
use Illuminate\Support\Facades\Cache;

/**
 * The single answer to "may MyFatoorah take a payment right now?".
 *
 * Everything that needs the answer asks here: the storefront checkout, the mobile config endpoint, the
 * controller that starts a payment, and the admin panel. One implementation means the mobile app can
 * never be offered a method the server would then refuse — the bug that makes a customer pick a payment
 * method and get an error.
 *
 * It is asked of ONE connection at a time. A payment goes through one merchant account, so a storefront
 * whose company has an account of its own is judged by that account -- its key, its webhook secret, its
 * currency -- and by nothing the platform's account can or cannot do. Every other storefront is judged
 * by the platform's connection, as all of them were before a company could have its own.
 *
 * Reading a payment's status is NOT gated by this. Verification, webhooks and reconciliation must keep
 * working after the gateway is switched off, or money already taken would never reach an order.
 */
class GatewayAvailability
{
    private const CURRENCY_CACHE_KEY = 'myfatoorah.active_currencies';

    public function __construct(
        private readonly GatewayConfigRepository $configRepo,
        private readonly PaymentAccountBinding $accounts,
        private readonly CompanyConnection $companies,
        private readonly StorefrontCurrency $currencies,
        private readonly ThreeDecimalGateways $threeDecimals,
    ) {
    }

    /**
     * @param GatewayConfig|null $connection the company account to judge, or null for the platform's own connection
     *
     * @return array{ready: bool, status: GatewayStatus, reason_key: string}
     */
    public function check(?GatewayConfig $connection = null): array
    {
        $status = ($connection ?? $this->configRepo->get())->status(
            environmentEnabled: $this->environmentEnabled(),
            digitalPaymentOn: $this->digitalPaymentOn(),
            activeCurrencies: $this->activeCurrencies(),
        );

        /*
         * A KEY, not translated text. `translate()` in this method would be on the hottest path there
         * is — `payment_gateways()` calls it for every checkout render and every /api/v1/config request
         * — and this application's `translate()` helper WRITES a key it cannot find into
         * `resources/lang/<locale>/new-messages.php` on disk. Translating here would therefore put a
         * file write in the middle of serving a checkout. Whoever displays the text translates it.
         */
        return [
            'ready' => $status->isReady(),
            'status' => $status,
            'reason_key' => $status->reasonKey(),
        ];
    }

    /**
     * May a payment started in the storefront being served be taken?
     *
     * Judged by the account that payment would be stamped with, or by the platform's connection where it would carry no stamp.
     */
    public function isReady(): bool
    {
        $account = $this->accounts->accountForANewPayment(gateway: GatewayConfigRepository::KEY);
        $connection = $account === null ? $this->configRepo->get() : $this->companies->of(account: $account);

        return $connection instanceof GatewayConfig
            && $this->check(connection: $connection)['ready']
            && $this->isChargedByThisStorefront(connection: $connection)
            && ($account === null || ($this->takesAmountsIn(currency: $connection->currency) && MyFatoorahPaymentAttempt::sayWhoseTheyAre()));
    }

    /**
     * May an amount in this currency be sent to MyFatoorah at all? A currency with three decimals waits for the owner's list of gateways
     * verified for one (ThreeDecimalGateways); every other may.
     */
    public function takesAmountsIn(string $currency): bool
    {
        return $this->threeDecimals->mayBeHandedAnAmountIn(gateway: GatewayConfigRepository::KEY, currencyCode: $currency);
    }

    /** May an outbound call be made at all? False also switches off the admin connection test. */
    public function environmentEnabled(): bool
    {
        return (bool) config('myfatoorah.enabled', false);
    }

    /**
     * May a payment that is already in flight still be verified? Deliberately independent of the kill
     * switch: a customer who paid in the seconds before someone switched the gateway off must still get
     * their order.
     */
    public function verificationAllowed(): bool
    {
        return $this->environmentEnabled() || (bool) config('myfatoorah.verify_when_disabled', true);
    }

    /**
     * Is a payment of the storefront being served in the currency this account settles in? One that is not would be refused after the customer had
     * chosen the method, so the method is not offered.
     *
     * A storefront that does not trade in a currency of its own charges in the platform's money, which is the default storefront's and no other
     * country's: the platform's account takes it, and a Kuwaiti company's does not.
     */
    private function isChargedByThisStorefront(GatewayConfig $connection): bool
    {
        $inForce = $this->currencies->currencyCodeInForce();

        return $inForce !== null
            ? strtoupper($inForce) === $connection->currency
            : !$connection->isACompanyAccount() || $this->currencies->storefrontInForce() === null;
    }

    /**
     * The store-wide digital-payment switch that already gates every other gateway. It is the platform's own switch, never one storefront's: the page that starts the
     * payment names no storefront, so it would judge a payment that Kuwait started by what the default storefront offers.
     */
    private function digitalPaymentOn(): bool
    {
        try {
            $value = app(StorefrontPaymentMethods::class)->platformSetting(method: StorefrontPaymentMethods::DIGITAL_PAYMENT);
        } catch (\Throwable) {
            return false;
        }

        if (is_array($value)) {
            return (bool) ($value['status'] ?? 0);
        }

        return (bool) $value;
    }

    /**
     * Currency codes switched on in the store, or null if that could not be read.
     *
     * The distinction matters. An EMPTY list is a real answer — the store has no active currency that
     * MyFatoorah can settle in — and must fail the gateway. NULL means the question could not be
     * answered (no currencies table yet, a database problem), and must NOT fail it, because a
     * diagnostic failure should never take a working payment method off the checkout.
     *
     * Cached briefly: checkout and the mobile config endpoint both ask on every request.
     *
     * @return list<string>|null
     */
    private function activeCurrencies(): ?array
    {
        try {
            return Cache::remember(self::CURRENCY_CACHE_KEY, now()->addMinutes(5), static function (): array {
                return Currency::query()
                    ->where('status', 1)
                    ->pluck('code')
                    ->map(static fn ($code) => strtoupper((string) $code))
                    ->filter()
                    ->values()
                    ->all();
            });
        } catch (\Throwable) {
            return null;
        }
    }

    public static function flushCurrencyCache(): void
    {
        Cache::forget(self::CURRENCY_CACHE_KEY);
    }
}
