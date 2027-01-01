<?php

namespace App\Services\Refund;

use App\Enums\LedgerActor;
use App\Models\Order;
use App\Services\AuditLogger;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\WalletPosting;
use App\Services\Fulfillment\OrderEligibility;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Doors\RefundsAtTheDesk;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Pos\HowATillCountsASale;
use App\Services\Settlement\AWalletSaleAtAShopsTill;
use App\Services\Settlement\MoneyHeldUntilDelivery;
use App\Services\Staff\SensitiveAdminAction;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\RefundPayout;
use ArrayAccess;
use Illuminate\Support\Facades\DB;

/**
 * Moves an order to a status and, when that cancels it, pays its customer's wallet back what the rule in force says it owes: once per
 * order, with a line in the audit trail, in the transaction that made the move (E-13, RF-04, G-14; e:331).
 *
 * The six places a person cancels a paid order from ask this and do nothing of it themselves: the two panels through {@see claimAndPay()},
 * and both seller APIs, the combined edit of the newer one and the delivery-man app through {@see claimAMoveThatPays()}. A customer's own
 * cancellation is not among them, because it takes only an unpaid cash order. Which cancellations pay is
 * {@see WhenACancellationRefundsTheWallet}'s to say and how much is {@see WhatAnOrderStillHolds}'s; here is the order it is done in, and
 * the order is the whole of it:
 *
 *  1. The CLAIM. One conditional UPDATE moves the status and takes the order's row, so of two cancellations that arrive together one pays
 *     (RF-04). It is the transaction's first statement on purpose. Under REPEATABLE READ the first plain read fixes what the transaction
 *     can see, and a read made before the claim would not see what was committed while the claim was waiting for the row.
 *  2. The LOOK, only when something is owed. An order that was cancelled, paid back, reopened and cancelled again is claimed twice and
 *     must be paid once, under every setting: the ledger row is what says it has been. This used to pay twice. An order paid back is no
 *     longer reopened ({@see \App\Services\Fulfillment\FulfillmentOrderGuard}), and one that was before that rule is still paid once.
 *  3. The AMOUNT, from the order read again after the claim, so that a due paid, a return given or a refund the desk made in the meantime
 *     is in it. The desk holds the same row before it pays: {@see MarkingARefundRequestPaid}. While {@see RefundPayout} is on it is what
 *     the order's payments still hold, each given back as it was paid, and that is written down with the credit.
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

    private const DELIVERED = 'delivered';

    public function __construct(
        private readonly RefundClaims $claims,
        private readonly WhatACancellationGaveBack $alreadyGivenBack,
        private readonly RefundPayout $payout,
        private readonly HowAReturnReachesTheWallet $wallet,
        private readonly SensitiveAdminAction $sensitive,
        private readonly AuditLogger $audit,
        private readonly AWalletSaleAtAShopsTill $walletSales,
        private readonly CreditNotes $creditNotes,
        private readonly MoneyHeldUntilDelivery $moneyHeld,
        private readonly MoneyOwedAfterACancellation $owed,
        private readonly RefundsAtTheDesk $throughTheEngine,
    ) {
    }

    /**
     * @param Order $order the order as the caller read it, before the move
     * @param string $channel which writer is asking, by the names `WhenADeliveryNeedsItsMoneyFirst` gives the five of them
     * @param LedgerActor|null $by the staff member the ledger row names, or null for a caller the ledger has no word for
     * @param array<string, mixed> $andSet columns the move writes in the claim's own statement ({@see RefundClaims::claimOrderStatus()})
     * @param int|null $courierId the courier who is asking, for the audit line: neither the ledger nor the trail has a word for one
     * @param array<string, mixed> $onlyWhile what the order's row has to hold for the claim to be made ({@see RefundClaims::claimOrderStatus()})
     *
     * @throws \App\Exceptions\AuditLineNotWrittenException when the line could not be written and the operator has asked to be refused
     */
    public function claimAndPay(
        Order $order,
        string $status,
        string $channel,
        ?LedgerActor $by = null,
        array $andSet = [],
        ?int $courierId = null,
        array $onlyWhile = [],
    ): CancellationRefundOutcome {
        return $this->sensitive->performMoneyAction(fn (): CancellationRefundOutcome => DB::transaction(
            function () use ($order, $status, $channel, $by, $andSet, $courierId, $onlyWhile): CancellationRefundOutcome {
                if (!$this->claim(order: $order, status: $status, andSet: $andSet, onlyWhile: $onlyWhile)) {
                    return new CancellationRefundOutcome(claimed: false);
                }

                if ($status !== self::CANCELED) {
                    return new CancellationRefundOutcome(claimed: true);
                }

                $canceled = $order->fresh();
                $this->walletSales->closeForACancellation(canceled: $canceled);
                $this->payout->hold($order['id']);

                return $this->payBack(canceled: $canceled, statusBefore: $order['order_status'], channel: $channel, by: $by, courierId: $courierId);
            },
        ));
    }

    /**
     * The same for the four writers that claim only the moves that pay something: the two seller APIs' and the courier's.
     *
     * A delivery always does. A cancellation does under either of the two options and never under the shipped rule, where these four have
     * given nothing back on any order, a counter sale included, and still leave it to a person. Any other move is written the way the
     * caller always has, except that one of an open order is refused when the order was closed in between.
     *
     * @param array<string, mixed> $andSet
     * @param array<string, mixed> $onlyWhile
     *
     * @throws \App\Exceptions\AuditLineNotWrittenException
     */
    public function claimAMoveThatPays(
        Order $order,
        string $status,
        string $channel,
        ?LedgerActor $by = null,
        array $andSet = [],
        ?int $courierId = null,
        array $onlyWhile = [],
    ): CancellationRefundOutcome {
        $pays = $status === self::DELIVERED
            || ($status === self::CANCELED && WhenACancellationRefundsTheWallet::rule() !== WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY);

        return $pays
            ? $this->claimAndPay(order: $order, status: $status, channel: $channel, by: $by, andSet: $andSet, courierId: $courierId, onlyWhile: $onlyWhile)
            : $this->moveUnlessClosedMeanwhile(order: $order, status: $status, andSet: $andSet);
    }

    /**
     * A move of an open order that pays nothing. Its customer may cancel it between the caller's reading and this one, which gives the pieces
     * back to the shelf and may give the money back too; written over that, the order would go out with neither.
     *
     * @param array<string, mixed> $andSet
     */
    private function moveUnlessClosedMeanwhile(Order $order, string $status, array $andSet): CancellationRefundOutcome
    {
        $keepsItOpen = !in_array($status, OrderEligibility::CLOSED_STATUSES, true) && !in_array($order['order_status'], OrderEligibility::CLOSED_STATUSES, true);
        if (!$keepsItOpen) {
            return new CancellationRefundOutcome(claimed: false);
        }

        $claimed = $this->claims->claimOrderStatus(orderId: $order['id'], status: $status, andSet: $andSet, readAs: $order['order_status']);

        return new CancellationRefundOutcome(
            claimed: $claimed,
            closedMeanwhile: !$claimed && in_array(DB::table('orders')->where('id', $order['id'])->value('order_status'), OrderEligibility::CLOSED_STATUSES, true),
        );
    }

    /**
     * Makes the move, or answers false when it found the order already there or closed and paid back since the caller asked about it.
     *
     * A caller asks whether an order may move and then moves it, and a cancellation can land in between. The claim's own condition sees that
     * the order was closed, at no cost to any other move, and only then is the ledger asked, with the row held. An order closed in that
     * moment with nothing paid back is moved all the same, as it would have been a moment later.
     *
     * @param array<string, mixed> $andSet
     * @param array<string, mixed> $onlyWhile
     */
    private function claim(Order $order, string $status, array $andSet, array $onlyWhile): bool
    {
        if ($this->claims->claimOrderStatus(orderId: $order['id'], status: $status, andSet: $andSet, readAs: $order['order_status'], onlyWhile: $onlyWhile)) {
            return true;
        }

        return !in_array($status, OrderEligibility::CLOSED_STATUSES, true)
            && $this->isClosedNow($order['id'])
            && $this->alreadyGivenBack->forTheOrderHeld($order['id']) === null
            && $this->claims->claimOrderStatus(orderId: $order['id'], status: $status, andSet: $andSet, onlyWhile: $onlyWhile);
    }

    /** Asked with the row taken, so that the answer still holds when the ledger is read and the move is made. */
    private function isClosedNow(int|string $orderId): bool
    {
        return in_array(DB::table('orders')->where('id', $orderId)->lockForUpdate()->value('order_status'), OrderEligibility::CLOSED_STATUSES, true);
    }

    /**
     * Pays the wallet what a cancelled order still holds because its customer said so, where the rule left it to a person. Once an order, as every other way.
     *
     * @throws \App\Exceptions\AuditLineNotWrittenException
     */
    public function payIntoTheWalletAsAgreed(Order $order, LedgerActor $by, string $channel): CancellationRefundOutcome
    {
        return $this->sensitive->performMoneyAction(fn (): CancellationRefundOutcome => DB::transaction(function () use ($order, $by, $channel): CancellationRefundOutcome {
            if ($this->alreadyGivenBack->forTheOrderHeld($order['id']) !== null) {
                return new CancellationRefundOutcome(claimed: false);
            }

            $canceled = $order->fresh();
            if (!self::mayGoIntoTheWalletIfAgreed($canceled)) {
                return new CancellationRefundOutcome(claimed: false);
            }

            $this->payout->hold($order['id']);

            return $this->payBack(canceled: $canceled, statusBefore: self::CANCELED, channel: $channel, by: $by, courierId: null, isAgreed: true);
        }));
    }

    /**
     * What a provider promised to pay later goes back through that provider, so no word of the customer brings it into the wallet.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function mayGoIntoTheWalletIfAgreed(array|ArrayAccess $order): bool
    {
        return $order['order_status'] === self::CANCELED && $order['payment_status'] === 'paid'
            && WhenACancellationRefundsTheWallet::hasAWalletToPay($order) && !app(BnplMode::class)->concerns((string) $order['payment_method']);
    }

    /** Pays what the order this request has just cancelled owes its customer. It is read again since the claim, so no older copy decides. */
    private function payBack(Order $canceled, string $statusBefore, string $channel, ?LedgerActor $by, ?int $courierId, bool $isAgreed = false): CancellationRefundOutcome
    {
        $payout = $this->shareOfTheOriginalPayments(order: $canceled, isAgreed: $isAgreed);
        $stored = $this->storedAmountOwedOn(order: $canceled, payout: $payout, isAgreed: $isAgreed);
        $credit = $this->creditOwedOn(order: $canceled, payout: $payout, stored: $stored);

        if ($credit === null) {
            return new CancellationRefundOutcome(claimed: true);
        }

        $isSentAlready = $this->throughTheEngine->isMoreThanIsLeft(what: GivenBack::onCancellation($canceled['id']), order: $canceled, stored: $stored, isWrittenDown: false);
        $paid = !$isSentAlready && CustomerWalletWriter::write(
            customerId: $canceled['customer_id'],
            posting: $credit,
            origin: LedgerOrigin::order(id: $canceled['id'], by: $by),
        ) !== false;

        if ($paid && $payout !== null) {
            $this->payout->record(what: GivenBack::onCancellation($canceled['id']), order: $canceled, payout: $payout);
        }

        if ($paid) {
            // It is the customer's again. What the rule leaves to a person stays held until that person gives it back.
            $this->moneyHeld->take(order: $canceled, amount: $stored);
            $this->creditNotes->afterMoneyWasGivenBack($canceled['id']);
            $this->owed->afterTheWalletWasPaid(order: $canceled, stored: $stored);
        }

        $this->record(order: $canceled, statusBefore: $statusBefore, credit: $credit, paid: $paid, channel: $channel, courierId: $courierId);

        return new CancellationRefundOutcome(
            claimed: true,
            paid: $paid ? $credit->credit : 0.0,
            owed: $paid ? 0.0 : $credit->credit,
        );
    }

    /**
     * Whether cancelling this order now would pay its customer back, for a screen that asks before anybody moves the order.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public function wouldPayBack(array|ArrayAccess $order): bool
    {
        return $this->storedAmountOwedOn(order: $order, payout: $this->shareOfTheOriginalPayments($order)) > 0.0;
    }

    /**
     * What it would pay back, in the money the order is printed in: what the payments still hold where they are of that money, or what is
     * stored as the money in force prints it. Call it within the order's currency.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public function worthInTheMoneyInForce(array|ArrayAccess $order): float
    {
        $payout = $this->shareOfTheOriginalPayments($order);

        return strcasecmp((string) ($payout['currency'] ?? ''), (string) getCurrencyCode()) === 0
            ? (float) $payout['amount']
            : (float) usdToDefaultCurrency(amount: $this->storedAmountOwedOn(order: $order, payout: $payout));
    }

    /**
     * What is owed in the amounts the order is stored in, and nothing where the rule leaves the order to a person, where the order holds
     * nothing any more, or where an earlier cancellation has paid it back.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     * @param array{currency: ?string, amount: ?string, parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null $payout
     */
    private function storedAmountOwedOn(array|ArrayAccess $order, ?array $payout, bool $isAgreed = false): float
    {
        $stored = $payout === null
            ? self::storedAmountFor(order: $order, isAgreed: $isAgreed)
            : Money::sum(array_column($payout['parts'], 'stored'))->toFloat();

        return $stored <= 0.0 || $this->alreadyGivenBack->forOrder($order) !== null ? 0.0 : $stored;
    }

    /**
     * The credit this cancellation owes the wallet, or null when it owes nothing.
     *
     * @param array{currency: ?string, amount: ?string, parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null $payout
     */
    private function creditOwedOn(Order $order, ?array $payout, float $stored): ?WalletPosting
    {
        return $stored <= 0.0 ? null : $this->wallet->posting(
            payout: $payout,
            order: $order,
            stored: $stored,
            asToday: fn (float $storedFigure): WalletPosting => $this->whatTheStoredAmountIsWorth(order: $order, stored: $storedFigure),
        );
    }

    /**
     * What the payments of the order still hold of what the CUSTOMER ACTUALLY PAID, or null when that is not the payout's to decide (D1-10,
     * criterion 4): while either of its two switches is off, which is how it ships, and for an order it has no payment to work from.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     * @return array{currency: ?string, amount: ?string, parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null
     */
    private function shareOfTheOriginalPayments(array|ArrayAccess $order, bool $isAgreed = false): ?array
    {
        return !$isAgreed && !WhenACancellationRefundsTheWallet::pays($order) ? null : $this->payout->onCancellation(
            order: $order,
            onlyTheWallets: !$isAgreed && WhenACancellationRefundsTheWallet::givesBackOnlyWhatTheWalletPaid($order),
            storedToday: static fn (): float => self::storedAmountFor(order: $order, isAgreed: $isAgreed),
        );
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed> $order */
    private static function storedAmountFor(array|ArrayAccess $order, bool $isAgreed): float
    {
        return $isAgreed ? WhatAnOrderStillHolds::of($order)->inAll : WhenACancellationRefundsTheWallet::storedAmountFor($order);
    }

    /**
     * What a stored amount is worth to the wallet where no payment says otherwise.
     *
     * Exactly itself, for every order a checkout took: that is the figure that was taken. A counter sale is worth what its till debited for it,
     * which is the figure cancelling one has always credited and is the till's to say ({@see HowATillCountsASale::takenFromTheWalletFor()}).
     */
    private function whatTheStoredAmountIsWorth(Order $order, float $stored): WalletPosting
    {
        $taken = WhenACancellationRefundsTheWallet::isACounterSaleFromTheWallet($order)
            ? HowATillCountsASale::takenFromTheWalletFor(stored: $stored)
            : $stored;

        return WalletPosting::givingBackWhatWasTaken(amount: $taken, reference: WhenACancellationRefundsTheWallet::referenceFor($order));
    }

    /**
     * The audit line: who cancelled the order, through which channel, and what that paid the customer or left them owed.
     *
     * The market is the ORDER'S and not the request's, because a panel serves no storefront and a trail six markets share would otherwise
     * file a Kuwaiti order's refund under none of them.
     */
    private function record(Order $order, string $statusBefore, WalletPosting $credit, bool $paid, string $channel, ?int $courierId): void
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
                'delivery_man_id' => $courierId,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
            country: $order[OrderStorefrontSnapshot::COLUMN] ?: null,
        );
    }
}
