<?php

namespace App\Traits;

use App\Events\OrderEditDuePaymentEvent;
use App\Events\OrderEditEvent;
use App\Exceptions\GatewayNotConfirmedForMarketException;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentNamesNoCurrencyException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Exceptions\StorefrontPaymentMethodNotOfferedException;
use App\Exceptions\StorefrontPaymentNotSupportedException;
use App\Exceptions\WalletDebitRefusedException;
use App\Library\Payer;
use App\Library\Payment as PaymentInfo;
use App\Library\Receiver;
use App\Services\Identity\GuestIdentifier;
use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Marketplace\Batches\BatchesFollowTheStock;
use App\Services\Marketplace\Batches\StockCause;
use App\Services\Wallet\MarketBalanceReader;
use App\Models\Cart;
use App\Models\CartShipping;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderDetailsRewards;
use App\Models\OrderEditHistory;
use App\Models\OrderTransaction;
use App\Models\Product;
use App\Models\ReturnShipment;
use App\Models\Seller;
use App\Models\ShippingMethod;
use App\Models\ShippingType;
use App\Models\User;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Fulfillment\FulfillmentOrderGuard;
use App\Services\Loyalty\PointsRecordedOnTheLines;
use App\Services\Marketplace\InventoryService;
use App\Services\Marketplace\RestockBudget;
use App\Services\Coupon\CouponOfAPlacedOrder;
use App\Services\DiscountShares\OrderDiscountShares;
use App\Services\Marketplace\TheLedgerFollowsAnEdit;
use App\Services\Profiles\Commission\CommissionLines;
use App\Services\Marketplace\WhatAnOrderIsCharged;
use App\Services\OrderEditService;
use App\Services\Orders\BundleDiscountOfALine;
use App\Services\Payments\Doors\StartAtTheDoor;
use App\Services\Payments\DueOfAnEditedOrder;
use App\Services\Payments\GatewayCurrencySupport;
use App\Services\Payments\PaymentMethodsOnTheRoute;
use App\Services\Payments\WhatAPaymentCovered;
use App\Services\Settlement\MoneyHeldUntilDelivery;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Wholesale\WholesaleOfAnOrder;
use App\Utils\CartManager;
use App\Utils\Helpers;
use App\Utils\OrderManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\TaxModule\app\Models\OrderTax;
use Modules\TaxModule\app\Traits\VatTaxManagement;

trait OrderEditManager
{
    use VatTaxManagement, Payment;

    public static function calculateTotalCouponAmount(object|array $order = [], object|array $editedOrder = []): array
    {
        $coupon = app(CouponOfAPlacedOrder::class)->on(
            order: $order,
            editedLines: collect($editedOrder)->values()->all(),
            deliveryCharge: (float) self::getEditOrderTotalShippingCost(order: $order, editedOrder: $editedOrder),
        );

        return [
            'status' => $coupon['discount'] > 0,
            'discount' => $coupon['discount'],
            'coupon_type' => $coupon['type'],
            'coupon_code' => $coupon['code'],
            'coupon_bearer' => $coupon['bearer'],
            'total_cart_amount' => collect($editedOrder)->sum(static fn (mixed $line): float => ($line['price'] - $line['discount']) * $line['qty']),
        ];
    }

    public static function checkFreeDeliveryOrderAmountArray(object|array $request = [], object|array $order = [], object|array $editedOrder = [], object|array $data = []): array
    {
        return app(StorefrontCurrency::class)->withinOrder(order: $order, callback: fn (): array => self::freeDeliveryOrderAmountArrayInOrderMoney(request: $request, order: $order, editedOrder: $editedOrder, data: $data));
    }

    private static function freeDeliveryOrderAmountArrayInOrderMoney(object|array $request = [], object|array $order = [], object|array $editedOrder = [], object|array $data = []): array
    {
        $freeDeliveryData = [
            'amount' => 0, // free delivery amount
            'percentage' => 0, // completed percentage
            'amount_need' => 0, // need amount for free delivery
            'shipping_cost_saved' => 0,
        ];

        $freeDeliveryData['status'] = (int)(getWebConfig(name: 'free_delivery_status') ?? 0);
        $freeDeliveryData['responsibility'] = (string)getWebConfig(name: 'free_delivery_responsibility');
        $freeDeliveryOverAmount = (float)getWebConfig(name: 'free_delivery_over_amount');
        $freeDeliveryOverAmountSeller = (float)getWebConfig(name: 'free_delivery_over_amount_seller');

        if ($freeDeliveryData['status'] && !empty($editedOrder)) {
            if ($order['seller_is'] == 'admin') {
                $freeDeliveryData['amount'] = $freeDeliveryOverAmount;
                $freeDeliveryData['status'] = $freeDeliveryOverAmount > 0 ? 1 : 0;
            } else {
                $seller = Seller::where('id', $order['seller_id'])->first();
                $freeDeliveryData['status'] = $seller->free_delivery_status ?? 0;

                if ($freeDeliveryData['responsibility'] == 'admin') {
                    $freeDeliveryData['amount'] = $freeDeliveryOverAmountSeller;
                    $freeDeliveryData['status'] = $freeDeliveryOverAmountSeller > 0 ? 1 : 0;
                }

                if ($freeDeliveryData['responsibility'] == 'seller' && $freeDeliveryData['status'] == 1) {
                    $freeDeliveryData['amount'] = $seller->free_delivery_over_amount;
                    $freeDeliveryData['status'] = $seller->free_delivery_over_amount > 0 ? 1 : 0;
                }
            }

            $amount = self::calculateGrandTotalWithoutShippingCharge(editedOrder: $editedOrder);
            $freeDeliveryData['amount_need'] = $freeDeliveryData['amount'] - $amount;
            $freeDeliveryData['percentage'] = ($freeDeliveryData['amount'] > 0) && $amount > 0 && ($freeDeliveryData['amount'] >= $amount) ? number_format(($amount / $freeDeliveryData['amount']) * 100) : 100;
            if ($freeDeliveryData['status'] == 1 && $freeDeliveryData['percentage'] == 100) {
                $freeDeliveryData['shipping_cost_saved'] = self::getEditOrderTotalShippingCost(order: $order, editedOrder: $editedOrder);
            }
        }

        return $freeDeliveryData;
    }

    public static function calculateGrandTotalWithoutShippingCharge($editedOrder): float|int
    {
        $total = 0;
        if (!empty($editedOrder)) {
            foreach ($editedOrder as $item) {
                $total += ($item['price'] - $item['discount']) * $item['qty'];
            }
        }
        return $total;
    }

    public static function getEditOrderTotalShippingCost($order, $editedOrder): float|int
    {
        return app(StorefrontCurrency::class)->withinOrder(order: $order, callback: fn (): float|int => self::editOrderTotalShippingCostInOrderMoney(order: $order, editedOrder: $editedOrder));
    }

    private static function editOrderTotalShippingCostInOrderMoney($order, $editedOrder): float|int
    {
        $shippingMethod = getWebConfig(name: 'shipping_method');
        $adminShipping = ShippingType::where('seller_id', 0)->first();

        $shippingType = '';
        if ($shippingMethod == 'inhouse_shipping') {
            $shippingType = isset($adminShipping) ? $adminShipping->shipping_type : 'order_wise';
        } else if ($shippingMethod == 'sellerwise_shipping') {
            if ($order['seller_is'] == 'admin') {
                $shippingType = isset($adminShipping) ? $adminShipping->shipping_type : 'order_wise';
            } else {
                $sellerShipping = ShippingType::where('seller_id', $order['seller_id'])->first();
                $shippingType = isset($sellerShipping) ? $sellerShipping->shipping_type : 'order_wise';
            }
        }

        $shippingCost = 0;
        if ($shippingType == 'order_wise') {
            $shippingCost = ShippingMethod::where('id', $order['shipping_method_id'])->first()?->cost ?? $order['shipping_cost'];
        } else {
            foreach ($editedOrder as $item) {
                $shippingCost += $item['product_type'] == 'physical' ? CartManager::get_shipping_cost_for_product_category_wise((is_array($item['active_product']) ? collect($item['active_product']) : $item['active_product']), $item['qty']) : 0;
            }
        }
        return $shippingCost;
    }


    public function addAndUpdateProductsInOrderDetails(object|array $order = [], object|array $editedOrder = [], object|array $taxSummary = []): void
    {
        if (empty($order) || empty($editedOrder)) {
            return;
        }
        $lockedLines = $this->lockTheLinesThisEditGivesBack($order);
        $moved = [];
        foreach (collect($order->details ?? []) as $detail) {
            $units = $this->adjustProductStock($detail['product_id'] ?? null, $detail['variant'] ?? null, $this->unitsThisEditMayGiveBack($detail, $lockedLines), 'increment');
            $moved[$detail['product_id']] = ($moved[$detail['product_id']] ?? 0) + $units;
        }
        // A line without a product is kept as it is, with its rewards: it is never written, and it counts in the total the rewards are shared over.
        $linesWithoutProduct = collect($order->details ?? [])->filter(fn ($detail) => empty($detail['product_id']));
        $keepIds = $linesWithoutProduct->pluck('id')->all();
        $totalPrice = $linesWithoutProduct->sum(fn ($detail) => $detail['price'] * $detail['qty'] - $detail['discount']);
        $rewardsData = [];
        $taxList = collect($taxSummary['applied_tax_cart_list'] ?? []);
        $now = Carbon::now();

        foreach ($editedOrder as $item) {
            $productId = $item['product_id'] ?? null;
            $variant = $item['variant'] ?? null;

            if (!$productId) {continue;}

            // The list holds arrays. Read as an object's property, the amount was never there, and every line of an edited order was saved with no tax
            // while the order itself went on stating it.
            $appliedTaxAmount = $taxList
                ->where('product_id', $productId)
                ->firstWhere('variant', $variant)['applied_tax_amount'] ?? 0;

            $detail = OrderDetail::updateOrCreate(
                [
                    'order_id' => $order->id,
                    'product_id' => $productId,
                    'variant' => $variant,
                ],
                [
                    'seller_id' => $item['seller_id'] ?? null,
                    'digital_file_after_sell' => $item['digital_file_after_sell'] ?? null,
                    'product_details' => $item['product_details'] ?? null,
                    'qty' => $item['qty'],
                    'price' => $item['price'],
                    'tax' => $appliedTaxAmount,
                    'discount' => ($item['discount'] ?? 0) * ($item['qty'] ?? 0),
                    'tax_model' => $item['tax_model'] ?? 'exclude',
                    'delivery_status' => $item['delivery_status'] ?? 'pending',
                    'payment_status' => $item['payment_status'] ?? 'unpaid',
                    'shipping_method_id' => $item['shipping_method_id'] ?? null,
                    'variation' => $item['variation'] ?? null,
                    'discount_type' => $item['discount_type'] ?? null,
                    'is_stock_decreased' => $item['is_stock_decreased'] ?? 1,
                    'refund_request' => $item['refund_request'] ?? 0,
                    'refund_started_at' => $item['refund_started_at'] ?? $now,
                    'updated_at' => $now,
                ] + BundleDiscountOfALine::toRecord(discount: (float) ($item[BundleDiscountOfALine::COLUMN] ?? 0))
            );

            app(WholesaleOfAnOrder::class)->recordAnEdit(orderId: $order->id, orderDetailsId: $detail->id, editedLine: $item);

            $keepIds[] = $detail->id;
            $finalAmount = (($item['price'] ?? 0) - ($item['discount'] ?? 0)) * ($item['qty'] ?? 0);
            $totalPrice += $finalAmount;

            $rewardsData[] = [
                'order_id' => $order->id,
                'product_id' => $productId,
                'order_details_id' => $detail->id,
                'price' => $finalAmount,
                'coupon_code' => $order?->coupon_code ?? null,
                'coupon_discount' => $order?->discount_amount ?? 0,
            ];
        }

        if (!empty($keepIds)) {
            OrderDetailsRewards::where('order_id', $order->id)->whereNotIn('order_details_id', $keepIds)->delete();
            OrderDetail::where('order_id', $order->id)->whereNotIn('id', $keepIds)->delete();
            app(WholesaleOfAnOrder::class)->forgetTheLinesThatWent(orderId: $order->id, keptLines: $keepIds);
        }

        $linesNow = OrderDetail::where('order_id', $order->id)->get();
        // An edited line is live for all of its units, those a return had put back among them.
        app(RestockBudget::class)->beginANewRoundOf($linesNow->modelKeys(), [ReturnShipment::STATUS_RESTOCKED]);
        foreach ($linesNow as $detail) {
            $units = $this->adjustProductStock($detail['product_id'] ?? null, $detail['variant'] ?? null, (int)($detail['qty'] ?? 0), 'decrement');
            $moved[$detail['product_id']] = ($moved[$detail['product_id']] ?? 0) + $units;
        }
        foreach (array_filter($moved, static fn (int $units): bool => $units === 0) as $productId => $units) {
            // One kind of it was changed for another: the product holds what it held, and its batches do not.
            app(BatchesFollowTheStock::class)->follow(productId: (int) $productId, cause: StockCause::order(orderId: $order->id));
        }
        foreach (array_filter($moved) as $productId => $units) {
            app(InventoryService::class)->recordWhatAnEditMoved(productId: (int) $productId, orderId: $order->id, units: $units);
        }
        $this->syncOrderDetailsRewards(rewardsData: $rewardsData, totalPrice: $totalPrice);
        if (PointsRecordedOnTheLines::areInForce()) {
            app(PointsRecordedOnTheLines::class)->record(orderId: $order->id, surface: 'order_edited');
        }

        // An edit adds lines to an order that is already stamped, and updateOrCreate writes no currency on a
        // line it creates: an edited order ended with some lines naming the currency the order was sold in and
        // some naming nothing. The order's own record is the source here as everywhere else, and only a line
        // that carries no currency yet is written, so the lines the edit kept are left exactly as they are.
        // Its tax rows are written again and its lines' shares of the coupon with them, so they are stamped too.
        app(OrderStorefrontSnapshot::class)->stampTheRowsOfASale(orderId: $order->id);
    }

    private function syncOrderDetailsRewards(array $rewardsData, float $totalPrice): void
    {
        if (!empty($rewardsData)) {
            foreach ($rewardsData as $reward) {
                OrderManager::addOrderDetailsRewardData(
                    orderId: $reward['order_id'],
                    productId: $reward['product_id'],
                    orderDetailsId: $reward['order_details_id'],
                    price: $reward['price'],
                    totalPrice: $totalPrice,
                    couponCode: $reward['coupon_code'],
                    couponDiscount: $reward['coupon_discount'],
                );
            }
        }
    }

    /**
     * The order's lines, locked for the rest of the edit's transaction before any budget is read.
     *
     * The other three writers of this shelf lock the line they are about to spend from before they read the
     * budget, so a return receipt cannot spend the same units between the reading and the write; this one
     * read the budget unlocked, so a receipt racing an edit could put the same unit back twice.
     *
     * ALL of them, in id order, and before the first product row is locked: `adjustProductStock` holds each
     * product lock until the edit's own transaction commits, so locking a line after a product would let an
     * edit hold a product another writer wants while waiting for a line that writer holds. Taking every line
     * first means this writer never waits for a line while holding a product.
     *
     * That ordering is DEFENSIVE rather than demonstrated-necessary, and the difference is worth the words:
     * `RestockBudgetConcurrencyTest::test_four_order_edits_and_a_receipt_on_two_lines_deadlock_no_process` runs
     * four processes against a receipt and reports no 1213 victim, and inverting the order here produced no
     * deadlock either, in three runs of the same case. Showing the difference would need a hold between the
     * receipt's line lock and its product lock, which is a delay in production code for a measurement.
     *
     * The rows it read are RETURNED rather than discarded, because the lock serialises two edits without telling
     * the second one anything: the order and its lines were loaded from the request before any lock was taken, so
     * the second edit holds a copy of a line the first has already given back and deleted. Measured, four
     * processes on one order: the shelf reached 17 units where 13 had ever left it. One locking read answers both
     * questions -- is the line still there, and is its claim still taken -- so there is no second round trip.
     *
     * @return array<int|string, object> the line rows as they are NOW, keyed by id: a line that is no longer there is absent
     */
    private function lockTheLinesThisEditGivesBack(object|array $order): array
    {
        $lineIds = collect($order->details ?? [])->pluck('id')->filter()->sort()->values()->all();

        if ($lineIds === []) {
            return [];
        }

        return DB::table('order_details')->whereIn('id', $lineIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id')->all();
    }

    /**
     * How many of a line's units this edit may put back on the shelf.
     *
     * The fourth writer of an order line's stock, reached from the order edit screen by eight controllers.
     * It gave every current line's units back unconditionally before rebuilding the lines, so a line whose
     * goods had already come back was given back a second time; then it asked a question of its own, "is the
     * line's claim still taken?", which a PARTIAL return answers 1 -- only the receipt that completes a line
     * takes the claim -- so all three units of a line with one unit already back were put on the shelf.
     *
     * Two questions, and each writer of this shelf asks both the same way: `is_stock_decreased` is the CLAIM
     * (0 means the line's units are on the shelf already -- a received return, a cancellation, a restore by
     * the order status writer -- and giving them back again puts units there that never left), and
     * RestockBudget is how many of the claimed units are still off it. Re-taking, below, is unbounded on
     * purpose: an edited line is live for all of its units again, which is OrderManager's rule too.
     *
     * BOTH ARE ASKED OF THE LOCKED ROW and not of the copy the request arrived with. The line this writer is
     * handed came from a controller's own load, before the lock, so between that load and the lock another edit
     * of the same order can have given the units back and DELETED the line -- the claim says 1 in a copy of a
     * row that is gone, and `RestockBudget` reads `return_shipments`, which knows nothing about a line being
     * deleted. Measured before this was closed: two edits of one order put 15 units on a shelf that 13 had left,
     * and four processes reached 17. A line the locking read no longer finds gives back nothing, because its
     * units have already been accounted for by whoever removed it.
     *
     * @param array<int|string, object> $lockedLines the order's lines as they are now, keyed by id
     */
    private function unitsThisEditMayGiveBack(object|array $detail, array $lockedLines = []): int
    {
        $lineId = $detail['id'] ?? null;
        $line = $lineId === null ? null : ($lockedLines[$lineId] ?? null);

        // An EMPTY locked set is the deleted-line case and not an absent lock: the only way this writer locks
        // nothing is an order whose lines carry no ids, and such a line is not in the set either way.
        if ($lineId !== null && $line === null) {
            return 0;
        }

        if ((int) ($line->is_stock_decreased ?? $detail['is_stock_decreased'] ?? 1) !== 1) {
            return 0;
        }

        return app(RestockBudget::class)->unspentUnitsOf(
            orderDetailsId: $lineId,
            lineQuantity: $line->qty ?? $detail['qty'] ?? 0,
        );
    }

    /** @return int the units the shelf gained, below nothing for the ones it lost: it stops at nothing, so that is not always what was asked */
    private function adjustProductStock(?int $productId, ?string $variant, int $qty, string $mode): int
    {
        if (!$productId || !$qty) {return 0;}

        // Lock the product row and change stock atomically. The old unlocked read-modify-write
        // (current_stock +/- qty from a stale Product::find) lost concurrent updates when two order
        // edits touched the same product, and the decrement branch could drive stock negative.
        return DB::transaction(function () use ($productId, $variant, $qty, $mode): int {
            $product = Product::where('id', $productId)->lockForUpdate()->first();
            if (!$product) {return 0;}

            // The options keep their own keys: see OrderManager::getStockUpdateOnOrderStatusChange.
            $variationData = [];
            foreach (json_decode($product['variation'], true) ?? [] as $key => $var) {
                if ($variant !== null && $variant === ($var['type'] ?? null)) {
                    // Floored on the way down for the same reason current_stock is below: an out-of-band
                    // stock edit between the sale and the edit drove the variant's quantity negative.
                    $var['qty'] = $mode === 'increment' ? ($var['qty'] ?? 0) + $qty : max(0, ($var['qty'] ?? 0) - $qty);
                }
                $variationData[$key] = $var;
            }
            Product::where('id', $product['id'])->update(['variation' => json_encode($variationData)]);

            if ($mode === 'increment') {
                Product::where('id', $product['id'])->increment('current_stock', $qty);
            } else {
                $taken = Product::where('id', $product['id'])->where('current_stock', '>=', $qty)->decrement('current_stock', $qty);
                if ($taken === 0) {
                    Product::where('id', $product['id'])->update(['current_stock' => 0]);
                }
            }

            return (int) Product::where('id', $product['id'])->value('current_stock') - (int) $product['current_stock'];
        });
    }

    /** The pages and the routes that print the summary's total read it from a refused summary too: it names the total the order holds, since nothing was priced. */
    private function getRefusedEditOrderSummary(object|array $order, string $message): array
    {
        return ['status' => 'error', 'message' => $message, 'order_amount' => $order['order_amount'] ?? 0];
    }

    public function generateEditOrderSummary(object|array $request = [], object|array $order = [], object|array $editedOrder = [], object|array $data = []): array
    {
        if (!app(OrderEditService::class)->areEditedLinesAllowedOnOrder(order: $order, editedLines: $editedOrder)) {
            return $this->getRefusedEditOrderSummary(order: $order, message: translate('Product_is_unavailable'));
        }

        $linesWithoutProductRefusal = app(OrderEditService::class)->getRefusalOfLinesWithoutProduct(order: $order, editedLines: $editedOrder);
        if ($linesWithoutProductRefusal !== null) {
            return $this->getRefusedEditOrderSummary(order: $order, message: $linesWithoutProductRefusal);
        }

        $productList = Product::whereIn('id', collect($editedOrder)->pluck('product_id')->toArray())->get();

        foreach ($editedOrder as $details) {
            // A line without a product takes no stock: the edit keeps it as it is.
            if (empty($details['product_id'])) {
                continue;
            }

            $product = json_decode($details['product_details'] ?? '', true);
            $activeProduct = $productList?->firstWhere('id', $details['product_id']) ?? $product;
            $currentStock = max(0, $activeProduct['current_stock']);
            $variations = is_array($activeProduct['variation']) ? $activeProduct['variation'] : json_decode($activeProduct['variation'], true);
            $firstVariation = collect($variations)->first(function ($variation) use ($details) {
                return $variation['type'] == $details['variant'];
            });

            if ($details['variant'] && $firstVariation) {
                $currentStock = $firstVariation['qty'] ?? 0;
            }

            $checkDetails = collect($order?->details)?->where('product_id', $activeProduct['id'])->firstWhere('variant', $details['variant']);
            if ($checkDetails) {
                $currentStock += $checkDetails['qty'] ?? 1;
            }

            if ($currentStock <= 0) {
                return $this->getRefusedEditOrderSummary(order: $order, message: translate('out_of_stock'));
            }
        }

        $shippingCost = self::getEditOrderTotalShippingCost(order: $order, editedOrder: $editedOrder);
        $couponSummary = self::calculateTotalCouponAmount(order: $order, editedOrder: $editedOrder);
        $freeDeliveryOverAmount = self::checkFreeDeliveryOrderAmountArray(request: $request, order: $order, editedOrder: $editedOrder);
        $referralDiscount = $this->recordedReferralDiscountOfTheEdit(order: $order, couponSummary: $couponSummary);
        $orderAmount = $couponSummary['total_cart_amount'] - $couponSummary['discount'] + $shippingCost - ($referralDiscount ?? 0);

        $isShippingFree = 0;
        if ($freeDeliveryOverAmount['status'] && $freeDeliveryOverAmount['shipping_cost_saved'] > 0 && $couponSummary['coupon_type'] != 'free_delivery') {
            $isShippingFree = 1;
            $orderAmount = ($orderAmount - $freeDeliveryOverAmount['shipping_cost_saved']);
        }

        $data += [
            'shipping_cost' => $shippingCost,
            'order_amount' => $orderAmount,
            'is_shipping_free' => $isShippingFree || ($couponSummary['coupon_type'] == 'free_delivery' ?? false),
            'coupon_discount' => $couponSummary['discount'] ?? 0,
            'refer_and_earn_discount' => $referralDiscount ?? $order['refer_and_earn_discount'] ?? 0,
            'free_delivery_discount' => $isShippingFree || ($couponSummary['coupon_type'] == 'free_delivery') ? $shippingCost : 0,
        ];

        $taxSummary = self::calculateEditOrderTaxAmount(order: $order, editedOrder: $editedOrder, couponSummary: $couponSummary, data: $data);

        $orderAmount += $taxSummary['total_tax_amount'];

        $orderDueAmount = 0;
        $orderReturnAmount = 0;
        $initOrderAmount = $order['order_amount'];
        $covered = app(WhatAPaymentCovered::class)->ofAnOrderThatCostsMore(order: $order);
        $isShortAndCheaper = $covered !== null && $orderAmount < $initOrderAmount;
        if ($isShortAndCheaper) {
            $initOrderAmount = max($covered, $orderAmount);
        }

        if ($initOrderAmount > $orderAmount) {
            $orderReturnAmount = $initOrderAmount - $orderAmount;
        }

        if ($initOrderAmount < $orderAmount) {
            $orderDueAmount = $orderAmount - $initOrderAmount;
        }

        $taxConfig = self::getTaxSystemTypeOfOrder(order: $order);

        $orderArray = [
            'discount_amount' => $couponSummary['discount'] ?? 0,
            'discount_type' => ($couponSummary['discount'] ?? 0) <= 0 ? null : 'coupon_discount',
            'coupon_code' => $couponSummary['coupon_code'],
            // What an order without a coupon says, because the column takes no null.
            'coupon_discount_bearer' => $couponSummary['coupon_bearer'] ?? 'inhouse',
            'tax_type' => $taxConfig['SystemTaxVatType'],
            'tax_model' => $taxConfig['is_included'] ? 'include' : 'exclude',
            'admin_commission' => $this->commissionOfTheEditedOrder(
                order: $order,
                editedOrder: $editedOrder,
                totalCartAmount: $couponSummary['total_cart_amount'] - $this->couponOffTheGoodsOfARecordedOrder(order: $order, couponSummary: $couponSummary),
            ),

            'edit_due_amount' => $orderDueAmount,
            'edit_return_amount' => $orderReturnAmount,
            'total_tax_amount' => $taxSummary['total_tax_amount'],

            'shipping_cost' => $shippingCost,
            'extra_discount' => $isShippingFree ? $freeDeliveryOverAmount['shipping_cost_saved'] : 0,
            'extra_discount_type' => $isShippingFree ? 'free_shipping_over_order_amount' : null,
            'free_delivery_bearer' => $isShippingFree ? $freeDeliveryOverAmount['responsibility'] : null,
            'is_shipping_free' => $isShippingFree,
            'edited_status' => 1,
            'updated_at' => Carbon::now(),
        ];

        if ($isShortAndCheaper) {
            $orderArray['order_amount'] = $initOrderAmount;
            $orderArray += $covered >= $orderAmount ? ['payment_status' => 'paid'] : [];
        }

        if ($referralDiscount !== null) {
            $orderArray['refer_and_earn_discount'] = $referralDiscount;
        }

        if ($order['payment_method'] == 'cash_on_delivery') {
            $orderDueAmount = 0;
            $orderReturnAmount = 0;

            $orderArray['order_amount'] = $orderAmount;
            $orderArray['init_order_amount'] = $orderAmount;
            $orderArray['edit_due_amount'] = $orderDueAmount;
            $orderArray['edit_return_amount'] = $orderReturnAmount;
        }

        if (collect($editedOrder)->where('product_type', 'physical')->count() <= 0) {
            $orderArray['delivery_man_id'] = null;
            $orderArray['deliveryman_assigned_at'] = null;
            $orderArray['deliveryman_charge'] = 0;
        }

        return [
            'status' => 'success',
            'message' => translate('Order_Amount_Calculation_Success'),
            'order_data' => $orderArray,
            'order_amount' => $orderAmount,
            'edit_due_amount' => $orderDueAmount,
            'order_return_amount' => $orderReturnAmount,
            'tax_summary' => $taxSummary,
            'coupon_summary' => $couponSummary,
        ];
    }

    /**
     * What the marketplace charges on the order as it now stands, worked out in the currency the order was sold in, which decides to how many decimals it
     * is kept (d:146). The panel an order is edited from trades in the platform's own money, and asked there the commission of a dinar order lost its fils:
     * 0.917 when the order was placed, 0.92 once its seller had saved it again unchanged.
     *
     * Where a commission rule charged a line it goes on charging it: an edit used to put the percentage of the seller back in its place.
     */
    private function commissionOfTheEditedOrder(object|array $order, object|array $editedOrder, int|float $totalCartAmount): float
    {
        $byTheRules = app(WhatAnOrderIsCharged::class)->whenItIsEdited(order: $order, editedLines: $editedOrder, paidForTheGoods: $totalCartAmount);
        if ($byTheRules !== null) {
            return $byTheRules;
        }

        $commission = app(StorefrontCurrency::class)->withinOrderCurrency(
            order: $order,
            callback: fn (): int|string => Helpers::seller_sales_commission($order['seller_is'], $order['seller_id'], $totalCartAmount),
        );

        return (float) str_replace(',', '', (string) $commission);
    }

    /**
     * An order whose discounts are recorded is charged its commission on what the customer paid for the goods, in the wallet and line by line, when it is edited
     * as when it was placed. One that is not is charged as an edit always charged it.
     *
     * @param array<string, mixed> $couponSummary
     */
    private function couponOffTheGoodsOfARecordedOrder(object|array $order, array $couponSummary): float
    {
        return $couponSummary['coupon_type'] !== 'free_delivery' && app(OrderDiscountShares::class)->areRecordedOf(orderId: $order['id'])
            ? (float) $couponSummary['discount']
            : 0.0;
    }

    /**
     * An order with its referral discount on record keeps it through an edit, up to what is left to pay for the goods. The shop is paid that discount by the
     * platform, so it has to be off what the customer pays. Null for any other order: an edit has always let the discount go there, and goes on doing so.
     *
     * @param array<string, mixed> $couponSummary
     */
    private function recordedReferralDiscountOfTheEdit(object|array $order, array $couponSummary): ?float
    {
        if (!app(OrderDiscountShares::class)->isTheReferralRecordedOf(orderId: $order['id'])) {
            return null;
        }

        $goods = $couponSummary['total_cart_amount'] - $this->couponOffTheGoodsOfARecordedOrder(order: $order, couponSummary: $couponSummary);

        return min((float) $order['refer_and_earn_discount'], max(0.0, $goods));
    }

    public function checkEditOrderMinimumOrderAmount(object|array $order = [], int|float|null $totalCartAmount = 0, object|array $data = []): array
    {
        return app(StorefrontCurrency::class)->withinOrder(order: $order, callback: fn (): array => $this->minimumOrderAmountOfEditInOrderMoney(order: $order, totalCartAmount: $totalCartAmount, data: $data));
    }

    private function minimumOrderAmountOfEditInOrderMoney(object|array $order = [], int|float|null $totalCartAmount = 0, object|array $data = []): array
    {
        $status = 'success';
        $amount = 0;
        $message = translate('Minimum_Order_Amount_Requirement_Completed');
        $minimumOrderAmount = 0;

        if (getWebConfig(name: 'minimum_order_amount_status') ?? 0) {
            if ($order['seller_is'] == 'admin') {
                $minimumOrderAmount = getWebConfig(name: 'minimum_order_amount');
                $shopIdentity = getInHouseShopConfig(key: 'name');
            } else {
                $seller = Seller::with(['shop'])->where('id', $order['seller_id'])->first();
                $shopIdentity = $seller?->shop?->name ?? '';
                $minimumOrderAmount = (getWebConfig(name: 'minimum_order_amount_by_seller') ?? 0) ? ($seller?->minimum_order_amount ?? 0) : 0;
            }

            $status = $minimumOrderAmount > $totalCartAmount ? 'error' : 'success';
            $amount = $amount + $totalCartAmount;
            if ($minimumOrderAmount > $totalCartAmount) {
                $status = 'error';
                if (isset($data['order_request_from']) && $data['order_request_from'] == 'app') {
                    $message = translate('Please_complete_minimum_Order_Amount') . ' ' . translate('for') . ' ' . $shopIdentity;
                } elseif (isset($data['order_request_from']) && $data['order_request_from'] == 'panel') {
                    $message = translate('Minimum_order_amount') . ' ' . setCurrencySymbol(amount: usdToDefaultCurrency(amount: $minimumOrderAmount)) . ' ' . translate('for') . ' ' . $shopIdentity;
                } else {
                    $message = translate('Please_Complete_Minimum_Order_Amount_Requirement');
                }
            }
        }

        return [
            'minimum_order_amount' => $minimumOrderAmount ?? 0,
            'amount' => $amount ? floatval($amount) : 0,
            'status' => $status,
            'message' => $message,
        ];
    }

    /**
     * The page's rule for offering the edit (OrderEditService::checkIsOrderEditable), asked of the writer too: the routes of the vendor panel and of
     * the seller app take any order of the seller, whatever its page would offer. An edit that does not say it is the admin's is held to the sellers' rule.
     *
     * @return array{status: bool, message: string}
     */
    private function checkOrderIsEditableByTheEditor(object $order, object|array $data): array
    {
        $order->loadMissing(['details', 'latestEditHistory']);

        return app(OrderEditService::class)->checkIsOrderEditable(order: $order, type: ($data['edit_by'] ?? null) === 'admin' ? 'admin' : 'vendor');
    }

    public function generateEditOrder(object|array $request = [], object|array $order = [], object|array $editedOrder = [], object|array $data = []): array
    {
        // Admin panel, vendor panel and seller API all save an edit through here. A provider-owned line cannot be
        // edited (see FulfillmentOrderGuard::editBlockedReason), and this must hold before anything is written.
        $providerBlock = app(FulfillmentOrderGuard::class)->editBlockedReason(orderId: (int) $order['id'], editedLines: $editedOrder);
        if ($providerBlock !== null) {
            return ['status' => 'error', 'message' => $providerBlock];
        }

        // Nor can an order the page does not offer the edit for (its status, its type, only digital products, the sellers' switch, an unpaid offline payment).
        $editable = $this->checkOrderIsEditableByTheEditor(order: $order, data: $data);
        if (!$editable['status']) {
            return ['status' => 'error', 'message' => $editable['message']];
        }

        $editOrderSummary = $this->generateEditOrderSummary(request: $request, order: $order, editedOrder: $editedOrder, data: $data);

        if ($editOrderSummary['status'] != 'success') {
            return [
                'status' => $editOrderSummary['status'],
                'message' => $editOrderSummary['message'],
            ];
        }

        $orderData = $editOrderSummary['order_data'];
        $couponSummary = $editOrderSummary['coupon_summary'];

        $minimumOrderAmount = $this->checkEditOrderMinimumOrderAmount(order: $order, totalCartAmount: $couponSummary['total_cart_amount'], data: $data);
        if ($minimumOrderAmount['status'] == 'error') {
            return [
                'status' => $minimumOrderAmount['status'],
                'message' => $minimumOrderAmount['message'],
            ];
        }

        if (!$order['is_guest']) {
            $customer = User::where('id', $order['customer_id'])->first();
            $detailsRewards = OrderDetailsRewards::where(['order_id' => $order->id, 'reward_delivered' => 1])->get();
            $loyaltyPointReward = $detailsRewards->where('reward_type', 'loyalty_point')?->sum('reward_amount') ?? 0;
            if ($customer && app(MarketBalanceReader::class)->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $customer, orderId: $order['id']) < $loyaltyPointReward) {
                return [
                    'status' => 'error',
                    'message' => translate('This order cannot be modified because ')
                        . number_format($loyaltyPointReward, 2) .
                        translate(' loyalty points have already been redeemed.') . ' ' . translate('Need the redeemed points before making any changes to the order.'),
                ];
            }
        }

        DB::transaction(function () use ($order, $editedOrder, $editOrderSummary, $data) {
            $this->writeEditedOrder(order: $order, editedOrder: $editedOrder, editOrderSummary: $editOrderSummary, data: $data);
            DB::afterCommit(fn () => $this->dispatchOrderEditNotifications(order: $order, data: $data));
        });

        return [
            'status' => 'success',
            'message' => translate('Order_Edit_Successfully'),
        ];
    }

    /** Every write of a saved edit, for the caller to make as one: an edit that fails halfway must leave the order, its lines, its stock and its records as they were. */
    private function writeEditedOrder(object $order, object|array $editedOrder, array $editOrderSummary, object|array $data): void
    {
        $orderData = $editOrderSummary['order_data'];
        $taxConfig = self::getTaxSystemTypeOfOrder(order: $order);
        OrderTax::where('order_id', $order['id'])->where('tax_for', 'tax_for_orders')->delete();
        self::updateEditOrderTaxAmount(order: $order, taxConfig: $taxConfig, taxSummary: $editOrderSummary['tax_summary']);

        Order::where('id', $order->id)->update($orderData);

        self::addAndUpdateProductsInOrderDetails(order: $order, editedOrder: $editedOrder, taxSummary: $editOrderSummary['tax_summary']);

        $edit = OrderEditHistory::create([
            'order_id' => $order['id'],
            'edit_by' => $data['edit_by'],
            'edited_user_id' => $data['edited_user_id'],
            'edited_user_name' => $data['edited_user_name'],
            'order_amount' => $editOrderSummary['order_amount'],
            'order_due_amount' => $editOrderSummary['edit_due_amount'],
            'order_due_payment_status' => $editOrderSummary['edit_due_amount'] > 0 ? 'unpaid' : '',
            'order_return_amount' => $editOrderSummary['order_return_amount'],
            'order_return_payment_status' => $editOrderSummary['order_return_amount'] > 0 ? 'pending' : '',
        ]);

        OrderTransaction::where([
            'order_id' => $order['id'],
            'seller_is' => $order['seller_is'],
            'seller_id' => $order['seller_id']
        ])->update([
            'order_amount' => $editOrderSummary['order_amount'],
            'seller_amount' => $editOrderSummary['order_amount'] - $orderData['admin_commission'],
            'admin_commission' => $orderData['admin_commission'],
            'delivery_charge' => $orderData['shipping_cost'] - $orderData['extra_discount'],
            'tax' => $orderData['total_tax_amount'],
        ]);

        app(OrderDiscountShares::class)->recordAnEdit(orderId: $order['id']);
        app(TheLedgerFollowsAnEdit::class)->record(orderId: $order['id'], editId: $edit->id);
        app(CommissionLines::class)->afterAnEdit(orderId: $order['id'], editId: $edit->id);
    }

    /** Sent once the edit is committed: a listener, or a queued job, that ran before it would read an order that is not edited yet, or never will be. */
    private function dispatchOrderEditNotifications(object $order, object|array $data): void
    {
        $orderEditNotificationEvent = OrderManager::getEditOrderNotificationInfo(
            vendorType: $order['seller_is'],
            vendorId: $order['seller_id'],
            order: $order,
            data: $data,
            customer: $order['customer'],
        );

        foreach ($orderEditNotificationEvent as $orderEditEvent) {
            if (!empty($orderEditEvent)) {
                event(new OrderEditEvent(notification: $orderEditEvent['notificationData']));
            }
        }
    }

    public function updateEditOrderTaxAmount(object|array $request = [], object|array $order = [], object|array|null $taxConfig = [], object|array $taxSummary = []): void
    {
        $appliedTaxAmount = 0;
        $appliedTaxRate = 0;
        foreach ($taxSummary['applied_tax_cart_list'] as $cartItem) {
            $appliedTaxAmount = collect($taxSummary['applied_tax_cart_list'])->sum('applied_tax_amount') ?? 0;
            foreach ($cartItem['applied_tax_ids'] as $taxItem) {
                if ($taxItem) {
                    $appliedTaxRate += $taxItem['tax_rate'];
                }
            }
        }

        foreach ($taxSummary['applied_tax_cart_list'] as $cartItem) {
            foreach ($cartItem['applied_tax_ids'] as $taxItem) {
                if ($taxItem) {
                    OrderManager::getAddOrderTaxDetails(
                        systemTaxVat: $taxConfig['SystemTaxVat'],
                        taxRate: $taxItem,
                        orderId: $order['id'],
                        data: [
                            'tax_amount' => ($appliedTaxAmount > 0 && $appliedTaxRate > 0) ? ($appliedTaxAmount * $taxItem['tax_rate']) / $appliedTaxRate : 0,
                            'before_tax_amount' => $taxSummary['order_amount_with_tax'] - $taxSummary['total_tax_amount'],
                            'after_tax_amount' => $taxSummary['order_amount_with_tax'],
                            'quantity' => $cartItem['quantity'],
                            'seller_id' => $order['seller_id'],
                            'seller_type' => $order['seller_is'],
                        ]
                    );
                }
            }
        }

        $appliedShippingTaxAmount = 0;
        $appliedShippingTaxRate = 0;
        foreach ($taxSummary['applied_tax_cart_list'] as $cartItem) {
            $appliedShippingTaxAmount = collect($taxSummary['applied_tax_cart_list'])->sum('applied_shipping_cost_tax') ?? 0;
            foreach ($cartItem['applied_shipping_cost_tax_ids'] as $taxIdGroup) {
                foreach ($taxIdGroup['tax_ids'] as $taxId) {
                    $taxItem = $taxConfig['taxVats']->firstWhere('id', $taxId);
                    if ($taxItem) {
                        $appliedShippingTaxRate += $taxItem['tax_rate'];
                    }
                }
            }
        }

        foreach (collect($taxSummary['applied_tax_cart_list'])->pluck('applied_shipping_cost_tax_ids')->toArray() as $taxGroups) {
            foreach ($taxGroups as $taxGroup) {
                foreach ($taxGroup['tax_ids'] as $taxId) {
                    $taxItem = $taxConfig['taxVats']->firstWhere('id', $taxId);
                    if ($taxItem) {
                        OrderManager::getAddOrderTaxDetails(
                            systemTaxVat: $taxConfig['SystemTaxVat'],
                            taxRate: $taxItem,
                            orderId: $order['id'],
                            data: [
                                'tax_amount' => ($appliedShippingTaxAmount > 0 && $appliedShippingTaxRate > 0) ? ($appliedShippingTaxAmount * $taxItem['tax_rate']) / $appliedShippingTaxRate : 0,
                                'before_tax_amount' => $taxSummary['order_amount_with_tax'] - $taxSummary['total_tax_amount'],
                                'after_tax_amount' => $taxSummary['order_amount_with_tax'],
                                'quantity' => 0,
                                'seller_id' => $order['seller_id'],
                                'seller_type' => $order['seller_is'],
                            ],
                            taxOn: $taxGroup['name'],
                        );
                    }
                }
            }
        }
    }

    public function calculateEditOrderTaxAmount(object|array $request = [], object|array $order = [], object|array $editedOrder = [], object|array $couponSummary = [], object|array $data = []): array
    {
        $taxConfig = self::getTaxSystemTypeOfOrder(order: $order);

        $totalDiscountOnProduct = 0;
        if ($data['is_shipping_free'] == 1) {
            $totalDiscountOnProduct += $data['coupon_discount'] + $data['refer_and_earn_discount'];
        } else {
            $totalDiscountOnProduct += $data['coupon_discount'] + $data['free_delivery_discount'] + $data['refer_and_earn_discount'];
        }

        $totalDiscountProductPrice = 0;
        $totalApplicableShippingAmount = 0;
        foreach ($editedOrder as $editedItem) {
            $currentProductDiscountedPrice = ($editedItem['price'] - $editedItem['discount']) * $editedItem['qty'];
            $totalDiscountProductPrice += $currentProductDiscountedPrice;
            $totalApplicableShippingAmount += $editedItem['product_type'] == 'digital' ? 0 : $currentProductDiscountedPrice;
        }

        $vendorWiseCartAppliedTax = 0;
        $data['applied_tax_cart_list'] = [];
        foreach ($editedOrder as $editedItem) {
            if ($editedItem['active_product']) {
                $totalDiscountPrice = ($editedItem['price'] - $editedItem['discount']) * $editedItem['qty'];
                $appliedDiscountAmount = $totalDiscountOnProduct > 0 ? ($totalDiscountOnProduct * $totalDiscountPrice) / $totalDiscountProductPrice : 0;
                // A line without a product keeps the tax the order stored for it, none: an edit of an order whose such line carries tax is refused.
                $appliedTaxAmount = empty($editedItem['product_id']) ? 0 : CartManager::getAppliedTaxAmount(
                    product: $editedItem['active_product'],
                    taxConfig: $taxConfig,
                    totalDiscountedPrice: $totalDiscountPrice,
                    appliedDiscountedAmount: $appliedDiscountAmount,
                );

                $appliedTaxIds = empty($editedItem['product_id']) ? [] : CartManager::getAppliedTaxIds(
                    product: $editedItem['active_product'],
                    taxConfig: $taxConfig
                );
                $appliedShippingTaxIds = CartManager::getAppliedShippingTaxIds(
                    taxConfig: $taxConfig,
                );
                $appliedShippingTaxAmount = CartManager::getAppliedShippingTaxAmount(
                    taxConfig: $taxConfig,
                    totalShippingCost: $data['is_shipping_free'] == 1 ? $data['shipping_cost'] - $data['free_delivery_discount'] : $data['shipping_cost'],
                    totalDiscountedPrice: $totalDiscountPrice,
                    applicableShippingAmount: $totalApplicableShippingAmount,
                );

                $vendorWiseCartAppliedTax += $appliedTaxAmount;
                $vendorWiseCartAppliedTax += $editedItem['product_type'] == 'digital' ? 0 : $appliedShippingTaxAmount;
                $data['applied_tax_cart_list'][] = [
                    'product_id' => $editedItem['product_id'],
                    'variant' => $editedItem['variant'] ?? '',
                    'quantity' => $editedItem['qty'],
                    'price' => $editedItem['price'],
                    'discount' => $editedItem['discount'],
                    'seller_id' => $editedItem['seller_id'],
                    'seller_is' => $editedItem['seller_is'],
                    'discounted_price' => ($editedItem['price'] - $editedItem['discount']),
                    'total_discounted_price' => $totalDiscountPrice,
                    'applied_discounted_amount' => $appliedDiscountAmount,
                    'applied_tax_amount' => $appliedTaxAmount,
                    'applied_shipping_cost_tax' => $editedItem['product_type'] == 'digital' ? 0 : $appliedShippingTaxAmount,
                    'applied_tax_ids' => $appliedTaxIds,
                    'applied_shipping_cost_tax_ids' => $editedItem['product_type'] == 'digital' ? [] : $appliedShippingTaxIds,
                ];
            }
        }
        $data['total_tax_amount'] = $vendorWiseCartAppliedTax;
        $data['order_amount_with_tax'] = $data['order_amount'] + $vendorWiseCartAppliedTax;
        return $data;
    }

    /**
     * Pays the due of an edited order from the customer's own wallet, completely or not at all.
     *
     * The order row is locked and its due read again under the lock, so a second submission, or a concurrent one, finds nothing left
     * to pay and debits nothing. The debit, the order, its edit history and the admin wallet are written in one transaction: a debit
     * the wallet refuses leaves all of them as they were. Only the customer who owns the order may pay its due.
     *
     * @return array{status: bool, message: string}
     */
    public function payEditOrderDueByCustomerWallet(object|array $order, object|array $customer): array
    {
        try {
            return DB::transaction(function () use ($order, $customer) {
                $lockedOrder = Order::query()
                    ->where(['id' => $order['id'], 'customer_id' => $customer['id'], 'is_guest' => 0])
                    ->lockForUpdate()
                    ->first();
                if (!$lockedOrder) {
                    return ['status' => false, 'message' => translate('Order_not_found')];
                }

                $dueAmount = (float) $lockedOrder['edit_due_amount'];
                if ($dueAmount <= 0) {
                    return ['status' => false, 'message' => translate('No_due_amount_to_pay')];
                }
                // What an order sold in a country's own money still owes is paid from the wallet of that country or not from one.
                $isPayableFromAWallet = withinTheMarketOf(
                    market: $lockedOrder[OrderStorefrontSnapshot::COLUMN],
                    callback: static fn (): bool => app(StorefrontCurrency::class)->hasAWallet(),
                );
                if (!$isPayableFromAWallet) {
                    return ['status' => false, 'message' => translate('the_wallet_is_not_available_in_the_currency_of_this_storefront')];
                }
                if ((app(MarketBalanceReader::class)->forTheOrder(kind: MarketBalanceKind::Wallet, customer: User::query()->find($customer['id']), orderId: $lockedOrder['id']) ?? 0) < $dueAmount) {
                    return ['status' => false, 'message' => translate('Insufficient_wallet_balance')];
                }

                $debit = CustomerWalletWriter::write(
                    customerId: $customer['id'],
                    posting: HowAStoredFigureReachesTheWallet::posting(
                        path: HowAStoredFigureReachesTheWallet::ORDER_EDIT_DUE,
                        transactionType: 'due_payment_for_order',
                        storedFigure: $dueAmount,
                        reference: 'reduce_wallet_amount',
                        paymentData: ['payment_method' => 'wallet'],
                    ),
                    origin: LedgerOrigin::order(id: $lockedOrder['id']),
                );
                if ($debit === false) {
                    throw new WalletDebitRefusedException(customerId: $customer['id']);
                }

                app(MoneyHeldUntilDelivery::class)->add(order: $lockedOrder, amount: $dueAmount);
                OrderEditHistory::where('id', $lockedOrder->latestEditHistory?->id)->update([
                    'order_due_payment_status' => 'paid',
                    'order_due_payment_method' => 'wallet',
                ]);
                Order::where('id', $lockedOrder['id'])->update([
                    'edit_due_amount' => 0,
                    'order_amount' => $lockedOrder['order_amount'] + $dueAmount,
                    // The due of the edit is all that was paid now: an order whose first payment did not cover it waits on.
                    'payment_status' => app(WhatAPaymentCovered::class)->ofAnOrderThatCostsMore(order: $lockedOrder) === null ? 'paid' : $lockedOrder['payment_status'],
                ]);
                app(WhatAPaymentCovered::class)->ofADue(
                    orderId: $lockedOrder['id'],
                    due: $dueAmount,
                    paidBy: WhatAPaymentCovered::WALLET,
                    paymentId: $debit->getKey(),
                );

                return ['status' => true, 'message' => translate('Payment_Successful')];
            });
        } catch (WalletDebitRefusedException) {
            return ['status' => false, 'message' => translate('Insufficient_wallet_balance')];
        }
    }

    public function payEditOrderDueByDigitalPayment(object|array $request, object|array $order, object|array|string $customer): array
    {
        $guestId = session('guest_id') ?? app(GuestIdentifier::class)->idNamedByTheCaller($request->guest_id);
        $customerId = $customer == 'offline' ? $guestId : $customer['id'];
        $isGuest = $customer == 'offline' ? 1 : 0;
        $payerId = $customerId;

        /*
         * The same refusal as the payment start and the wallet top-up (D2-V1): the due amount goes out in the
         * customer's currency or the market's own, or not at all. Answered in this method's own shape -- a
         * status, a message and no link -- which both the website controller and the app controller
         * already read. `redirect_link` is spelled out rather than left out because both of them go on to
         * read that key.
         */
        $door = app(StartAtTheDoor::class);
        $currencyDecision = app(GatewayCurrencySupport::class)->decideForRequest($request);
        if (!$door->governs(request: $request) && $currencyDecision->refused()) {
            return [
                'status' => false,
                'message' => $currencyDecision->message(),
                'redirect_link' => null,
                // Named so the app controller can answer 403 rather than the 401 it gives a dead session:
                // the customer app clears the login token on ANY 401, so an ordinary refusal would sign
                // them out mid-payment (measured in the Flutter client; found by both reviewers).
                'refusal' => 'payment-currency',
            ];
        }

        if ($refusal = $door->refusalOfTheOrder(request: $request, order: $order)) {
            return ['status' => false, 'message' => $refusal->message, 'redirect_link' => null, 'refusal' => $refusal->code];
        }

        /*
         * And the ROUTE (D2-18, D2-V2), which is the question `PaymentMethodsOnTheRoute::refusalForOrder()` was written for and
         * which NOTHING asked. A route is the pair -- the market the goods leave and the country they arrive in -- and a rule an
         * operator types names only the destination, the amount and the shop, so a cross-border order may be paid only by the
         * methods its route allows. The six checkouts that MAKE an order each ask `refusalForCheckout()` from the cart; this is
         * the other shape, a payment started when the order already exists, so the route comes from the order's own record -- the
         * markets of its lines and the country of the address copy it keeps -- and not from a cart that has long since been
         * emptied. Without it a cross-border order's DUE payment could be taken by a gateway the same order's first payment was
         * refused, which is the same money crossing the same border by the method the route forbids.
         *
         * Dormant twice over: the switch ships off with an empty list and answers null before reading anything, and a LOCAL order
         * is never judged against the list even with the switch on -- every order this platform has taken is local, and a
         * deny-by-default list applied to local orders would refuse every payment there is.
         */
        $routeRefusal = app(PaymentMethodsOnTheRoute::class)->refusalForOrder(
            orderId: $order['id'] ?? null,
            method: (string) $request['payment_method'],
        );
        if ($routeRefusal !== null) {
            return [
                'status' => false,
                'message' => translate($routeRefusal),
                'redirect_link' => null,
                // The same name the currency refusal uses, for the same reason: the app controller answers 403 rather than the
                // 401 that would sign the customer out mid-payment.
                'refusal' => 'payment-method',
            ];
        }

        [$paymentAmount, $currency_code] = self::resolvePaymentAmount($order['edit_due_amount'], $request['payment_method'], $request);

        $additional_data = [
            'business_name' => getWebConfig(name: 'company_name'),
            // As PaymentController::getCustomerPaymentRequest() reads it: a shop with no `company_web_logo` row answered null
            // here, and indexing that was a 500 on the due payment of an order that was already placed.
            'business_logo' => getStorageImages(path: getWebConfig('company_web_logo'), type: 'shop'),
            'payment_mode' => $request->payment_platform ?? 'web',
            'payment_method' => $request['payment_method'],
            'order_id' => $order['id'],
            'order_due_payment_note' => $request['order_due_payment_note'] ?? '',
            'customer_id' => $customerId,
            'is_guest' => $isGuest,
            'order_amount' => $order['order_amount'] + $order['edit_due_amount'],
            DueOfAnEditedOrder::KEPT_WITH_A_PAYMENT_AS => (string) $order['edit_due_amount'],
            ...$door->toKeep($request),
        ];
        if ($request->payment_request_from === 'app') {
            $additional_data['payment_request_from'] = 'app';
        }

        if ($customer == 'offline') {
            $shippingAddress = (array)$order?->shipping_address_data;
            $payer = new Payer(
                ($shippingAddress['contact_person_name'] ?? 'Guest User'),
                ($shippingAddress['email'] ?? 'customer@example.com'),
                ($shippingAddress['phone'] ?? '000'),
                ''
            );
        } else {
            $payer = new Payer(
                name: "{$customer['f_name']} {$customer['l_name']}",
                email: $customer['email'],
                phone: $customer['phone'],
                address: ''
            );
        }

        $paymentInfo = new PaymentInfo(
            success_hook: 'customer_order_edit_pay_due_amount_success',
            failure_hook: 'customer_order_edit_pay_due_amount_failed',
            currency_code: $currency_code,
            payment_method: $request['payment_method'],
            payment_platform: $request['payment_platform'],
            payer_id: $payerId,
            receiver_id: '100',
            additional_data: $additional_data,
            payment_amount: $paymentAmount,
            external_redirect_link: $request['payment_platform'] === 'web' ? route('web-payment-success') : null,
            attribute: 'customer_order_edit_pay_due_amount',
            attribute_id: now()->timestamp
        );
        $receiverInfo = new Receiver('receiver_name', 'example.png');
        try {
            $redirectLink = $this->generate_link($payer, $paymentInfo, $receiverInfo);
        } catch (PaymentNamesNoCurrencyException|PaymentWayNotOfferedException|PaymentIsStillDecidedException $refusal) {
            return [
                'status' => false,
                'message' => $refusal->getMessage(),
                'redirect_link' => null,
                'refusal' => $refusal::CODE,
            ];
        } catch (InvalidArgumentException|StorefrontPaymentMethodNotOfferedException|StorefrontPaymentNotSupportedException|GatewayNotConfirmedForMarketException $refusal) {
            return ['status' => false, 'message' => $refusal->getMessage(), 'redirect_link' => null];
        } catch (\Exception $exception) {
            report($exception);

            return [
                'status' => false,
                'message' => translate('something_went_wrong'),
                'redirect_link' => null,
            ];
        }

        return [
            'status' => true,
            'redirect_link' => $redirectLink,
        ];
    }

    private function resolvePaymentAmount($amount, $paymentMethod, $request): array
    {
        $support = app(GatewayCurrencySupport::class);
        $currencyCode = app(StartAtTheDoor::class)->governs(request: $request)
            ? $support->customersCurrencyCode($request)
            : $support->decideForRequest($request)->chargedIn();

        return getWebConfig('currency_model') === 'multi_currency'
            ? [usdToAnotherCurrencyConverter(currencyCode: $currencyCode, amount: $amount), $currencyCode]
            : [$amount, $currencyCode];
    }

}
