<?php

namespace Tests\Support\Concurrency;

use App\Models\Order;
use App\Models\SellerWallet;
use App\Services\Settlement\DeliverySettlement;

/**
 * What a worker process does in the race over the books a delivery moves (tests/Feature/Concurrency/SettlementConcurrencyTest.php).
 *
 * Two shapes, so the race measures the fix against the defect in the same conditions rather than against a memory of it. `deltas` is the
 * settlement as it is now: {@see DeliverySettlement}, one transaction whose wallet writes are `column = column + ?`. `totals` is the shape
 * both copies of it had -- read the wallet, work the new total out in PHP, write the whole figure back -- reproduced here over the one
 * column a delivery of a shop's order credits, with the pause held between the read and the write.
 */
final class SettlementOperations
{
    /**
     * @param array{order_id: int, shape?: string, hold_microseconds?: int} $args
     * @return array{settled: string}
     */
    public static function settleADelivery(array $args): array
    {
        $order = Order::find($args['order_id']);

        if ($order === null) {
            return ['settled' => 'no_such_order'];
        }

        ($args['shape'] ?? 'deltas') === 'deltas'
            ? self::settleAsOneAddition($order, (int) ($args['hold_microseconds'] ?? 0))
            : self::settleAsATotalWorkedOutInPhp($order, (int) ($args['hold_microseconds'] ?? 0));

        return ['settled' => 'yes'];
    }

    private static function settleAsOneAddition(Order $order, int $holdMicroseconds): void
    {
        usleep($holdMicroseconds);

        app(DeliverySettlement::class)->settle(order: $order, receivedBy: 'admin');
    }

    /** The read-compute-write this branch replaced, over `seller_wallets.total_earning`, which is what a shop's delivery credits. */
    private static function settleAsATotalWorkedOutInPhp(Order $order, int $holdMicroseconds): void
    {
        $summary = getOrderSummary(order: $order);
        $orderAmount = $summary['subtotal'] - $summary['total_discount_on_product'] - $order['discount_amount'];

        $wallet = SellerWallet::query()->where('seller_id', $order['seller_id'])->first();

        usleep($holdMicroseconds);

        $wallet->total_earning += ($orderAmount - $order['admin_commission']) + $summary['total_tax'];
        $wallet->save();
    }
}
