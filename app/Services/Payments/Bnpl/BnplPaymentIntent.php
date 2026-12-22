<?php

namespace App\Services\Payments\Bnpl;

/**
 * What is being bought, by whom, for how much, in which market -- handed to a provider when a payment is started (D2-09).
 *
 * A value object rather than the `payment_requests` row, because that row is written by a trait this application does
 * not own and carries neither a market nor a currency it can be trusted on. An adapter is given exactly what a
 * provider needs and nothing else: no customer record, no cart object, no session.
 *
 * **{@see BnplPurchase::$customer} and {@see BnplPurchase::$deliveryAddress} are personal data.** This object is the only thing that carries
 * them out of the platform's own records, it lives for one call, and it goes to the adapter and nowhere else: nothing here is logged, and
 * nothing of a person is stored on the attempt, whose row holds identifiers, figures, states and dates.
 */
final readonly class BnplPaymentIntent
{
    /**
     * @param string $amount what is to be paid, frozen on the attempt, as a decimal string at the currency's own decimals
     * @param string $returnUrl the one address the customer comes back to, whatever was decided. A provider that asks for a success, a
     *                          cancel and a failure address is given this one three times: the page asks the provider which it was and
     *                          believes no address, and the customer app closes its payment window on an address that names an outcome
     */
    public function __construct(
        public string $paymentRequestId,
        public string $storefrontCountry,
        public string $amount,
        public string $currency,
        public string $returnUrl,
        public BnplPurchase $purchase,
    ) {
    }
}
