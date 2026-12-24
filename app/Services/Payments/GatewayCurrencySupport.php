<?php

namespace App\Services\Payments;

use App\Models\Currency;

/**
 * The currency a payment is charged in: the one the customer shops in, or the market's own, or none (D2-V1, axis-d:811).
 *
 * Three places start a payment through a gateway: the checkout, the wallet top-up and the due amount of an edited order. Each used to ask what the
 * gateway takes and to convert into that: into its only currency, into the first active one it names, by the order of the rows, and into the dollar
 * where nothing matched. A cart worth 375 riyals went out as 11,000 taka, or as 100 dollars, and nobody was told.
 *
 * The owner decided on 2026-12-24: the market's currency and the currencies the gateway's account takes, and no conversion into the dollar by itself.
 * So the customer's own currency is asked first. Where the gateway does not take it, the market's own is charged, which is the currency the shop
 * prices in. Where it takes neither, the payment is refused before anything is written. There is no third currency.
 *
 * What a gateway takes is what {@see PaymentGatewayCatalog} says: what the company's own account has on record where it has something, and the
 * platform's list where it has nothing. A gateway that list does not name makes no claim that could be contradicted, so it is charged in the same two
 * currencies and refused only for one the store does not price in.
 *
 * `gateway_currency_refusal` is an operator's stricter choice, off as it ships: with it on the market's own currency does not stand in either.
 *
 * A store that keeps one currency charges that one. It converts nothing, so nothing there is replaced.
 */
final class GatewayCurrencySupport
{
    public const SETTING = 'gateway_currency_refusal';

    public function __construct(private readonly PaymentGatewayCatalog $catalog = new PaymentGatewayCatalog())
    {
    }

    /** Whether an operator refuses a payment the gateway cannot take in the customer's own currency. Anything but '1', and no row at all, is off. */
    public function enabled(): bool
    {
        // A settings row can hold JSON, and casting an array to a string would take the payment start down with it.
        $value = getWebConfig(name: self::SETTING);

        return is_scalar($value) && (string) $value === '1';
    }

    /** The currency the customer's figures are in: the one the request or the session names, and the market's own where neither does. */
    public function customersCurrencyCode(\ArrayAccess|array $request): string
    {
        return CheckoutCurrency::forOrder(shoppingIn: self::text($request['current_currency_code'] ?? session('currency_code')));
    }

    /** The answer for the payment this request starts. The refusal and the charge both read it, so what is judged is what is charged. */
    public function decideForRequest(\ArrayAccess|array $request): GatewayCurrencyDecision
    {
        return $this->decide(gateway: self::text($request['payment_method'] ?? null), currencyCode: $this->customersCurrencyCode($request));
    }

    /** The answer for a customer who shops in this currency, or in the market's own where none is named. */
    public function decide(?string $gateway, ?string $currencyCode): GatewayCurrencyDecision
    {
        $gateway = trim((string) $gateway);
        $market = strtoupper(trim(CheckoutCurrency::platformDefault()));

        if (getWebConfig(name: 'currency_model') !== 'multi_currency') {
            return GatewayCurrencyDecision::allow(gateway: $gateway, currencyCode: $market);
        }

        $customers = strtoupper(trim((string) $currencyCode)) ?: $market;
        if ($customers === '') {
            return GatewayCurrencyDecision::refuse(gateway: $gateway, currencyCode: null, reason: GatewayCurrencyDecision::NO_CURRENCY_TO_CHARGE_IN);
        }

        $refusal = $this->whyItIsNotTaken(gateway: $gateway, currencyCode: $customers);
        if ($refusal === null) {
            return GatewayCurrencyDecision::allow(gateway: $gateway, currencyCode: $customers);
        }

        return !$this->enabled() && $market !== '' && $this->whyItIsNotTaken(gateway: $gateway, currencyCode: $market) === null
            ? GatewayCurrencyDecision::allow(gateway: $gateway, currencyCode: $market)
            : GatewayCurrencyDecision::refuse(gateway: $gateway, currencyCode: $customers, reason: $refusal);
    }

    /** A currency is taken where the gateway takes it and the store still prices in it: a row switched off has no rate anybody may charge at. */
    private function whyItIsNotTaken(string $gateway, string $currencyCode): ?string
    {
        $makesNoClaim = $gateway === '' || $this->catalog->declaresNoCurrency(gateway: $gateway);

        if (!$makesNoClaim && !$this->catalog->declaresCurrency(gateway: $gateway, currencyCode: $currencyCode)) {
            return GatewayCurrencyDecision::NOT_DECLARED;
        }

        return Currency::where(['code' => $currencyCode, 'status' => 1])->exists() ? null : GatewayCurrencyDecision::CURRENCY_INACTIVE;
    }

    /** A posted field can be an array, and that must never be what turns a payment start into an error page. */
    private static function text(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }
}
