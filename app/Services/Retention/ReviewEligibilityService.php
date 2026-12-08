<?php

namespace App\Services\Retention;

use App\Models\Order;
use App\Models\OrderDetail;
use Illuminate\Support\Facades\Schema;

/**
 * May this customer review this product against this order? (Phase 2.4)
 *
 * Neither review endpoint asked. `product_id` and `order_id` arrived from the client and were
 * written straight to the row, so any signed-in customer could post a review for any product,
 * attributed to any order id — including orders that were never theirs. On a pharmacy catalogue
 * that is not a cosmetic problem: ratings are what customers use to choose between medicines.
 *
 * The rule is deliberately the narrow one: the order must belong to the customer, and the product
 * must be a line on it. It does **not** require a particular delivery status, because when a store
 * opens reviews is a policy decision this code has no business inventing — and adding a status rule
 * could silently stop legitimate customers reviewing.
 *
 * The review of the COURIER who delivered an order is a second question with the same shape, and it
 * is answered here too ({@see self::customersPaidOrder()}), because the three screens that ask it
 * each read the order by `customer_id` alone (A2-10).
 */
class ReviewEligibilityService
{
    public function customerMayReview(int|string|null $customerId, int|string|null $orderId, int|string|null $productId): bool
    {
        if (!$customerId || !$orderId || !$productId) {
            return false;
        }

        if (!Schema::hasTable('orders') || !Schema::hasTable('order_details')) {
            return false;
        }

        $ownsOrder = Order::where('id', $orderId)
            ->ownedByCustomer(customerId: $customerId)
            ->exists();

        if (!$ownsOrder) {
            return false;
        }

        return OrderDetail::where('order_id', $orderId)
            ->where('product_id', $productId)
            ->exists();
    }

    /**
     * The customer's own paid order, which is what a review of its courier is allowed against.
     *
     * Read by `customer_id` and `payment_status` alone, as the three screens that review a courier did, a GUEST's paid order of the same
     * id answered as the customer's own: a guest checkout keeps an id from `guest_users`' own auto-increment counter, whose floor is 1
     * exactly as the customers' is. So a signed-in customer could read, write and change the review of a courier who had delivered a
     * stranger's order, and the courier's rating carried it.
     */
    public function customersPaidOrder(int|string|null $customerId, int|string|null $orderId): ?Order
    {
        if (!$customerId || !$orderId) {
            return null;
        }

        return Order::where('id', $orderId)
            ->ownedByCustomer(customerId: $customerId)
            ->where('payment_status', 'paid')
            ->first();
    }
}
