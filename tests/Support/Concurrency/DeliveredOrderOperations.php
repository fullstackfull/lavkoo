<?php

namespace Tests\Support\Concurrency;

use App\Services\DeliveryManWalletService;
use App\Services\Refund\RefundClaims;
use Illuminate\Support\Facades\DB;

/**
 * What a worker process does in the race over the money a delivery pays (tests/Feature/Concurrency/DeliveredCreditConcurrencyTest.php).
 *
 * This is the shape all six screens that mark an order delivered share, in their own order: READ the order, refuse if it is already
 * delivered, then claim the move and pay the courier for it. The read is where they all used to decide, which is why they all paid twice --
 * two workers read `confirmed` before either wrote, and a read is not a claim.
 *
 * The pause sits between the read and the claim so that both workers have certainly passed the read-check before either claims. What the
 * race then measures is the claim: one conditional UPDATE of `orders.order_status`, which only one worker can win.
 *
 * tests/Feature/Wallet/ADeliveryPaysTheCourierOnceTest.php drives the six real handlers through this same pair, and
 * tests/Feature/Money/TheCourierIsPaidInOnePlaceTest.php holds each of them to calling it rather than working a balance out for itself.
 */
final class DeliveredOrderOperations
{
    use HoldsTheWalletLock;

    /**
     * @param array{order_id: int, seller_id?: int, hold_microseconds?: int, wallet_hold_microseconds?: int} $args
     * @return array{delivery: string}
     */
    public static function deliverAndPayTheCourier(array $args): array
    {
        self::pauseWhileHoldingTheWalletLock((int) ($args['wallet_hold_microseconds'] ?? 0));

        $order = DB::table('orders')->where('id', $args['order_id'])->first();

        if ($order === null || $order->order_status === 'delivered') {
            return ['delivery' => 'already_delivered'];
        }

        usleep((int) ($args['hold_microseconds'] ?? 0));

        if (!app(RefundClaims::class)->claimOrderStatus(orderId: $order->id, status: 'delivered')) {
            return ['delivery' => 'already_delivered'];
        }

        app(DeliveryManWalletService::class)->creditTheDelivery(
            deliveryManId: $order->delivery_man_id,
            chargeInBaseMoney: $order->deliveryman_charge,
            cashInHandInBaseMoney: $order->payment_method === 'cash_on_delivery' ? $order->order_amount : 0,
            creditedBy: 'seller',
            creditorId: $args['seller_id'] ?? 0,
        );

        return ['delivery' => 'paid'];
    }
}
