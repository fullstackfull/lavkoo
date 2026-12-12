<?php

namespace App\Services\Payments;

/**
 * What the five delivery channels put in front of the question "is this order's money in yet" (D1-11).
 *
 * One object rather than three parameters, for the reason {@see \App\Services\Loyalty\DeliveryEarnFacts} gives: a channel that can leave a
 * fact out is a channel that can disagree, and the disagreement is what the rule beside this exists to end.
 */
final readonly class DeliveryMoneyFacts
{
    public function __construct(
        public bool $statusIsDelivered,
        /** `orders.payment_method`, whose only value that is collected ON delivery is `cash_on_delivery`. */
        public string $paymentMethod,
        public bool $paymentIsPaid,
    ) {
    }

    public function isCashOnDelivery(): bool
    {
        return $this->paymentMethod === 'cash_on_delivery';
    }
}
