<?php

namespace App\Services\Fulfillment;

use App\Models\Order;
use App\Services\AuditLogger;
use App\Services\Staff\SensitiveAdminAction;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Support\Facades\DB;

/**
 * An operator moving `orders.payment_status` by hand, carried out so that it cannot happen untraceably (G-14).
 *
 * **Who may move this column, and which way.** Four surfaces write it. Three of them belong to the SHOP and may only ever move it towards
 * `paid` -- `Vendor\Order\OrderController::updatePaymentStatus`, `RestAPI\v2\seller\OrderController::update_payment_status` and the two
 * writers in `RestAPI\v3\seller\OrderController` each refuse to put a paid order back
 * ({@see \Tests\Feature\Fulfillment\APaidOrderIsNotPutBackToUnpaidTest}, which is where that table is driven). The fourth is the ADMIN
 * panel, and it is the only surface that can take a recorded payment back out of the record.
 *
 * **That power stays, and the reason is not symmetry.** A payment marked in error is a real thing that happens -- an offline transfer
 * credited to the wrong order, a gateway note read twice -- and the person who has to correct it is the operator. Removing the admin's
 * half would leave the platform with a column it can write and never unwrite, and the correction would be made in the database instead,
 * where nothing at all records it. So the answer to "may an operator un-pay an order" is yes, and the answer to "may they do it
 * untraceably" is no. This class is the second half.
 *
 * **What an un-paid order costs** is measured in that same test, in the two places that read the column and act on it: the customer's
 * digital download is refused outright, and a third-party courier is dispatched to collect the whole amount in cash on an order already
 * paid by card. Both are reasons the change needs a name against it, not reasons to forbid it.
 *
 * **The line is written whatever the switch says; only the REFUSAL is switched.** This is `performMoneyAction()`'s trade and not a new
 * one: `AuditLogger::record()` swallows a failure because a missing note is better than a correction an operator cannot make, and
 * `gcc.staff.sensitive_actions.money_required` turns that round for anybody who would rather refuse. With it on, the write and its line
 * are one transaction and a line that cannot be written takes the status change back with it.
 *
 * **A write that changes nothing records nothing.** Both panels answer `status_change_successfully` to a request posting the word the
 * order already holds, and the trail exists to say who DECIDED something; a line reading "paid to paid" is noise in a trail somebody reads
 * to answer a question.
 */
final class OrderPaymentStatusByHand
{
    /** Money the platform now says it received where it did not before. */
    public const RECORDED = 'order.payment_recorded_by_hand';

    /** Money the platform had on record and no longer says it received: the one direction only the panel can take. */
    public const UNRECORDED = 'order.payment_unrecorded_by_hand';

    public function __construct(
        private readonly SensitiveAdminAction $sensitive,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Carry out one change of an order's payment status and record it.
     *
     * The caller bounds the word first -- both panels refuse anything that is not one of `Order::PAYMENT_STATUSES` before they reach here
     * -- so `$to` is one of the two, and which of the two decides which way the money went.
     *
     * @template TResult
     * @param object|array<string, mixed> $order the order as the screen read it, BEFORE the write
     * @param callable(): TResult $write the write itself
     * @param array{type: string, id: int|string|null, name: ?string}|null $by who does it, at a door that signs nobody in to a guard
     * @return TResult
     *
     * @throws \App\Exceptions\AuditLineNotWrittenException when the line could not be written and the operator has asked to be refused
     */
    public function change(object|array $order, string $to, callable $write, ?array $by = null): mixed
    {
        $from = (string) ($order['payment_status'] ?? '');

        if ($from === $to) {
            return $write();
        }

        // The transaction is this class's own and not `performMoneyAction()`'s, because that one opens none while the refusal is off: the
        // write and its line are atomic on every installation, and only whether a missing line may STOP them follows the switch.
        return $this->sensitive->performMoneyAction(fn (): mixed => DB::transaction(function () use ($order, $from, $to, $write, $by): mixed {
            $result = $write();

            $this->record(
                order: $order,
                action: $to === Order::PAYMENT_STATUSES[0] ? self::RECORDED : self::UNRECORDED,
                before: ['payment_status' => $from],
                after: ['payment_status' => $to],
                by: $by,
            );

            return $result;
        }));
    }

    /**
     * Everything still open on an order, the balance of an edit with it, written as received: the act the administration confirms a transfer
     * with, and the one a rider writes the cash with. The row is held while it is read, so two of them at once add a balance only once.
     *
     * @param array{type: string, id: int|string|null, name: ?string}|null $by who does it, at a door that signs nobody in to a guard
     * @return bool false where nothing was open any more
     */
    public function receiveAll(int|string $orderId, string $note, ?array $by = null, ?string $balancePaidBy = null): bool
    {
        return $this->sensitive->performMoneyAction(fn (): bool => DB::transaction(function () use ($orderId, $note, $by, $balancePaidBy): bool {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $edit = $order->latestEditHistory?->order_due_amount > 0 ? $order->latestEditHistory : null;
            $balance = (float) $order['edit_due_amount'];
            $isTheBalanceOpen = $balance > 0 || $edit?->order_due_payment_status === 'unpaid';

            if ($order['payment_status'] === 'paid' && !$isTheBalanceOpen) {
                return false;
            }

            $before = ['payment_status' => $order['payment_status']] + ($balance > 0 ? ['edit_due_amount' => $balance] : []);
            $order->update([
                'order_amount' => $order['order_amount'] + $balance,
                'payment_status' => 'paid',
                'edit_due_amount' => 0,
            ]);
            $edit?->update([
                'order_due_payment_status' => 'paid',
                'order_due_payment_method' => $edit->order_due_payment_method ?? $balancePaidBy,
                'order_due_transaction_ref' => '',
                'order_due_payment_note' => $note,
            ]);
            $this->record(
                order: $order,
                action: self::RECORDED,
                before: $before,
                after: ['payment_status' => 'paid'] + ($balance > 0 ? ['edit_due_amount' => 0] : []),
                by: $by,
            );
            // Whoever carries the order waited for this.
            DB::afterCommit(static fn () => app(FulfillmentHooks::class)->orderChanged(orderId: $order['id'], changes: ['payment_status' => 'paid']));

            return true;
        }));
    }

    /**
     * The audit line of one hand-made payment change: who moved it, which way, on whose order, and in which market.
     *
     * `before` and `after` are the column's two words rather than a figure, because that is what moved. The amount is in the context as
     * what the change is ABOUT -- the sum the platform now does or does not say it received -- and the payment method with it, since an
     * offline transfer and a captured card are corrected for different reasons.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array{type: string, id: int|string|null, name: ?string}|null $by
     */
    private function record(object|array $order, string $action, array $before, array $after, ?array $by): void
    {
        $this->audit->record(
            action: $action,
            subject: ['type' => 'order', 'id' => $order['id']],
            before: $before,
            after: $after,
            context: array_filter([
                'order_amount' => isset($order['order_amount']) ? (float) $order['order_amount'] : null,
                'payment_method' => $order['payment_method'] ?? null,
                'order_status' => $order['order_status'] ?? null,
                'customer_id' => $order['customer_id'] ?? null,
                'seller_id' => $order['seller_id'] ?? null,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
            country: $this->marketOfTheOrder($order),
            actor: $by,
        );
    }

    /**
     * The market the order was placed in, or null for an order that names none.
     *
     * The ORDER'S and not the request's: a panel request is bound to no storefront on purpose -- an administrator sees every country --
     * so without this the line of a Kuwaiti order would be filed under no market, in a trail six markets share.
     */
    private function marketOfTheOrder(object|array $order): ?string
    {
        $market = is_array($order)
            ? ($order[OrderStorefrontSnapshot::COLUMN] ?? null)
            : ($order->{OrderStorefrontSnapshot::COLUMN} ?? null);

        return $market === null || $market === '' ? null : (string) $market;
    }
}
