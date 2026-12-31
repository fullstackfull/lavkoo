<?php

namespace App\Services\Pos;

use App\Enums\LedgerActor;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderStatusHistory;
use App\Models\OrderTransaction;
use App\Services\Money\MoneyRules;
use App\Services\OrderStatusHistoryService;
use App\Services\Settlement\DeliverySettlement;
use App\Utils\OrderManager;

/**
 * What a sale over the counter leaves behind in the seller app, because its goods are in the customer's hand already.
 *
 * The till of the app writes such a sale as delivered (those of the panels write it pending, and a person says when it was handed over), so nobody moves it there later, and what that move books has to be booked with the sale: the settlement, the first
 * day of its returns, and the line that says who closed it when. The settlement and the thanks move money or stand in a report of it, so they wait for the
 * owner's word ({@see MoneyRules::A_SALE_HANDED_OVER_IS_BOOKED}); the other two always happen. Its stock is taken with its lines and its money by the till, so neither is touched here. A sale
 * at a till records no points on its lines, so the move credits none and neither does this. The customer is not told that the goods in their hand have arrived.
 */
final class GoodsHandedOver
{
    public function __construct(
        private readonly DeliverySettlement        $settlement,
        private readonly OrderStatusHistoryService $history,
    ) {
    }

    /** Called in the transaction of the sale, after its rows and their currency are written. */
    public function book(int|string $orderId, LedgerActor $by): void
    {
        $order = Order::query()->findOrFail($orderId);

        // A sale from a wallet that is owed to its shop has been settled where that was recorded.
        if (self::isBooked() && !OrderTransaction::query()->where('order_id', $order->id)->exists()) {
            $this->settlement->settle(order: $order, receivedBy: $by->value);
        }

        OrderDetail::query()->where('order_id', $order->id)->whereNull('refund_started_at')->update(['refund_started_at' => now()]);
        OrderStatusHistory::query()->create($this->history->getOrderHistoryData(
            orderId: $order->id,
            userId: $by === LedgerActor::Seller ? $order->seller_id : 0,
            userType: $by->value,
            status: $order->order_status,
        ));
    }

    /** The thanks for who brought this customer, paid once on their first order that was delivered. Called when the sale is committed. */
    public function thankWhoBroughtTheCustomer(int|string $orderId, int|string $customerId): void
    {
        if (self::isBooked() && (int) $customerId !== 0) {
            OrderManager::generateReferBonusForFirstOrder(orderId: $orderId);
        }
    }

    private static function isBooked(): bool
    {
        return MoneyRules::isOn(rule: MoneyRules::A_SALE_HANDED_OVER_IS_BOOKED);
    }
}
