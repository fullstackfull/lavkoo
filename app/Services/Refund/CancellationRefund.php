<?php

namespace App\Services\Refund;

use App\Enums\LedgerActor;
use App\Models\Order;
use App\Services\AuditLogger;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\WalletPosting;
use App\Services\Staff\SensitiveAdminAction;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\RefundPayout;
use Illuminate\Support\Facades\DB;

/**
 * Moves an order to a status and, when that cancels it, pays its customer's wallet back what the rule in force says it owes: once per
 * order, with a line in the audit trail, in the transaction that made the move (E-13, RF-04, G-14; e:331).
 *
 * Every writer of `orders.order_status` that can cancel an order asks this and does nothing of it itself. Which cancellations pay is
 * {@see WhenACancellationRefundsTheWallet}'s to say and how much is {@see WhatAnOrderStillHolds}'s; here is the order it is done in, and
 * the order is the whole of it:
 *
 *  1. The CLAIM. One conditional UPDATE moves the status and takes the order's row, so of two cancellations that arrive together one pays
 *     (RF-04). It is the transaction's first statement on purpose. Under REPEATABLE READ the first plain read fixes what the transaction
 *     can see, and a read made before the claim would not see what was committed while the claim was waiting for the row.
 *  2. The LOOK, only when something is owed. An order that was cancelled, paid back, reopened and cancelled again is claimed twice and
 *     must be paid once, under every setting: the ledger row is what says it has been. This used to pay twice.
 *  3. The AMOUNT, from the order read again after the claim, so that a due paid, a return given or a refund the desk made in the meantime
 *     is in it. The desk is asked by holding the same row: {@see WhatACancellationGaveBack::forTheOrderHeld()}.
 *  4. The CREDIT and its LINE. A credit the wallet refuses does not undo the cancellation, because the goods are not going out either way.
 *     It is said instead: in the answer the person gets, and in a line that names what is owed.
 *
 * The line is written whatever the settings say and only the REFUSAL is switched, as for every money action of the panels
 * ({@see SensitiveAdminAction::performMoneyAction()}): with `gcc.staff.sensitive_actions.money_required` on, a line that cannot be written
 * takes the credit and the cancellation back with it.
 *
 * **Call it outside any transaction of your own**, for the reason in step 1. A caller that has opened one and read anything in it has
 * already fixed what this can see.
 */
final class CancellationRefund
{
    /** The customer's wallet was credited with what the order still held. */
    public const PAID = 'order.cancellation_paid_the_wallet';

    /** The wallet would not take it, so the money is still the customer's and a person has to give it back. */
    public const OWED = 'order.cancellation_left_the_money_owed';

    private const CANCELED = 'canceled';

    public function __construct(
        private readonly RefundClaims $claims,
        private readonly WhatACancellationGaveBack $alreadyGivenBack,
        private readonly RefundPayout $payout,
        private readonly SensitiveAdminAction $sensitive,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param Order $order the order as the caller read it, before the move
     * @param string $channel which writer is asking, by the names `WhenADeliveryNeedsItsMoneyFirst` gives the five of them
     * @param LedgerActor|null $by the staff member the ledger row names, or null for a caller the ledger has no word for
     * @param array<string, mixed> $andSet columns the move writes in the claim's own statement ({@see RefundClaims::claimOrderStatus()})
     *
     * @throws \App\Exceptions\AuditLineNotWrittenException when the line could not be written and the operator has asked to be refused
     */
    public function claimAndPay(Order $order, string $status, string $channel, ?LedgerActor $by = null, array $andSet = []): CancellationRefundOutcome
    {
        return $this->sensitive->performMoneyAction(fn (): CancellationRefundOutcome => DB::transaction(
            function () use ($order, $status, $channel, $by, $andSet): CancellationRefundOutcome {
                if (!$this->claims->claimOrderStatus(orderId: $order['id'], status: $status, andSet: $andSet)) {
                    return new CancellationRefundOutcome(claimed: false);
                }

                return $status === self::CANCELED
                    ? $this->payBack(canceled: $order->fresh(), statusBefore: $order['order_status'], channel: $channel, by: $by)
                    : new CancellationRefundOutcome(claimed: true);
            },
        ));
    }

    /** Pays what the order this request has just cancelled owes its customer. It is read again since the claim, so no older copy decides. */
    private function payBack(Order $canceled, string $statusBefore, string $channel, ?LedgerActor $by): CancellationRefundOutcome
    {
        $credit = $this->creditOwedOn($canceled);

        if ($credit === null) {
            return new CancellationRefundOutcome(claimed: true);
        }

        $paid = CustomerWalletWriter::write(
            customerId: $canceled['customer_id'],
            posting: $credit,
            origin: LedgerOrigin::order(id: $canceled['id'], by: $by),
        ) !== false;

        $this->record(order: $canceled, statusBefore: $statusBefore, credit: $credit, paid: $paid, channel: $channel);

        return new CancellationRefundOutcome(
            claimed: true,
            paid: $paid ? $credit->credit : 0.0,
            owed: $paid ? 0.0 : $credit->credit,
        );
    }

    /**
     * The credit this cancellation owes the wallet, or null when it owes nothing: the rule leaves the order to a person, the order holds
     * nothing any more, or an earlier cancellation has paid it back.
     */
    private function creditOwedOn(Order $order): ?WalletPosting
    {
        $stored = WhenACancellationRefundsTheWallet::storedAmountFor($order);

        if ($stored <= 0.0 || $this->alreadyGivenBack->forOrder($order) !== null) {
            return null;
        }

        return $this->creditOf(order: $order, stored: $stored);
    }

    /**
     * What the stored amount is worth to the wallet.
     *
     * Exactly itself, for every order a checkout took: that is the figure that was taken. Two others are answered first. While both of the
     * payout's switches are on it decides what the original payment is worth, and it subtracts the desk's refunds itself, so it is handed
     * the amount that is left and answers what is left of the payment. And a counter sale is converted the way the till that debited it
     * converted it, which is the figure cancelling one has always credited.
     */
    private function creditOf(Order $order, float $stored): ?WalletPosting
    {
        $reference = WhenACancellationRefundsTheWallet::referenceFor($order);
        $share = $this->shareOfTheOriginalPayment(order: $order, stored: $stored);

        if ($share !== null) {
            return $share > 0.0 ? WalletPosting::of(transactionType: WalletPosting::ORDER_REFUND, amount: $share, reference: $reference) : null;
        }

        if (WhenACancellationRefundsTheWallet::isACounterSaleFromTheWallet($order)) {
            return WalletPosting::of(
                transactionType: WalletPosting::ORDER_REFUND,
                amount: (float) usdToDefaultCurrency(amount: $stored),
                reference: $reference,
            );
        }

        return WalletPosting::givingBackWhatWasTaken(amount: $stored, reference: $reference);
    }

    /**
     * That amount as a share of what the customer ACTUALLY PAID, in the platform's own currency, or null when that is not the payout's to
     * decide (D1-10, criterion 4): while either of its two switches is off, which is how it ships, for an order it has no payment to work
     * from, and for a payment in a currency the one wallet balance cannot hold.
     */
    private function shareOfTheOriginalPayment(Order $order, float $stored): ?float
    {
        $statement = $this->payout->forRefund(order: $order, refund: ['amount' => $stored, 'order_id' => $order['id']]);
        $credit = $statement === null ? null : $this->payout->walletCredit($statement);

        return $credit === null ? null : (float) $credit;
    }

    /**
     * The audit line: who cancelled the order, through which channel, and what that paid the customer or left them owed.
     *
     * The market is the ORDER'S and not the request's, because a panel serves no storefront and a trail six markets share would otherwise
     * file a Kuwaiti order's refund under none of them.
     */
    private function record(Order $order, string $statusBefore, WalletPosting $credit, bool $paid, string $channel): void
    {
        $this->audit->record(
            action: $paid ? self::PAID : self::OWED,
            subject: ['type' => 'order', 'id' => $order['id']],
            before: ['order_status' => $statusBefore],
            after: ['order_status' => $order['order_status']],
            context: array_filter([
                'amount' => $credit->credit,
                'reference' => $credit->reference,
                'payment_method' => $order['payment_method'],
                'channel' => $channel,
                'customer_id' => $order['customer_id'],
                'seller_id' => $order['seller_id'],
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
            country: $order[OrderStorefrontSnapshot::COLUMN] ?: null,
        );
    }
}
