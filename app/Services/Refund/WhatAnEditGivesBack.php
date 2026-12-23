<?php

namespace App\Services\Refund;

use App\Models\Order;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Customer\WalletPosting;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\RefundPayout;

/**
 * What an order's customer is given back when an edit has made the order cheaper than what was paid for it, for both panels (D1-10, RF-03).
 *
 * The money was paid at the checkout, so its return is a refund like the desk's and follows the same payment: 40 of a 100 that was paid as
 * 375.00 riyals gives back 150.00, whatever the riyal stands at on the day an operator gives it. It is taken out of what the payments of the
 * order still hold, and whoever gives money of the order back afterwards finds it gone ({@see WhatEachPaymentStillHolds}).
 *
 * While {@see RefundPayout} is off, and for an order that was paid before what a payment covered was recorded, the return is the stored amount the
 * edit left, and it reaches the wallet as every stored figure of an edit does ({@see HowAStoredFigureReachesTheWallet}).
 */
final readonly class WhatAnEditGivesBack
{
    public function __construct(
        private RefundPayout $payout,
        private HowAReturnReachesTheWallet $wallet,
    ) {
    }

    /**
     * Takes the return out of the payments. In the transaction that gives it, directly after {@see RefundClaims::claimReturnAmount()}, and whichever
     * way it is given: money handed over by hand, or sent through the gateway and marked so, has left the payment as well.
     *
     * @param string $by the way the operator chose: `wallet` or {@see WhatAnOrderGaveBack::BY_HAND}
     *
     * @return array{parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null
     *
     * @throws ThePaymentsCannotGiveThisBack
     */
    public function take(Order $order, string|float $stored, string $by): ?array
    {
        $editHistoryId = $order->latestEditHistory['id'] ?? null;

        return $editHistoryId === null
            ? null
            : $this->payout->take(what: GivenBack::onAnEdit($editHistoryId), order: $order, stored: $stored, by: $by);
    }

    /**
     * What the customer's wallet is credited with for it, or null when none of the money is still held.
     *
     * @param array{parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null $payout what {@see take()} answered
     */
    public function posting(?array $payout, Order $order, string|float $stored): ?WalletPosting
    {
        return $this->wallet->posting(
            payout: $payout,
            order: $order,
            stored: $stored,
            asToday: static fn (float $storedFigure): WalletPosting => HowAStoredFigureReachesTheWallet::posting(
                path: HowAStoredFigureReachesTheWallet::ORDER_EDIT_RETURN,
                transactionType: 'return_order_amount_by_admin',
                storedFigure: $storedFigure,
                reference: 'add_wallet_amount',
                paymentData: ['payment_method' => 'wallet'],
            ),
        );
    }
}
