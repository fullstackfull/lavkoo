<?php

namespace App\Services\Refund;

use App\Contracts\Repositories\OrderStatusHistoryRepositoryInterface;
use App\Models\Order;
use App\Services\OrderStatusHistoryService;
use App\Utils\OrderManager;

/** A customer calls off their own order while nothing was done for it: the claim, the goods back on the shelf, and the line of its history. */
final readonly class CancellationByItsCustomer
{
    private const CANCELLED = 'canceled';

    public function __construct(
        private RefundClaims $claims,
        private OrderStatusHistoryService $history,
        private OrderStatusHistoryRepositoryInterface $histories,
    ) {
    }

    public function isPossible(Order $order): bool
    {
        return $order->order_status === 'pending' && $order->payment_method === 'cash_on_delivery';
    }

    public function cancel(Order $order, int|string $customerId): bool
    {
        if (!$this->claims->claimCancellationByItsCustomer($order->id)) {
            return false;
        }

        OrderManager::getStockUpdateOnOrderStatusChange($order, self::CANCELLED);
        $this->histories->add($this->history->getOrderHistoryData(orderId: $order->id, userId: $customerId, userType: 'customer', status: self::CANCELLED));
        OrderManager::removeOldStatusHistory(orderId: $order->id, orderStatus: self::CANCELLED);

        return true;
    }
}
