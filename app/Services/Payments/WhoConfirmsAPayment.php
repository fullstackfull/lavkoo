<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Services\Fulfillment\OrderPaymentStatusByHand;

/**
 * Whether the shop or the rider who hands an order over may write that its money is in (the owner's decision 3).
 *
 * The cash of a cash-on-delivery order, and a balance the customer chose to pay in cash, are in their hands, so they may. A transfer, a card
 * and a balance paid by either are seen only by the gateway or by the administration, so everybody else waits for them. Every door that writes
 * `payment_status` or a paid balance asks here; the panel of the administration is the one that does not have to.
 */
final class WhoConfirmsAPayment
{
    private const CASH = 'cash_on_delivery';

    private const TRANSFER = 'offline_payment';

    public function __construct(private readonly OrderPaymentStatusByHand $byHand)
    {
    }

    /** What the refused shop or rider is told. */
    public static function waitForTheAdministration(): string
    {
        return translate('the_administration_confirms_this_payment_please_wait_for_it');
    }

    public static function refusal(Order $order): ?string
    {
        if ($order->payment_method === self::CASH) {
            return null;
        }

        return $order->payment_status !== 'paid' || self::hasABalanceThatIsNotCash(order: $order) ? self::waitForTheAdministration() : null;
    }

    /** What a shop or a rider is told where a delivery waits for its money: they can record cash, and nothing but cash. */
    public static function toldOutsideTheOffice(string $refusalKey, ?string $paymentMethod): string
    {
        return $paymentMethod === self::CASH ? translate($refusalKey) : self::waitForTheAdministration();
    }

    /** What an edit left to pay, while the customer has not chosen to pay it in cash. */
    public static function hasABalanceThatIsNotCash(Order $order): bool
    {
        return $order->payment_method !== self::CASH
            && (float) $order->edit_due_amount > 0
            && $order->latestEditHistory?->order_due_payment_method !== self::CASH;
    }

    /** The customer said they transferred the balance: turned to cash by the shop, the claim would vanish before the administration saw it. */
    public static function aTransferOfTheBalanceWaits(Order $order): bool
    {
        return (float) $order->edit_due_amount > 0 && $order->latestEditHistory?->order_due_payment_method === self::TRANSFER;
    }

    /**
     * The cash a shop says it received, written with the name of who said it. There is no way back to unpaid from here.
     *
     * @template TResult
     * @param callable(): TResult $write
     * @param array{type: string, id: int|string|null, name: ?string}|null $by who says it, at a door that signs nobody in to a guard
     * @return TResult
     */
    public function recordPaid(Order $order, callable $write, ?array $by = null): mixed
    {
        return $this->byHand->change(order: $order, to: Order::PAYMENT_STATUSES[0], write: $write, by: $by);
    }

    /** @param array{type: string, id: int|string|null, name: ?string}|null $by who says it, at a door that signs nobody in to a guard */
    public function recordAllThatWasOpen(int|string $orderId, string $note, ?array $by = null): bool
    {
        return $this->byHand->receiveAll(orderId: $orderId, note: $note, by: $by, balancePaidBy: self::CASH);
    }
}
