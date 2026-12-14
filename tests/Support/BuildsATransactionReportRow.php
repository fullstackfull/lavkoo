<?php

namespace Tests\Support;

use App\Models\Coupon;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderTransaction;
use App\Models\Seller;
use App\Models\Shop;
use App\Models\User;

/**
 * One settlement of the order-transaction report, built in memory with every relation the row builder reads already set.
 *
 * Nothing here needs a schema: what the two users of this fixture test is arithmetic and field names over rows that are already loaded,
 * and a database would only add a way for the measurement to be wrong. Both relations that the builder asks `isset()` about are set by
 * hand, because `isset($order->coupon)` LOADS a relation that is not set -- so leaving either alone is a query, and a null relation is the
 * honest shape of an order with no coupon and no deliveryman.
 *
 * Used by {@see \Tests\Feature\Reports\ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest}, which puts each row of the summary
 * document beside the column of the screen it totals, and by
 * {@see \Tests\Feature\Reports\TheVendorsSheetOfThisReportPrintsWhatItsScreenPrintsTest}, which puts the seller's spreadsheet beside
 * the same screen.
 */
trait BuildsATransactionReportRow
{
    protected function aTransaction(
        array $transaction = [],
        array $order = [],
        array $line = [],
        ?array $coupon = null,
        ?int $deliverymanOfSeller = null,
    ): OrderTransaction {
        $theOrder = (new Order())->forceFill(array_merge([
            'id' => 1,
            'is_guest' => 0,
            'seller_is' => 'seller',
            'order_amount' => 0,
            'shipping_cost' => 0,
            'edit_due_amount' => 0,
            'edit_return_amount' => 0,
            'deliveryman_charge' => 0,
            'delivery_man_id' => null,
            'delivery_type' => null,
            'discount_amount' => 0,
            'discount_type' => null,
            'extra_discount' => 0,
            'is_shipping_free' => 0,
            'coupon_discount_bearer' => 'inhouse',
            'free_delivery_bearer' => null,
            'refer_and_earn_discount' => 0,
            'shipping_responsibility' => 'sellerwise_shipping',
        ], $order));

        // Set by hand, both of them: `isset($order->coupon)` and `isset($order->deliveryMan)` LOAD a relation that is not set, so
        // leaving either alone is a query, and a null relation is the honest shape of an order with no coupon and no deliveryman.
        $theOrder->setRelation('coupon', $coupon === null ? null : (new Coupon())->forceFill($coupon));
        $theOrder->setRelation(
            'deliveryMan',
            $deliverymanOfSeller === null ? null : (new DeliveryMan())->forceFill(['seller_id' => $deliverymanOfSeller]),
        );

        $theTransaction = (new OrderTransaction())->forceFill(array_merge([
            'id' => 1,
            'order_id' => 1,
            'seller_is' => 'seller',
            'status' => 'disburse',
            'order_amount' => 0,
            'admin_commission' => 0,
            'delivery_charge' => 0,
            'tax' => 0,
            'delivered_by' => 'admin',
            'payment_method' => 'cash_on_delivery',
        ], $transaction));

        $theTransaction->setRelation('order', $theOrder);
        $theTransaction->setRelation('orderDetails', collect([
            (new OrderDetail())->forceFill(array_merge([
                'order_id' => 1,
                'order_details_sum_price' => 0,
                'order_details_sum_discount' => 0,
            ], $line)),
        ]));
        $theTransaction->setRelation('customer', (new User())->forceFill(['id' => 7, 'f_name' => 'A', 'l_name' => 'Reader']));
        $theTransaction->setRelation(
            'seller',
            (new Seller())->forceFill(['id' => 31])->setRelation('shop', (new Shop())->forceFill(['name' => 'A shop'])),
        );

        return $theTransaction;
    }
}
