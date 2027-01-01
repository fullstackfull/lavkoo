<?php

namespace App\Services\Payments\Bnpl;

use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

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
     * @param bool $isMadeInTheApp whether the customer pays from the mobile application
     * @param string|null $orderCountry the country the order is of, where it was asked for; null is the country of the storefront
     * @param string|null $notifyAt the address the account is notified at; null is the one address of the platform
     */
    public function __construct(
        public string $paymentRequestId,
        public string $storefrontCountry,
        public string $amount,
        public string $currency,
        public string $returnUrl,
        public BnplPurchase $purchase,
        public bool $isMadeInTheApp = false,
        public ?string $orderCountry = null,
        public ?string $notifyAt = null,
    ) {
    }

    /**
     * What the payment comes to beside the goods, or short of them: the delivery charge with its tax, or what was taken off the basket as a whole.
     *
     * Worked out from the payment's own amount and never added up from the parts, so that what a provider is shown always comes to what it is asked for.
     *
     * @param BigDecimal $goods what the lines shown to the provider come to, with whatever tax was shown beside them
     *
     * @return array{delivery: string, discount: string} at the currency's own decimals, and never both above zero
     */
    public function besides(BigDecimal $goods): array
    {
        $rest = BigDecimal::of($this->amount)->minus($goods);

        return [
            'delivery' => $this->figure($rest->isPositive() ? $rest : BigDecimal::zero()),
            'discount' => $this->figure($rest->isNegative() ? $rest->negated() : BigDecimal::zero()),
        ];
    }

    /** An amount as text, at the decimals the currency of this payment has. */
    public function figure(BigDecimal $amount): string
    {
        return (string) $amount->toScale(app(StorefrontCurrency::class)->decimalsOf($this->currency), RoundingMode::HALF_UP);
    }
}
