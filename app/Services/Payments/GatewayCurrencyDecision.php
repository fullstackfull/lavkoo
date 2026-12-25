<?php

namespace App\Services\Payments;

use LogicException;

/**
 * The answer to "what is this payment charged in": a currency, or a refusal and its reason.
 *
 * Every caller asks {@see refused()} where the payment starts and {@see chargedIn()} where the amount is made, of the same answer, so none of them
 * needs a condition of its own.
 */
final readonly class GatewayCurrencyDecision
{
    /** The gateway does not take the currency the customer shops in. */
    public const NOT_DECLARED = 'not_declared';

    /** The store has switched the currency off, so nothing can be priced in it. */
    public const CURRENCY_INACTIVE = 'currency_inactive';

    /**
     * Nobody has named a currency: the request named none and the store's own default names no row either, so there is no
     * figure to charge. The gateway is not at fault here and the message says so.
     */
    public const NO_CURRENCY_TO_CHARGE_IN = 'no_currency_to_charge_in';

    /** @param string|null $currencyCode what the payment is charged in, or, where it is refused, the customer's own currency, which the refusal names */
    private function __construct(
        private bool $isRefused,
        public string $gateway,
        public ?string $currencyCode,
        public ?string $reason,
    ) {
    }

    public static function allow(string $gateway, ?string $currencyCode): self
    {
        return new self(isRefused: false, gateway: $gateway, currencyCode: $currencyCode, reason: null);
    }

    public static function refuse(string $gateway, ?string $currencyCode, string $reason): self
    {
        return new self(isRefused: true, gateway: $gateway, currencyCode: $currencyCode, reason: $reason);
    }

    public function refused(): bool
    {
        return $this->isRefused;
    }

    /** The code the payment is charged in. A refused payment has none, so a caller that did not ask {@see refused()} first charges nothing. */
    public function chargedIn(): string
    {
        return $this->isRefused
            ? throw new LogicException('A payment that is refused has no currency to be charged in.')
            : (string) $this->currencyCode;
    }

    /**
     * What the customer is told, in their own language, naming the currency they were being charged in so
     * the message is about their money and not about a configuration they cannot see.
     */
    public function message(): string
    {
        // The store prices in nothing anybody can name, so the sentence about the payment METHOD would be untrue: no method
        // could take this payment, and naming a currency the customer was being charged in is impossible because there is none.
        if ($this->reason === self::NO_CURRENCY_TO_CHARGE_IN) {
            return translate('this_store_cannot_tell_which_currency_to_charge_this_payment_in');
        }

        $message = translate('this_payment_method_cannot_take_payments_in_your_currency');

        return $this->currencyCode === null ? $message : $message . ' (' . $this->currencyCode . ')';
    }
}
