<?php

namespace App\Services\Refund;

use App\Exceptions\OrderPaidBackByItsCancellationException;
use App\Services\Profiles\Commission\CommissionLines;

/**
 * The one way a refund request becomes `refunded`, whichever desk marks it: the admin's, the vendor panel's or either seller API's (e:331).
 *
 * Cancelling an order can pay its customer back, and a refund request still open on that order asks for the same money a second time. The
 * request's own claim cannot see that: it says that nobody else has marked THIS request. So the order is asked too, by holding its row, and
 * whichever of the two came first is seen by the other: a request marked paid first comes off what the cancellation gives back
 * ({@see WhatAnOrderStillHolds}), and a cancellation that paid first is found here.
 *
 * Three of the four desks move no money themselves. They are held to it all the same, because the word they write is what the customer is
 * told and what a later cancellation counts as given back.
 */
final class MarkingARefundRequestPaid
{
    public function __construct(
        private readonly RefundClaims $claims,
        private readonly WhatACancellationGaveBack $gaveBack,
        private readonly CreditNotes $creditNotes,
        private readonly CommissionLines $commission,
    ) {
    }

    /**
     * Whether this word may be written on the request now, for the four desks that decide one: `refunded` is claimed, any other holds the
     * row. Call it first in the transaction that writes the word, as {@see claim()} asks.
     *
     * @throws OrderPaidBackByItsCancellationException as {@see claim()} does
     */
    public function mayDecide(string $status, int|string $refundId, int|string $orderId, bool $byTheShop = false): bool
    {
        return $this->claims->holdForADecision($refundId, $byTheShop) && ($status !== 'refunded' || $this->claim($refundId, $orderId));
    }

    /**
     * Marks the request paid, or answers false when it already was. Everything the refund does belongs after it, in the same transaction.
     *
     * Call it first in that transaction and read nothing before it, for the reason {@see WhatACancellationGaveBack::forTheOrderHeld()} gives.
     *
     * @throws OrderPaidBackByItsCancellationException when a cancellation has paid the order back, which takes the mark back with it
     */
    public function claim(int|string $refundId, int|string $orderId): bool
    {
        if (!$this->claims->claimRefunded($refundId)) {
            return false;
        }

        if ($this->gaveBack->forTheOrderHeld($orderId) !== null) {
            throw new OrderPaidBackByItsCancellationException(orderId: $orderId);
        }

        $this->creditNotes->afterMoneyWasGivenBack($orderId);
        $this->commission->afterARefund(refundId: $refundId, orderId: $orderId);

        return true;
    }
}
