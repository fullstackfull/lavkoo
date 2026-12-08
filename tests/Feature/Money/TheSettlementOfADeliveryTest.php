<?php

namespace Tests\Feature\Money;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Models\Order;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\OrderPipelineTestCase;
use Tests\Support\BuildsTheSettlementTables;

/**
 * What a delivery moves in the platform's and the shop's books, figure by figure, on BOTH copies of the settlement.
 *
 * The settlement of a delivered order exists twice in this repository and has since long before this branch:
 * `OrderManager::getWalletManageOnOrderStatusChange()`, which the seller APIs (v2 and v3) and the delivery man's own app call, and
 * `OrderRepository::manageWalletOnOrderStatusChange()`, which the admin panel and the vendor panel call. Normalised for naming, the two
 * are the same ~260 lines of `$wallet->column += $figure; $wallet->save()` -- with three differences, two of which are records that
 * disagree about money:
 *
 *  - the panels write a `referral_discount` expense row when the order carried a refer-and-earn discount, and the APIs write none;
 *  - the panels' `free_shipping_over_order_amount` row records `discount_amount` -- the COUPON's figure -- where the wallets on both
 *    sides moved `extra_discount`, so the row names a sum nobody paid;
 *  - the free-delivery branch order differs, which changes nothing.
 *
 * This file is the characterization both copies have to satisfy, so that the one settlement they are becoming can be measured against
 * what each already does. Every figure below is asserted to the unit, and each case runs twice, once per copy.
 */
class TheSettlementOfADeliveryTest extends OrderPipelineTestCase
{
    use BuildsTheSettlementTables;

    private const SELLER_ID = 7;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->createTheSettlementTables();
        $this->makeCustomer(['id' => 1]);

        DB::table('sellers')->updateOrInsert(['id' => self::SELLER_ID], ['f_name' => 'Shop', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('shops')->updateOrInsert(['id' => 2], ['seller_id' => self::SELLER_ID, 'name' => 'A shop', 'author_type' => 'vendor', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, array{0: string}> the two copies of the settlement, named by the screens that call each. */
    public static function bothCopiesOfTheSettlement(): array
    {
        return [
            'OrderManager (the seller APIs and the courier app)' => ['order_manager'],
            'OrderRepository (the admin and vendor panels)' => ['order_repository'],
        ];
    }

    // ---- the platform's own order --------------------------------------------------------------------------------------------------

    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_an_inhouse_cash_order_books_the_commission_the_earning_the_shipping_and_the_tax(string $copy): void
    {
        $order = $this->anOrder(1, [
            'seller_is' => 'admin', 'seller_id' => 1, 'payment_method' => 'cash_on_delivery',
            'shipping_responsibility' => 'inhouse_shipping', 'shipping_cost' => 15,
        ]);

        $this->settle($order, $copy);

        $this->assertSame(
            ['commission_earned' => 10.0, 'inhouse_earning' => 100.0, 'delivery_charge_earned' => 15.0, 'total_tax_collected' => 5.0, 'pending_amount' => 0.0],
            $this->platformsBooks(),
        );
        $this->assertSame(1, DB::table('order_transactions')->where('order_id', 1)->count(), 'a cash order is recorded as one settled transaction');
        $this->assertSame('disburse', DB::table('order_transactions')->where('order_id', 1)->value('status'));
    }

    // ---- a shop's order, the shop shipping ------------------------------------------------------------------------------------------

    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_shops_cash_order_it_ships_itself_leaves_the_cash_with_the_shop_and_the_commission_with_the_platform(string $copy): void
    {
        $order = $this->anOrder(1, [
            'payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'sellerwise_shipping', 'shipping_cost' => 15,
        ]);

        $this->settle($order, $copy);

        $this->assertSame(['commission_earned' => 10.0, 'inhouse_earning' => 0.0, 'delivery_charge_earned' => 0.0, 'total_tax_collected' => 0.0, 'pending_amount' => 0.0], $this->platformsBooks());
        $this->assertSame(
            ['commission_given' => 10.0, 'total_earning' => 0.0, 'collected_cash' => 100.0, 'delivery_charge_earned' => 15.0, 'total_tax_collected' => 5.0],
            $this->shopsBooks(),
        );
    }

    /**
     * The one case the shop's `collected_cash` is credited TWICE from: the order's own amount, and separately every paid cash due of an
     * edit. The second credit is a block of its own above the payment-method branch, so it lands whatever the order was paid by.
     */
    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_paid_cash_due_of_an_edit_is_cash_the_shop_collected_too(string $copy): void
    {
        $order = $this->anOrder(1, [
            'payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'sellerwise_shipping',
        ]);
        $this->aPaidCashDue(orderId: 1, amount: 30);

        $this->settle($order, $copy);

        $this->assertSame(130.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('collected_cash'));
    }

    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_an_offline_paid_order_the_shop_ships_earns_the_order_less_the_cash_due_and_the_commission(string $copy): void
    {
        $order = $this->anOrder(1, [
            'payment_method' => 'offline_payment', 'shipping_responsibility' => 'sellerwise_shipping',
        ]);
        $this->aPaidCashDue(orderId: 1, amount: 30);

        $this->settle($order, $copy);

        // 100 ordered, 30 of it handed over in cash against an edit, 10 commission: 60 is what the shop is owed.
        $this->assertSame(60.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('total_earning'));
    }

    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_shops_cash_order_the_platform_ships_earns_the_order_less_the_commission_plus_the_tax(string $copy): void
    {
        $order = $this->anOrder(1, [
            'payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'inhouse_shipping', 'shipping_cost' => 15,
        ]);

        $this->settle($order, $copy);

        $this->assertSame(
            ['commission_given' => 10.0, 'total_earning' => 95.0, 'collected_cash' => 0.0, 'delivery_charge_earned' => 0.0, 'total_tax_collected' => 5.0],
            $this->shopsBooks(),
        );
        $this->assertSame(15.0, (float) DB::table('admin_wallets')->where('admin_id', 1)->value('delivery_charge_earned'));
    }

    // ---- an order already paid through a gateway ------------------------------------------------------------------------------------

    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_prepaid_order_leaves_the_platforms_pending_pile_and_pays_the_shop(string $copy): void
    {
        $order = $this->anOrder(1, ['payment_method' => 'ssl_commerz', 'shipping_responsibility' => 'inhouse_shipping', 'shipping_cost' => 15]);
        $this->aPendingTransactionFor(orderId: 1);
        $this->thePlatformIsHolding(pending: 500);

        $this->settle($order, $copy);

        $this->assertSame(400.0, (float) DB::table('admin_wallets')->where('admin_id', 1)->value('pending_amount'), 'the order leaves the pending pile exactly once');
        $this->assertSame(10.0, (float) DB::table('admin_wallets')->where('admin_id', 1)->value('commission_earned'));
        $this->assertSame(95.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('total_earning'));
        $this->assertSame('disburse', DB::table('order_transactions')->where('order_id', 1)->value('status'));
    }

    /** A card or wallet sale taken at a counter never entered the pending pile, so settling it would drive that pile negative. */
    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_prepaid_order_with_no_transaction_row_moves_nothing_at_all(string $copy): void
    {
        $order = $this->anOrder(1, ['payment_method' => 'ssl_commerz', 'shipping_responsibility' => 'inhouse_shipping']);
        $this->thePlatformIsHolding(pending: 500);

        $this->settle($order, $copy);

        $this->assertSame(['commission_earned' => 0.0, 'inhouse_earning' => 0.0, 'delivery_charge_earned' => 0.0, 'total_tax_collected' => 0.0, 'pending_amount' => 500.0], $this->platformsBooks());
        $this->assertSame(['commission_given' => 0.0, 'total_earning' => 0.0, 'collected_cash' => 0.0, 'delivery_charge_earned' => 0.0, 'total_tax_collected' => 0.0], $this->shopsBooks());
    }

    // ---- who bears a discount -------------------------------------------------------------------------------------------------------

    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_coupon_the_platform_bears_is_paid_to_the_shop_and_recorded_as_an_expense(string $copy): void
    {
        $order = $this->anOrder(1, [
            'payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'inhouse_shipping',
            'coupon_code' => 'WELCOME', 'discount_type' => 'coupon_discount', 'coupon_discount_bearer' => 'inhouse', 'discount_amount' => 20,
        ]);

        $this->settle($order, $copy);

        // The order's own amount is 100 and the coupon took 20 of it, so the shop earns 80 less the commission plus the tax, and the
        // platform owes it the 20 the coupon gave away.
        $this->assertSame(95.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('total_earning'));
        $this->assertSame(
            ['payment_for' => 'coupon_discount', 'paid_by' => 'admin', 'paid_to' => 'seller', 'payer_id' => 1, 'payment_receiver_id' => self::SELLER_ID, 'amount' => 20.0],
            $this->theExpenseRecorded('coupon_discount'),
        );
    }

    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_coupon_the_shop_bears_pays_the_shop_nothing_and_is_recorded_against_it(string $copy): void
    {
        $order = $this->anOrder(1, [
            'payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'inhouse_shipping',
            'coupon_code' => 'WELCOME', 'discount_type' => 'coupon_discount', 'coupon_discount_bearer' => 'seller', 'discount_amount' => 20,
        ]);

        $this->settle($order, $copy);

        $this->assertSame(75.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('total_earning'));
        $this->assertSame(
            ['payment_for' => 'coupon_discount', 'paid_by' => 'seller', 'paid_to' => 'admin', 'payer_id' => self::SELLER_ID, 'payment_receiver_id' => self::SELLER_ID, 'amount' => 20.0],
            $this->theExpenseRecorded('coupon_discount'),
        );
    }

    /**
     * The platform always bears a refer-and-earn discount, and the row that says so is written by the panels only: the four API paths
     * settle the same order and record nothing, so the shop is paid the full amount with no expense standing against the platform.
     */
    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_refer_and_earn_discount_is_recorded_as_an_expense_the_platform_bears(string $copy): void
    {
        $order = $this->anOrder(1, [
            'payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'inhouse_shipping', 'refer_and_earn_discount' => 12,
        ]);

        $this->settle($order, $copy);

        $this->assertSame(
            ['payment_for' => 'referral_discount', 'paid_by' => 'admin', 'paid_to' => 'seller', 'payer_id' => 1, 'payment_receiver_id' => self::SELLER_ID, 'amount' => 12.0],
            $this->theExpenseRecorded('referral_discount'),
        );
    }

    // ---- free delivery --------------------------------------------------------------------------------------------------------------

    /**
     * The platform bears the free delivery of an order the shop ships: the shop is credited the shipping it gave away, on both of its
     * columns, and the platform's own delivery earnings fall by the same figure.
     */
    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_free_delivery_the_platform_bears_credits_the_shop_and_debits_the_platform(string $copy): void
    {
        $order = $this->anOrder(1, [
            'payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'sellerwise_shipping',
            'is_shipping_free' => true, 'free_delivery_bearer' => 'admin', 'extra_discount' => 25, 'discount_amount' => 20, 'shipping_cost' => 15,
        ]);

        $this->settle($order, $copy);

        $this->assertSame(25.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('total_earning'));
        $this->assertSame(25.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('delivery_charge_earned'), 'free shipping is credited and the shipping it replaces is not');
        $this->assertSame(-25.0, (float) DB::table('admin_wallets')->where('admin_id', 1)->value('delivery_charge_earned'));
        $this->assertSame(
            ['payment_for' => 'free_shipping_over_order_amount', 'paid_by' => 'admin', 'paid_to' => 'seller', 'payer_id' => 1, 'payment_receiver_id' => self::SELLER_ID, 'amount' => 25.0],
            $this->theExpenseRecorded('free_shipping_over_order_amount'),
        );
    }

    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_free_delivery_the_shop_bears_debits_the_shop_and_credits_the_platform(string $copy): void
    {
        $order = $this->anOrder(1, [
            'payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'inhouse_shipping',
            'is_shipping_free' => true, 'free_delivery_bearer' => 'seller', 'extra_discount' => 25, 'shipping_cost' => 15,
        ]);

        $this->settle($order, $copy);

        $this->assertSame(70.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('total_earning'));
        $this->assertSame(-25.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('delivery_charge_earned'));
        $this->assertSame(25.0, (float) DB::table('admin_wallets')->where('admin_id', 1)->value('delivery_charge_earned'), 'the platform shipped it and the shop paid for it, so no shipping is earned on top');
        $this->assertSame(
            ['payment_for' => 'free_shipping_over_order_amount', 'paid_by' => 'seller', 'paid_to' => 'admin', 'payer_id' => self::SELLER_ID, 'payment_receiver_id' => self::SELLER_ID, 'amount' => 25.0],
            $this->theExpenseRecorded('free_shipping_over_order_amount'),
        );
    }

    // ---- two orders ------------------------------------------------------------------------------------------------------------------

    /** The settlement ADDS: a second delivery of the same shop leaves the first one's money where it is. */
    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_second_delivery_of_one_shop_adds_to_what_the_first_left(string $copy): void
    {
        $first = $this->anOrder(1, ['payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'inhouse_shipping']);
        $second = $this->anOrder(2, ['payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'inhouse_shipping']);

        $this->settle($first, $copy);
        $this->settle($second, $copy);

        $this->assertSame(190.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('total_earning'));
        $this->assertSame(20.0, (float) DB::table('admin_wallets')->where('admin_id', 1)->value('commission_earned'));
        $this->assertSame(20.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('commission_given'));
    }

    // ---- the world -------------------------------------------------------------------------------------------------------------------

    /** One line of 100 with 5 of tax and 10 of commission: the order every case above starts from. */
    private function anOrder(int $id, array $overrides = []): Order
    {
        $this->insertOrder(id: $id, overrides: $overrides + [
            'seller_id' => self::SELLER_ID, 'seller_is' => 'seller', 'order_status' => 'delivered', 'payment_status' => 'paid',
            'order_amount' => 100, 'admin_commission' => 10, 'total_tax_amount' => 5, 'shipping_cost' => 0,
            'discount_amount' => 0, 'extra_discount' => 0, 'is_shipping_free' => false, 'refer_and_earn_discount' => 0,
        ]);

        DB::table('order_details')->insert([
            'order_id' => $id, 'product_id' => 1, 'seller_id' => self::SELLER_ID, 'qty' => 1,
            'price' => 100, 'discount' => 0, 'tax' => 5, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Order::findOrFail($id);
    }

    private function aPaidCashDue(int $orderId, float $amount): void
    {
        DB::table('order_edit_histories')->insert([
            'order_id' => $orderId, 'order_due_amount' => $amount, 'order_due_payment_status' => 'paid',
            'order_due_payment_method' => 'cash_on_delivery', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The platform's own wallet row, which the settlement would otherwise create itself, holding money a prepaid order is part of. */
    private function thePlatformIsHolding(float $pending): void
    {
        DB::table('admin_wallets')->updateOrInsert(
            ['admin_id' => 1],
            ['pending_amount' => $pending, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    private function aPendingTransactionFor(int $orderId): void
    {
        DB::table('order_transactions')->insert([
            'transaction_id' => 'txn-' . $orderId, 'order_id' => $orderId, 'customer_id' => 1, 'seller_id' => self::SELLER_ID,
            'shop_id' => 2, 'seller_is' => 'seller', 'order_amount' => 100, 'seller_amount' => 90, 'admin_commission' => 10,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function settle(Order $order, string $copy): void
    {
        $copy === 'order_manager'
            ? OrderManager::getWalletManageOnOrderStatusChange(order: $order, received_by: 'admin')
            : app(OrderRepositoryInterface::class)->manageWalletOnOrderStatusChange(order: $order, receivedBy: 'admin');
    }

    /** @return array<string, float> */
    private function platformsBooks(): array
    {
        $row = DB::table('admin_wallets')->where('admin_id', 1)->first();

        return [
            'commission_earned' => (float) $row->commission_earned,
            'inhouse_earning' => (float) $row->inhouse_earning,
            'delivery_charge_earned' => (float) $row->delivery_charge_earned,
            'total_tax_collected' => (float) $row->total_tax_collected,
            'pending_amount' => (float) $row->pending_amount,
        ];
    }

    /** @return array<string, float> */
    private function shopsBooks(): array
    {
        $row = DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->first();

        return [
            'commission_given' => (float) $row->commission_given,
            'total_earning' => (float) $row->total_earning,
            'collected_cash' => (float) $row->collected_cash,
            'delivery_charge_earned' => (float) $row->delivery_charge_earned,
            'total_tax_collected' => (float) $row->total_tax_collected,
        ];
    }

    /** @return array<string, mixed>|null the one expense row of this sort, so two rows for one reason fail rather than pass on the first. */
    private function theExpenseRecorded(string $paymentFor): ?array
    {
        $rows = DB::table('transactions')->where('payment_for', $paymentFor)->get();
        $this->assertCount(1, $rows, 'exactly one ' . $paymentFor . ' expense is recorded for one delivery');
        $row = $rows->first();

        return [
            'payment_for' => $row->payment_for,
            'paid_by' => $row->paid_by,
            'paid_to' => $row->paid_to,
            'payer_id' => (int) $row->payer_id,
            'payment_receiver_id' => (int) $row->payment_receiver_id,
            'amount' => (float) $row->amount,
        ];
    }
}
