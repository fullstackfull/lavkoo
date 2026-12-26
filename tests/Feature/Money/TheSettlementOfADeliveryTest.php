<?php

namespace Tests\Feature\Money;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Services\Admin\Reports\TransactionReportService;
use App\Services\Marketplace\SellerOrderBreakdownService;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;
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
 *
 * The section on counter sales is not a characterization: it holds what the settlement was corrected to. A till can take a discount off
 * a sale and send it out for delivery, and the settlement knew nothing of that discount; and it paid a shop for a coupon whenever the
 * order said the platform bore it, which on a counter sale is a thing the platform never does.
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

    // ---- a counter sale, delivered ---------------------------------------------------------------------------------------------------

    /**
     * What a cashier may take off 200 of goods with 10 of tax on them. A percentage is stored as it was typed, so the 15 in the last row is
     * not money: it took 30.
     *
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: float, 3: float}> the copy, what was typed, what was paid, the worth of the goods
     */
    public static function whatACashierMayTakeOff(): array
    {
        $cases = [];
        foreach (self::bothCopiesOfTheSettlement() as $screens => [$copy]) {
            $cases['nothing, ' . $screens] = [$copy, [], 210.0, 200.0];
            $cases['20 in money, ' . $screens] = [$copy, ['extra_discount' => 20, 'extra_discount_type' => 'amount'], 190.0, 180.0];
            $cases['15 per cent, ' . $screens] = [$copy, ['extra_discount' => 15, 'extra_discount_type' => 'percent'], 180.0, 170.0];
        }

        return $cases;
    }

    /** The platform is handed what the buyer paid, so that is what it owes the shop, and not the price the cashier did not charge. */
    #[DataProvider('whatACashierMayTakeOff')]
    public function test_a_counter_sale_the_platform_ships_earns_the_shop_what_the_buyer_paid(string $copy, array $typed, float $paid, float $goods): void
    {
        $order = $this->aCounterSale(1, $typed + ['shipping_responsibility' => 'inhouse_shipping', 'order_amount' => $paid]);

        $this->settle($order, $copy);

        $this->assertSame(
            ['commission_given' => 0.0, 'total_earning' => $paid, 'collected_cash' => 0.0, 'delivery_charge_earned' => 0.0, 'total_tax_collected' => 10.0],
            $this->shopsBooks(),
        );
        $this->assertTheTransactionSharesOutWhatWasPaid(goods: $goods, paid: $paid);
    }

    #[DataProvider('whatACashierMayTakeOff')]
    public function test_a_counter_sale_the_shop_ships_leaves_it_the_cash_and_records_what_the_goods_went_for(
        string $copy,
        array $typed,
        float $paid,
        float $goods,
    ): void {
        $order = $this->aCounterSale(1, $typed + ['shipping_responsibility' => 'sellerwise_shipping', 'order_amount' => $paid]);

        $this->settle($order, $copy);

        $this->assertSame(
            ['commission_given' => 0.0, 'total_earning' => 0.0, 'collected_cash' => $paid, 'delivery_charge_earned' => 0.0, 'total_tax_collected' => 10.0],
            $this->shopsBooks(),
        );
        $this->assertTheTransactionSharesOutWhatWasPaid(goods: $goods, paid: $paid);
    }

    /** At the admin's till the platform sells its own goods, so the discount is its own as well. */
    #[DataProvider('whatACashierMayTakeOff')]
    public function test_the_platforms_own_counter_sale_earns_it_what_the_goods_went_for(string $copy, array $typed, float $paid, float $goods): void
    {
        $order = $this->aCounterSale(1, $typed + [
            'seller_is' => 'admin', 'seller_id' => 1, 'shipping_responsibility' => 'inhouse_shipping', 'order_amount' => $paid,
        ]);

        $this->settle($order, $copy);

        $this->assertSame(
            [
                'commission_earned' => 0.0, 'inhouse_earning' => $goods, 'delivery_charge_earned' => 0.0,
                'total_tax_collected' => 10.0, 'pending_amount' => 0.0,
            ],
            $this->platformsBooks(),
        );
        $this->assertTheTransactionSharesOutWhatWasPaid(goods: $goods, paid: $paid);
    }

    /**
     * The seller app's till took the amount of a coupon from its caller, so an order can be waiting for its delivery with a total below zero.
     * Nobody is handed money at the door, whoever ships it: what the shop earned and collected on its other sales stays as it was.
     */
    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_counter_sale_written_below_zero_moves_nothing_of_what_the_shop_has(string $copy): void
    {
        $this->settle($this->aCounterSale(1, ['shipping_responsibility' => 'inhouse_shipping']), $copy);
        $this->settle($this->aCounterSale(2, ['shipping_responsibility' => 'sellerwise_shipping']), $copy);
        $before = $this->shopsBooks();
        $this->assertSame([210.0, 210.0], [$before['total_earning'], $before['collected_cash']]);

        $belowZero = [
            'order_amount' => -4800, 'total_tax_amount' => 0,
            'coupon_code' => 'MADE-UP', 'discount_type' => 'coupon_discount', 'coupon_discount_bearer' => 'seller', 'discount_amount' => 5000,
        ];
        $this->settle($this->aCounterSale(3, $belowZero + ['shipping_responsibility' => 'inhouse_shipping']), $copy);
        $this->settle($this->aCounterSale(4, $belowZero + ['shipping_responsibility' => 'sellerwise_shipping']), $copy);

        $this->assertSame($before, $this->shopsBooks());
        foreach (DB::table('order_transactions')->whereIn('order_id', [3, 4])->get() as $row) {
            $this->assertSame([0.0, 0.0, 0.0], [(float) $row->order_amount, (float) $row->seller_amount, (float) $row->tax]);
        }
        $this->assertSame([210.0, 210.0, 0.0, 0.0], $this->whatTheReportSaysTheShopEarned(), 'and the report takes nothing off its income');
        $breakdown = app(SellerOrderBreakdownService::class)->breakdownFor(orderId: 3, sellerId: self::SELLER_ID);
        $this->assertSame([0.0, 0.0], [$breakdown['commissionable_amount'], $breakdown['seller_receives']], 'nor does what its app shows of the order');
    }

    /**
     * Goods of 200 whose total a posted discount of less than nothing has raised by 5000, where the tax is part of the price and where 5% of
     * it is added: the till works the tax out of the raised price as well. A delivery of 25 is charged beside them.
     *
     * @return array<string, array{0: string, 1: float, 2: float, 3: float}> the copy, the total, the tax in it, and the tax of the goods
     */
    public static function totalsRaisedAboveTheirLines(): array
    {
        $cases = [];
        foreach (self::bothCopiesOfTheSettlement() as $screens => [$copy]) {
            $cases['a tax within the price, ' . $screens] = [$copy, 5225.0, 0.0, 0.0];
            $cases['a tax on top of it, ' . $screens] = [$copy, 5485.0, 260.0, 10.0];
        }

        return $cases;
    }

    /** The shop itself may be the one who reports the raised total collected, so what the goods cost is all it is credited, and a person is told. */
    #[DataProvider('totalsRaisedAboveTheirLines')]
    public function test_a_counter_sale_raised_above_its_lines_is_settled_at_its_lines(
        string $copy,
        float $total,
        float $taxInIt,
        float $taxOfTheGoods,
    ): void {
        Log::spy();
        $raised = [
            'order_amount' => $total, 'total_tax_amount' => $taxInIt, 'shipping_cost' => 25,
            'extra_discount' => -5000, 'extra_discount_type' => 'amount',
        ];
        $shippedByThePlatform = $this->aCounterSale(1, $raised + ['shipping_responsibility' => 'inhouse_shipping']);
        $shippedByTheShop = $this->aCounterSale(2, $raised + ['shipping_responsibility' => 'sellerwise_shipping']);
        DB::table('order_details')->update(['tax' => $taxInIt]);

        $this->settle($shippedByThePlatform, $copy);
        $this->settle($shippedByTheShop, $copy);

        $books = $this->shopsBooks();
        $worthOfTheSale = 200 + $taxOfTheGoods + 25;
        $this->assertSame([200 + $taxOfTheGoods, $worthOfTheSale], [$books['total_earning'], $books['collected_cash']]);
        $this->assertSame(2 * $taxOfTheGoods, $books['total_tax_collected']);
        foreach (DB::table('order_transactions')->orderBy('order_id')->get() as $row) {
            $this->assertSame([$worthOfTheSale, 200.0], [(float) $row->order_amount, (float) $row->seller_amount]);
            Log::shouldHaveReceived('warning', [
                'settlement.a_counter_sale_was_not_settled_at_its_own_total',
                ['order_id' => $row->order_id, 'seller_id' => self::SELLER_ID, 'order_amount' => $total, 'settled_at' => $worthOfTheSale],
            ])->once();
        }
    }

    /**
     * What a till's own rounding leaves between an order and its lines: the lines hold unrounded what the order holds in whole minor units.
     *
     * @return array<string, array{0: string, 1: float, 2: float}> the copy, the discount on the line, the tax on it
     */
    public static function linesATillRounded(): array
    {
        $cases = [];
        foreach (self::bothCopiesOfTheSettlement() as $screens => [$copy]) {
            $cases['a tax cut to the halala, ' . $screens] = [$copy, 0, 10.0049];
            $cases['a total rounded up to it, ' . $screens] = [$copy, 0.0049, 10.0];
        }

        return $cases;
    }

    #[DataProvider('linesATillRounded')]
    public function test_a_fraction_of_a_minor_unit_between_a_sale_and_its_lines_is_the_tills_rounding(
        string $copy,
        float $discountOfTheLine,
        float $taxOfTheLine,
    ): void {
        Log::spy();
        $order = $this->aCounterSale(1, ['shipping_responsibility' => 'inhouse_shipping']);
        DB::table('order_details')->update(['discount' => $discountOfTheLine, 'tax' => $taxOfTheLine]);

        $this->settle($order, $copy);

        $this->assertSame([210.0, 10.0], [$this->shopsBooks()['total_earning'], $this->shopsBooks()['total_tax_collected']]);
        $this->assertTheTransactionSharesOutWhatWasPaid(goods: 200.0, paid: 210.0);
        Log::shouldNotHaveReceived('warning');
    }

    /**
     * An order's tax that is not the tax in its total: the seller app's till wrote down whatever it was sent, and under several currencies
     * the panels' tills write it in the default currency, 37.50 here for the 10 in a total of the stored unit.
     *
     * @return array<string, array{0: string, 1: float}> the copy, the tax the order names
     */
    public static function taxesOfAnotherMoney(): array
    {
        $cases = [];
        foreach (self::bothCopiesOfTheSettlement() as $screens => [$copy]) {
            $cases['one the till was told, ' . $screens] = [$copy, 5000];
            $cases['none at all, ' . $screens] = [$copy, 0];
            $cases['one in the default currency, ' . $screens] = [$copy, 37.5];
        }

        return $cases;
    }

    /** The lines carry the tax the total was made up with, so that is what is taken off it and what is recorded as collected. */
    #[DataProvider('taxesOfAnotherMoney')]
    public function test_the_tax_booked_for_a_counter_sale_is_the_tax_in_its_total(string $copy, float $taxOfTheOrder): void
    {
        $order = $this->aCounterSale(1, ['shipping_responsibility' => 'inhouse_shipping', 'total_tax_amount' => $taxOfTheOrder]);

        $this->settle($order, $copy);

        $this->assertSame([210.0, 10.0], [$this->shopsBooks()['total_earning'], $this->shopsBooks()['total_tax_collected']]);
        $this->assertTheTransactionSharesOutWhatWasPaid(goods: 200.0, paid: 210.0);
    }

    /** No till charges a delivery today. Where an order carries one it is earned by whoever ships it, and it is not the goods' a second time. */
    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_delivery_charged_on_a_counter_sale_is_not_part_of_what_its_goods_went_for(string $copy): void
    {
        $order = $this->aCounterSale(1, ['shipping_responsibility' => 'inhouse_shipping', 'shipping_cost' => 15, 'order_amount' => 225]);

        $this->settle($order, $copy);

        $this->assertSame([210.0, 15.0], [$this->shopsBooks()['total_earning'], $this->platformsBooks()['delivery_charge_earned']]);
        $this->assertTheTransactionSharesOutWhatWasPaid(goods: 200.0, paid: 225.0);
    }

    // ---- a coupon a counter sale says the platform bears -----------------------------------------------------------------------------

    private const A_COUPON_IN_THE_PLATFORMS_NAME = [
        'coupon_code' => 'MADE-UP', 'discount_type' => 'coupon_discount', 'coupon_discount_bearer' => 'inhouse', 'discount_amount' => 20,
    ];

    /**
     * What the shop is owed for a sale of 190 whose coupon of 20 names the platform. A card sale entered no pending pile, so settling one
     * moves nothing at all, and the coupon used to be credited there all the same.
     *
     * @return array<string, array{0: string, 1: string, 2: float}> the copy, how it was paid, what the shop is owed
     */
    public static function howACounterSaleWasPaid(): array
    {
        $cases = [];
        foreach (self::bothCopiesOfTheSettlement() as $screens => [$copy]) {
            $cases['cash on delivery, ' . $screens] = [$copy, 'cash_on_delivery', 190.0];
            $cases['a card at the counter, ' . $screens] = [$copy, 'card', 0.0];
        }

        return $cases;
    }

    /** A shop's till finds only the coupons its shop bears, so the one that names the platform was named by whoever posted the sale. */
    #[DataProvider('howACounterSaleWasPaid')]
    public function test_a_counter_sale_that_names_the_platform_for_its_coupon_is_charged_to_the_shop(
        string $copy,
        string $paymentMethod,
        float $owed,
    ): void {
        Log::spy();
        $order = $this->aCounterSale(1, self::A_COUPON_IN_THE_PLATFORMS_NAME + [
            'shipping_responsibility' => 'inhouse_shipping', 'payment_method' => $paymentMethod, 'order_amount' => 190,
        ]);

        $this->settle($order, $copy);

        $this->assertSame($owed, $this->shopsBooks()['total_earning']);
        $this->assertSame(
            [
                'payment_for' => 'coupon_discount', 'paid_by' => 'seller', 'paid_to' => 'admin',
                'payer_id' => self::SELLER_ID, 'payment_receiver_id' => self::SELLER_ID, 'amount' => 20.0,
            ],
            $this->theExpenseRecorded('coupon_discount'),
        );
        $this->assertSame('seller', $this->whoTheOrderSaysBoreItsCoupon(), 'the panels and the reports ask the order, so the order is put right too');
        Log::shouldHaveReceived('warning')->once()->with(
            'settlement.a_counter_sale_named_the_platform_as_the_bearer_of_its_coupon',
            ['order_id' => 1, 'seller_id' => self::SELLER_ID, 'coupon_code' => 'MADE-UP', 'discount_amount' => 20.0],
        );
    }

    /** The control: on the website the platform does bear coupons, and such an order is left as it says. */
    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_any_other_order_that_names_the_platform_for_its_coupon_is_left_as_it_says(string $copy): void
    {
        Log::spy();
        $order = $this->anOrder(1, self::A_COUPON_IN_THE_PLATFORMS_NAME + [
            'payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'inhouse_shipping',
        ]);

        $this->settle($order, $copy);

        $this->assertSame(
            95.0,
            $this->shopsBooks()['total_earning'],
            '100 less the 20 of the coupon and the commission, with the tax, and the 20 the platform owes for the coupon',
        );
        $this->assertSame('admin', $this->theExpenseRecorded('coupon_discount')['paid_by']);
        $this->assertSame('inhouse', $this->whoTheOrderSaysBoreItsCoupon());
        Log::shouldNotHaveReceived('warning');
    }

    /**
     * What the seller app itself posts for a coupon carries no code of its own cart, so its till writes no `discount_type` and falls back to
     * the platform as the bearer. The shop has borne such a coupon all along: nothing was credited for it, and nothing about it is unusual.
     */
    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_the_coupon_of_an_honest_sale_in_the_seller_app_raises_no_question(string $copy): void
    {
        Log::spy();
        $order = $this->aCounterSale(1, [
            'discount_type' => null, 'shipping_responsibility' => 'inhouse_shipping', 'order_amount' => 190,
        ] + self::A_COUPON_IN_THE_PLATFORMS_NAME);

        $this->settle($order, $copy);

        $this->assertSame(190.0, $this->shopsBooks()['total_earning']);
        $this->assertSame(0, DB::table('transactions')->count());
        $this->assertSame('inhouse', $this->whoTheOrderSaysBoreItsCoupon());
        Log::shouldNotHaveReceived('warning');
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

    /** The database gives one of two colliding settlements up: that one is made again, and what it had gathered is counted once. */
    #[DataProvider('bothCopiesOfTheSettlement')]
    public function test_a_settlement_given_up_for_another_delivery_is_made_again_and_counted_once(string $copy): void
    {
        $cash = ['payment_method' => 'cash_on_delivery', 'shipping_responsibility' => 'inhouse_shipping'];
        $this->settle($this->anOrder(id: 1, overrides: $cash), $copy);
        $once = $this->shopsBooks();

        $refusals = 0;
        DB::listen(static function ($query) use (&$refusals): void {
            if ($refusals === 0 && str_starts_with(str_replace('`', '"', $query->sql), 'update "seller_wallets"')) {
                $refusals++;
                throw new PDOException('Deadlock found when trying to get lock; try restarting transaction');
            }
        });
        $this->settle($this->anOrder(id: 2, overrides: $cash), $copy);

        $this->assertSame(1, $refusals);
        foreach ($this->shopsBooks() as $column => $figure) {
            $this->assertEqualsWithDelta(2 * $once[$column], $figure, 0.001, $column);
        }
        $this->assertSame(1, DB::table('order_transactions')->where('order_id', 2)->count());
    }

    /** One line of 100 with 5 of tax and 10 of commission: the order every case above starts from. */
    // ---- the world -------------------------------------------------------------------------------------------------------------------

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

    /** Two units of 100 with 10 of tax on them, rung up at a till and sold for delivery. No till writes a commission. */
    private function aCounterSale(int $id, array $overrides = []): Order
    {
        $order = $this->anOrder($id, $overrides + [
            'order_type' => 'POS', 'payment_method' => 'cash_on_delivery', 'order_amount' => 210, 'total_tax_amount' => 10, 'admin_commission' => 0,
        ]);
        DB::table('order_details')->where('order_id', $id)->update(['qty' => 2, 'tax' => 10]);

        return $order;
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

    /** The order's transaction row: what the goods went for, and with the commission, the tax and the delivery exactly what was paid. */
    private function assertTheTransactionSharesOutWhatWasPaid(float $goods, float $paid): void
    {
        $row = DB::table('order_transactions')->where('order_id', 1)->sole();

        $this->assertSame([$goods, $paid], [(float) $row->seller_amount, (float) $row->order_amount]);
        $shares = $row->seller_amount + $row->admin_commission + $row->tax + $row->delivery_charge;
        $this->assertSame($paid, (float) $shares, 'the shares are what was paid, no more and no less');
    }

    /** @return array<int, float> the shop's net income in the transaction report, one figure for each order it has settled */
    private function whatTheReportSaysTheShopEarned(): array
    {
        $transactions = OrderTransaction::with(['order'])->orderBy('order_id')->get();

        return array_column(app(TransactionReportService::class)->getOrderTransactionListFormatedData($transactions), 'vendor_net_income');
    }

    private function whoTheOrderSaysBoreItsCoupon(): string
    {
        return DB::table('orders')->where('id', 1)->value('coupon_discount_bearer');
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
