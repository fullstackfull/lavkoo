<?php

namespace Tests\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A seller whose delivered sales can be put in any currency, on any day, for the four seller-facing revenue figures of E-18.
 *
 * It reuses {@see BuildsSellerMarketWorld} for the tables, the store's own currency and the real GCC-05 snapshot migration that gives
 * `orders` its `currency_code`, then clears that world's own nine seeded orders so each test states exactly what was sold, where and when.
 * The clock is frozen, because three of the four figures work out their window from `now()` and a figure whose window moved while the test
 * ran proves nothing.
 *
 * The amounts are whole numbers, so an assertion reads the same on SQLite and on a real engine.
 */
trait SellsInSeveralCurrencies
{
    use BuildsSellerMarketWorld;

    /** A Monday, so that a week-long window holds the days a test puts sales on. */
    protected const TODAY = '2027-03-15 12:00:00';

    protected function buildASellerSellingInAnyCurrency(): void
    {
        Carbon::setTestNow(self::TODAY);
        $this->buildSellerMarketWorld();

        DB::table('order_details')->delete();
        DB::table('orders')->delete();
    }

    protected function tearDownTheSellerSellingInAnyCurrency(): void
    {
        $this->tearDownSellerMarketWorld();
        Carbon::setTestNow();
    }

    /**
     * One delivered sale: an order of the given amount in the given currency, with one delivered line worth the same.
     *
     * A null currency is an order from before the storefront snapshot, which every order on the platform today is, and which every reader
     * of an order's currency reads as the store's own money.
     */
    protected function aDeliveredSale(int $orderId, float $amount, ?string $currency, CarbonInterface $on, int $sellerId = self::SELLER, string $sellerIs = 'seller'): void
    {
        DB::table('orders')->insert([
            'id' => $orderId, 'customer_id' => 1, 'is_guest' => 0, 'customer_type' => 'customer', 'order_status' => 'delivered',
            'payment_status' => 'paid', 'payment_method' => 'cash_on_delivery', 'transaction_ref' => 'ref-' . $orderId,
            'order_group_id' => 'group-' . $orderId, 'order_type' => 'default_type', 'order_amount' => $amount,
            'init_order_amount' => $amount, 'paid_amount' => $amount, 'total_tax_amount' => 0, 'shipping_cost' => 0,
            'seller_id' => $sellerId, 'seller_is' => $sellerIs, 'edited_status' => 0, 'edit_due_amount' => 0, 'edit_return_amount' => 0,
            'storefront_country' => null, 'currency_code' => $currency, 'currency_rate' => $currency === null ? null : 1,
            'created_at' => $on, 'updated_at' => $on,
        ]);

        DB::table('order_details')->insert([
            'order_id' => $orderId, 'product_id' => 500 + $orderId, 'seller_id' => $sellerId, 'qty' => 1, 'price' => $amount,
            'discount' => 0, 'tax' => 0, 'tax_model' => 'exclude', 'delivery_status' => 'delivered', 'payment_status' => 'paid',
            'is_stock_decreased' => 1, 'variation' => '[]',
            'product_details' => json_encode(['id' => 500 + $orderId, 'name' => 'Product ' . $orderId, 'unit_price' => $amount]),
            'created_at' => $on, 'updated_at' => $on,
        ]);
    }

    /** The figures say which currency they are in. */
    protected function turnTheCurrencyNamingOn(): void
    {
        config(['gcc.seller.revenue_by_currency' => true]);
    }
}
