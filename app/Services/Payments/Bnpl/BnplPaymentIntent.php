<?php

namespace App\Services\Payments\Bnpl;

/**
 * What is being bought, for how much, in which market -- handed to a provider when a payment is started (D2-09).
 *
 * A value object rather than the `payment_requests` row, because that row is written by a trait this application does
 * not own and carries neither a market nor a currency it can be trusted on. An adapter is given exactly what a
 * provider needs and nothing else: no customer record, no cart object, no session.
 */
final readonly class BnplPaymentIntent
{
    public function __construct(
        public string $paymentRequestId,
        public string $storefrontCountry,
        public string $amount,
        public string $currency,
        public ?string $returnUrl = null,
        public ?string $customerReference = null,
    ) {
    }
}
