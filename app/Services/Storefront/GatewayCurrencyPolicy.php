<?php

namespace App\Services\Storefront;

use App\Exceptions\StorefrontPaymentNotSupportedException;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\ThreeDecimalGateways;
use App\Traits\PaymentGatewayTrait;
use Illuminate\Container\Attributes\Singleton;

/**
 * Whether a payment gateway may take the money of a storefront that trades in its own currency (GCC-05). The amount of such a storefront is
 * in its own currency, so the gateway has to take that very currency: a payment is never converted to dollars, and never goes to a gateway
 * whose list of currencies does not have it. A currency with three decimals (KWD, BHD, OMR) goes only to a gateway that somebody has verified
 * for it (gcc.storefronts.currency.verified_three_decimal_gateways, empty at first) AND only while the arithmetic that will actually handle
 * that gateway's amounts is counting that currency in its own places, because most gateways multiply the amount by one hundred and would ask
 * for a tenth of the price. Which switch answers that is per gateway: the shared count-of-coins row for the gateways that are sent a count
 * of coins, and MyFatoorah's own row for MyFatoorah, which is handed a decimal. Those two
 * conditions are one question, asked in one place: {@see \App\Services\Payments\ThreeDecimalGateways}, which StorefrontPaymentReadiness
 * asks as well so a market is never called ready to sell on a rule the payment start would refuse. Every payment starts in
 * Payment::generate_link(), which asks first.
 *
 * Nothing is refused while storefront currencies are off, for the default storefront, or for a request that is not served from a storefront.
 */
#[Singleton]
final class GatewayCurrencyPolicy
{
    use PaymentGatewayTrait;

    public function __construct(
        private readonly StorefrontCurrency $storefrontCurrency,
        private readonly ThreeDecimalGateways $threeDecimals,
        private readonly PaymentAccountBinding $accounts,
    ) {
    }

    public function assertAcceptable(string $gateway, string $currencyCode): void
    {
        if ($this->accepts(gateway: $gateway, currencyCode: $currencyCode)) {
            return;
        }

        throw new StorefrontPaymentNotSupportedException(
            gateway: PaymentGatewayCatalog::canonicalKey($gateway),
            currencyCode: strtoupper($currencyCode),
        );
    }

    /**
     * The same question as an answer rather than an exception, for the callers that LIST what a storefront may offer instead of starting
     * one payment (the config answer of the customer app, J-09.4). One rule, asked two ways: a method the list offers is a method
     * `assertAcceptable` would let through, and a method it hides is one that would have been refused at the customer's checkout.
     */
    public function accepts(string $gateway, string $currencyCode): bool
    {
        $storefrontCurrency = $this->storefrontCurrency->currencyCodeInForce();

        if ($storefrontCurrency === null) {
            return true;
        }

        // The spellings of one gateway are declared in one place, so a check here and a route there can never disagree about which
        // gateway a key names (PaymentGatewayCatalog).
        $gateway = PaymentGatewayCatalog::canonicalKey($gateway);
        $currency = strtoupper($currencyCode);

        return $currency === $storefrontCurrency
            && $this->isSupported(gateway: $gateway, currency: $currency)
            && $this->hasUsableDecimals(gateway: $gateway, currency: $currency);
    }

    private function isSupported(string $gateway, string $currency): bool
    {
        return array_key_exists($currency, $this->getPaymentGatewaySupportedCurrencies(key: $gateway))
            || $this->ownAccountSettlesTheMarketsMoney(gateway: $gateway);
    }

    /**
     * The list above says what the PLATFORM's account with a gateway is charged in, unless the provider's confirmation is on record for the company's
     * own (App\Services\Payments\GatewayAgreements), and then it has answered. A company's own MyFatoorah account with nothing on record settles in the
     * currency of its market whichever that is (App\Services\MyFatoorah\CompanyConnection), and the currency asked about here has already been found to
     * be the market's, so having the account is the answer. No other gateway charges by the market of its account, so no other is asked.
     */
    private function ownAccountSettlesTheMarketsMoney(string $gateway): bool
    {
        $account = $gateway === GatewayConfigRepository::KEY ? $this->accounts->accountForANewPayment(gateway: $gateway) : null;

        return $account !== null && !$account->agreed_currencies;
    }

    /**
     * One rule, held in one place: {@see ThreeDecimalGateways}, which the readiness check reads as well. It also asks whether the
     * arithmetic is actually counting this currency in its own places, which this expression did not and which is the difference
     * between a verified gateway taking a dinar in fils and taking it at a tenth of the price.
     */
    private function hasUsableDecimals(string $gateway, string $currency): bool
    {
        return $this->threeDecimals->mayBeHandedAnAmountIn(gateway: $gateway, currencyCode: $currency);
    }
}
