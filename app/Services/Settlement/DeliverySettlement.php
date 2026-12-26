<?php

namespace App\Services\Settlement;

use App\Models\AdminWallet;
use App\Models\Order;
use App\Models\OrderEditHistory;
use App\Models\OrderTransaction;
use App\Models\SellerWallet;
use App\Models\Shop;
use App\Models\Transaction;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\WhoBoreTheDiscounts;
use App\Services\Marketplace\PlatformWalletChain;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Utils\OrderManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * What a delivered order moves in the platform's and the shop's books: one settlement, applied as one transaction.
 *
 * ## The one copy
 *
 * This existed twice. `OrderManager::getWalletManageOnOrderStatusChange()` was called by the seller APIs (v2 and v3, two methods) and
 * by the delivery man's own app; `OrderRepository::manageWalletOnOrderStatusChange()` by the admin panel and the vendor panel. The two
 * were the same ~260 lines with three differences, two of them records that disagreed about money: the panels wrote a
 * `referral_discount` expense row and the APIs wrote none, and the panels' `free_shipping_over_order_amount` row recorded the COUPON's
 * `discount_amount` where both wallets had moved `extra_discount`. Both are corrected here, in the direction the wallets themselves
 * say: the row records the figure that moved, and every screen records the referral discount the platform bears.
 *
 * ## Why deltas and not totals
 *
 * Every figure used to be written as a TOTAL worked out in PHP from an unheld read -- `$wallet->column += $figure; $wallet->save()` --
 * once per column group and outside any transaction. The claim on the move to delivered ({@see \App\Services\Refund\RefundClaims})
 * stops ONE order being settled twice, but two DIFFERENT orders of one shop delivered at the same instant each read the same balance
 * and each wrote its own total back, so one of the two credits was lost with no error anywhere. What is gathered here is the DELTA of
 * each column, and {@see WalletDeltas::applyTo()} applies it as `column = column + ?`, which two sessions can both apply. The whole
 * settlement -- both wallet rows, the order's transaction row and every expense row -- is one transaction, so a delivery that fails
 * halfway leaves the books as they were instead of a credit with no record or a record with no credit.
 */
final class DeliverySettlement
{
    /** The order is already delivered when its money is booked, so the settlement the database gives up for another one is made again. */
    private const ATTEMPTS_AGAINST_ANOTHER_DELIVERY = 5;

    public function settle(object|array $order, string $receivedBy): void
    {
        $order = Order::find($order['id']);
        $summary = getOrderSummary(order: $order);
        $paid = $order['order_amount'];
        if ($order->isACounterSale()) {
            $total = CounterSaleTotal::of(order: $order, summary: $summary);
            $paid = min($total->paid, $this->whatTheWalletGave(order: $order) ?? $total->paid);
            $summary['total_tax'] = $total->tax;
        }
        $orderAmount = $this->whatTheGoodsWereSoldFor(order: $order, summary: $summary, paid: $paid);
        $commission = $order['admin_commission'];
        $shippingModel = $order->shipping_responsibility;

        $this->makeTheWalletRowsExist(order: $order);

        DB::transaction(function () use ($order, $summary, $paid, $orderAmount, $commission, $shippingModel, $receivedBy): void {
            $platform = new WalletDeltas();
            $shop = new WalletDeltas();
            $expenses = [
                ...$this->whatACouponMoves(order: $order, shop: $shop),
                ...$this->whatASetMoves(order: $order, shop: $shop),
                ...$this->whatAReferralDiscountMoves(order: $order, shop: $shop),
                ...$this->whatFreeDeliveryMoves(order: $order, platform: $platform, shop: $shop),
            ];

            if ($order['seller_is'] == 'seller' && $shippingModel == 'sellerwise_shipping') {
                $shop->add('collected_cash', $this->cashDuesAlreadyPaid(order: $order));
            }

            $order['payment_method'] == 'cash_on_delivery' || $order['payment_method'] == 'offline_payment'
                ? $this->bookTheMoneyCollectedOnDelivery(
                    order: $order, summary: $summary, paid: $paid, orderAmount: $orderAmount, commission: $commission,
                    shippingModel: $shippingModel, receivedBy: $receivedBy, platform: $platform, shop: $shop,
                )
                : $this->bookTheMoneyAlreadyTaken(
                    order: $order, summary: $summary, orderAmount: $orderAmount, commission: $commission,
                    shippingModel: $shippingModel, platform: $platform, shop: $shop,
                );

            $platform->applyTo($this->platformsRow(order: $order));
            $shop->applyTo($this->shopsRow(order: $order));

            foreach ($expenses as $expense) {
                Transaction::query()->create($expense);
            }

            app(OrderStorefrontSnapshot::class)->stampMoneyRows(table: 'transactions', orderId: $order['id']);
        }, attempts: self::ATTEMPTS_AGAINST_ANOTHER_DELIVERY);
    }

    /**
     * The worth of the goods in this order, before the commission and with neither tax nor delivery in it.
     *
     * The cashier of a counter sale may take a discount off, and whoever sold there gave it away. The lines know nothing of it, so a sale
     * settled on its lines paid the shop the full price out of the reduced one the platform had collected. A counter sale is therefore worth
     * what was paid for it: goods, tax and delivery add up to the money there is to share out, however the till arrived at its total.
     */
    private function whatTheGoodsWereSoldFor(Order $order, array $summary, float $paid): float
    {
        if ($order->isACounterSale()) {
            return $paid - $summary['total_tax'] - $summary['total_shipping_cost'];
        }

        return $summary['subtotal'] - $summary['total_discount_on_product'] - $order['discount_amount'];
    }

    /**
     * What came out of the customer's wallet for a sale at a shop's till, where the till recorded it as owed to the shop. A panel's till can take a part of a
     * coin less than the sale is stored at, and the platform can pay out no more than it holds.
     */
    private function whatTheWalletGave(Order $order): ?float
    {
        if ($order['seller_is'] !== 'seller' || $order['payment_method'] !== 'wallet') {
            return null;
        }

        return OrderTransaction::query()->where('order_id', $order['id'])->first()?->order_amount;
    }

    /**
     * A coupon the platform bears is money it owes the shop; one the shop bears is money the shop owes it.
     *
     * One they share is both, each for its own part.
     *
     * @return list<array<string, mixed>>
     */
    private function whatACouponMoves(Order $order, WalletDeltas $shop): array
    {
        if (!$order->coupon_code || $order->coupon_code == '0' || $order->seller_is != 'seller' || $order->discount_type != 'coupon_discount') {
            return [];
        }

        if ($order->isACounterSale() && $order->coupon_discount_bearer == 'inhouse') {
            $this->chargeTheCouponToTheShopThatSold(order: $order);
        }

        return $this->whatEachPartyPays(
            order: $order, shop: $shop, paymentFor: 'coupon_discount', borne: app(WhoBoreTheDiscounts::class)->of($order)[DiscountTerms::COUPON],
        );
    }

    /**
     * What a set took off the shop's goods is off the price of its lines, so the shop has given all of it already: the platform's part is paid back to it.
     *
     * @return list<array<string, mixed>>
     */
    private function whatASetMoves(Order $order, WalletDeltas $shop): array
    {
        return $order->seller_is !== 'seller' ? [] : $this->whatEachPartyPays(
            order: $order, shop: $shop, paymentFor: 'set_discount', borne: app(WhoBoreTheDiscounts::class)->of($order)[DiscountTerms::SET],
        );
    }

    /**
     * @param array{platform: float, shop: float} $borne
     * @return list<array<string, mixed>>
     */
    private function whatEachPartyPays(Order $order, WalletDeltas $shop, string $paymentFor, array $borne): array
    {
        $expenses = [];
        if ($borne['platform'] > 0) {
            $shop->add('total_earning', $borne['platform']);
            $expenses[] = $this->anExpense(
                order: $order, paymentFor: $paymentFor, paidBy: 'admin', payerId: PlatformWalletChain::PLATFORM_ADMIN_ID, paidTo: 'seller', amount: $borne['platform'],
            );
        }
        if ($borne['shop'] > 0) {
            $expenses[] = $this->anExpense(
                order: $order, paymentFor: $paymentFor, paidBy: 'seller', payerId: $order->seller_id, paidTo: 'admin', amount: $borne['shop'],
            );
        }

        return $expenses;
    }

    /**
     * A shop's till finds only the coupons its shop bears, so the platform owes nothing for a coupon of a shop's counter sale, whatever an
     * order written before the tills looked the coupon up says about its bearer.
     *
     * The order is put right as well as the expense, because both panels, their documents and the reports ask the ORDER who bore its coupon.
     * What the till had written stays in the log, where an operator can look the code up and ask the shop about it.
     */
    private function chargeTheCouponToTheShopThatSold(Order $order): void
    {
        Log::warning('settlement.a_counter_sale_named_the_platform_as_the_bearer_of_its_coupon', [
            'order_id' => $order->id,
            'seller_id' => $order->seller_id,
            'coupon_code' => $order->coupon_code,
            'discount_amount' => $order->discount_amount,
        ]);

        $order->update(['coupon_discount_bearer' => 'seller']);
    }

    /**
     * A refer-and-earn discount is always borne by the platform.
     *
     * Only the panels' copy recorded it, so the same delivery through a seller app or the courier's app paid the shop the full amount
     * with no expense standing against the platform. Recorded on every screen now.
     *
     * A shop is paid for its goods out of what the platform holds, with the discount still in what they are worth. A shop that shipped the order and took the
     * customer's money itself has the discount less, and the platform makes it up, as it does a coupon of its own. An order without the discount on record was
     * placed before that was decided, and is settled as it always was.
     *
     * @return list<array<string, mixed>>
     */
    private function whatAReferralDiscountMoves(Order $order, WalletDeltas $shop): array
    {
        if ($order['refer_and_earn_discount'] <= 0) {
            return [];
        }

        $isTheMoneyWithTheShop = $order->seller_is === 'seller' && $order->shipping_responsibility === 'sellerwise_shipping'
            && in_array($order->payment_method, ['cash_on_delivery', 'offline_payment'], true);
        if ($isTheMoneyWithTheShop && app(WhoBoreTheDiscounts::class)->isTheReferralRecorded($order)) {
            $shop->add('total_earning', $order['refer_and_earn_discount']);
        }

        return [$this->anExpense(
            order: $order, paymentFor: 'referral_discount', paidBy: 'admin', payerId: PlatformWalletChain::PLATFORM_ADMIN_ID,
            paidTo: 'seller', amount: $order['refer_and_earn_discount'],
        )];
    }

    /**
     * Free delivery moves the shipping the buyer did not pay between whoever bore it and whoever shipped it.
     *
     * The expense row records `extra_discount`, the figure both wallets move. The panels' copy recorded `discount_amount` -- the
     * coupon's figure, zero on most free-delivery orders -- so the row named a sum nobody had paid.
     *
     * @return list<array<string, mixed>>
     */
    private function whatFreeDeliveryMoves(Order $order, WalletDeltas $platform, WalletDeltas $shop): array
    {
        if (!$order->is_shipping_free || $order->seller_is != 'seller') {
            return [];
        }

        $paidBy = $payerId = $paidTo = null;

        if ($order->free_delivery_bearer == 'admin' && $order->shipping_responsibility == 'sellerwise_shipping') {
            $shop->add('delivery_charge_earned', $order->extra_discount);
            $shop->add('total_earning', $order->extra_discount);
            $platform->add('delivery_charge_earned', -$order->extra_discount);

            [$paidBy, $payerId, $paidTo] = ['admin', PlatformWalletChain::PLATFORM_ADMIN_ID, 'seller'];
        } elseif ($order->free_delivery_bearer == 'seller' && $order->shipping_responsibility == 'inhouse_shipping') {
            $shop->add('delivery_charge_earned', -$order->extra_discount);
            $shop->add('total_earning', -$order->extra_discount);
            $platform->add('delivery_charge_earned', $order->extra_discount);

            [$paidBy, $payerId, $paidTo] = ['seller', $order->seller_id, 'admin'];
        } elseif ($order->free_delivery_bearer == 'seller' && $order->shipping_responsibility == 'sellerwise_shipping') {
            [$paidBy, $payerId, $paidTo] = ['seller', $order->seller_id, 'seller'];
        } elseif ($order->free_delivery_bearer == 'admin' && $order->shipping_responsibility == 'inhouse_shipping') {
            [$paidBy, $payerId, $paidTo] = ['admin', PlatformWalletChain::PLATFORM_ADMIN_ID, 'admin'];
        }

        return [$this->anExpense(
            order: $order, paymentFor: 'free_shipping_over_order_amount', paidBy: $paidBy, payerId: $payerId, paidTo: $paidTo,
            amount: $order->extra_discount,
        )];
    }

    /** Cash on delivery and offline payment: the money arrives with the delivery, so the order's transaction row is written here. */
    private function bookTheMoneyCollectedOnDelivery(
        Order $order,
        array $summary,
        float $paid,
        float $orderAmount,
        mixed $commission,
        ?string $shippingModel,
        string $receivedBy,
        WalletDeltas $platform,
        WalletDeltas $shop,
    ): void {
        $this->recordTheOrdersTransaction(
            order: $order, summary: $summary, paid: $paid, orderAmount: $orderAmount, commission: $commission, receivedBy: $receivedBy,
        );

        $platform->add('commission_earned', $commission);
        if ($shippingModel === 'inhouse_shipping' && !$order['is_shipping_free']) {
            $platform->add('delivery_charge_earned', $order['shipping_cost']);
        }

        if ($order['seller_is'] == 'admin') {
            $platform->add('inhouse_earning', $orderAmount);
            if ($shippingModel === 'sellerwise_shipping' && !$order['is_shipping_free']) {
                $platform->add('delivery_charge_earned', $order['shipping_cost']);
            }
            $platform->add('total_tax_collected', $summary['total_tax']);

            return;
        }

        $shop->add('commission_given', $commission);
        $shop->add('total_tax_collected', $summary['total_tax']);

        if ($shippingModel != 'sellerwise_shipping') {
            $shop->add('total_earning', ($orderAmount - $commission) + $summary['total_tax']);

            return;
        }

        if (!$order['is_shipping_free']) {
            $shop->add('delivery_charge_earned', $order['shipping_cost']);
        }

        $collected = $paid;
        if ($order['payment_method'] == 'offline_payment') {
            // What an edit left to give back to the customer is not the shop's, whether it is given before the delivery or after it.
            $collected -= $this->cashDuesAlreadyPaid(order: $order) + $order['edit_return_amount'];
            $shop->add('total_earning', $collected - $commission);

            return;
        }

        $shop->add('collected_cash', $collected);
    }

    /**
     * A gateway or wallet payment: the money is already with the platform, so settling moves it out of the pending pile.
     *
     * No transaction row means no money ever entered that pile -- a card or wallet sale taken at a counter -- and settling it would
     * drive the pile negative, so only what was gathered before this point is applied. Neither does a row that a cancellation closed: its money
     * went back to the customer, and an order opened again afterwards has none to pay out.
     */
    private function bookTheMoneyAlreadyTaken(
        Order $order,
        array $summary,
        float $orderAmount,
        mixed $commission,
        ?string $shippingModel,
        WalletDeltas $platform,
        WalletDeltas $shop,
    ): void {
        $transaction = OrderTransaction::query()->where(['order_id' => $order['id']])->first();

        if (!$transaction || $transaction['status'] === AWalletSaleAtAShopsTill::CLOSED) {
            return;
        }

        $transaction->forceFill(['status' => 'disburse'])->save();

        $platform->add('commission_earned', $commission);

        $stillPending = $this->whatTheWalletGave(order: $order) ?? $order['order_amount'];
        if (
            $order?->latestEditHistory &&
            $order?->latestEditHistory?->order_due_payment_status == 'paid' &&
            $order?->latestEditHistory?->order_due_payment_method == 'cash_on_delivery'
        ) {
            $stillPending -= $order?->latestEditHistory?->order_due_amount ?? 0;
        }
        $platform->add('pending_amount', -$stillPending);

        if ($shippingModel == 'inhouse_shipping' && !$order['is_shipping_free']) {
            $platform->add('delivery_charge_earned', $order['shipping_cost']);
        }

        if ($order['seller_is'] == 'admin') {
            $platform->add('inhouse_earning', $orderAmount);
            if ($shippingModel == 'sellerwise_shipping' && !$order['is_shipping_free']) {
                $platform->add('delivery_charge_earned', $order['shipping_cost']);
            }
            $platform->add('total_tax_collected', $summary['total_tax']);

            return;
        }

        $shop->add('commission_given', $commission);

        if ($shippingModel == 'sellerwise_shipping') {
            if (!$order['is_shipping_free']) {
                $shop->add('delivery_charge_earned', $order['shipping_cost']);
            }
            $earned = ($orderAmount - $commission) + $summary['total_tax'] + ($order['is_shipping_free'] ? 0 : $order['shipping_cost']);
            $shop->add('total_earning', $earned - $this->cashDuesAlreadyPaid(order: $order));
        } else {
            $shop->add('total_earning', ($orderAmount - $commission) + $summary['total_tax']);
        }

        $shop->add('total_tax_collected', $summary['total_tax']);
    }

    private function recordTheOrdersTransaction(
        Order $order,
        array $summary,
        float $paid,
        float $orderAmount,
        mixed $commission,
        string $receivedBy,
    ): void {
        $shop = Shop::query()
            ->when($order['seller_is'] == 'admin', fn ($query) => $query->where(['author_type' => 'admin']))
            ->when($order['seller_is'] == 'seller', fn ($query) => $query->where(['author_type' => 'vendor', 'seller_id' => $order['seller_id']]))
            ->first();

        DB::table('order_transactions')->insert([
            'transaction_id' => OrderManager::generateUniqueOrderID(),
            'customer_id' => $order['customer_id'],
            'seller_id' => $order['seller_id'],
            'shop_id' => $shop['id'],
            'seller_is' => $order['seller_is'],
            'order_id' => $order['id'],
            'order_amount' => $paid,
            'seller_amount' => $orderAmount - $commission,
            'admin_commission' => $commission,
            'received_by' => $receivedBy,
            'status' => 'disburse',
            'delivery_charge' => $order['shipping_cost'] - ($order['is_shipping_free'] ? $order['extra_discount'] : 0),
            'tax' => $summary['total_tax'],
            'delivered_by' => $receivedBy,
            'payment_method' => $order['payment_method'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(OrderStorefrontSnapshot::class)->stampMoneyRows(table: 'order_transactions', orderId: $order['id']);
    }

    /** What an edit of this order left as a cash due that the buyer has since paid: cash the shop is already holding. */
    private function cashDuesAlreadyPaid(Order $order): float
    {
        return (float) (OrderEditHistory::query()->where([
            'order_id' => $order->id,
            'order_due_payment_status' => 'paid',
            'order_due_payment_method' => 'cash_on_delivery',
        ])->sum('order_due_amount') ?? 0);
    }

    /** @return array<string, mixed> */
    private function anExpense(Order $order, string $paymentFor, ?string $paidBy, int|string|null $payerId, ?string $paidTo, mixed $amount): array
    {
        return [
            'order_id' => $order->id,
            'payment_for' => $paymentFor,
            'payer_id' => $payerId,
            'payment_receiver_id' => $order->seller_id,
            'paid_by' => $paidBy,
            'paid_to' => $paidTo,
            'payment_status' => 'disburse',
            'amount' => $amount,
            'transaction_type' => 'expense',
        ];
    }

    /**
     * The rows have to exist before anything is added to them: `column = column + ?` writes nothing where there is no row, and an
     * order of a shop that has never been paid is exactly where a settlement would otherwise be lost.
     */
    private function makeTheWalletRowsExist(Order $order): void
    {
        $chain = PlatformWalletChain::ofTheOrder(order: $order);

        if (!$chain->rowOf(AdminWallet::query()->where('admin_id', PlatformWalletChain::PLATFORM_ADMIN_ID))) {
            DB::table('admin_wallets')->insert([
                ...$chain->keyForWriting(),
                'admin_id' => PlatformWalletChain::PLATFORM_ADMIN_ID,
                'withdrawn' => 0,
                'commission_earned' => 0,
                'inhouse_earning' => 0,
                'delivery_charge_earned' => 0,
                'pending_amount' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (!SellerWallet::query()->where('seller_id', $order['seller_id'])->exists()) {
            DB::table('seller_wallets')->insert([
                'seller_id' => $order['seller_id'],
                'withdrawn' => 0,
                'commission_given' => 0,
                'total_earning' => 0,
                'pending_withdraw' => 0,
                'delivery_charge_earned' => 0,
                'collected_cash' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** The platform's own wallet row for this order's market, by its own key, so the chain decides WHICH row and this adds to that one. */
    private function platformsRow(Order $order): Builder
    {
        return DB::table('admin_wallets')->where(
            'id',
            PlatformWalletChain::ofTheOrder(order: $order)->rowOf(AdminWallet::query()->where('admin_id', PlatformWalletChain::PLATFORM_ADMIN_ID))?->id,
        );
    }

    private function shopsRow(Order $order): Builder
    {
        return DB::table('seller_wallets')->where('seller_id', $order['seller_id']);
    }
}
