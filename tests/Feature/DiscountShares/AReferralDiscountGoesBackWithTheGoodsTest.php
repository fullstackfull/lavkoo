<?php

namespace Tests\Feature\DiscountShares;

use App\Models\OrderTransaction;
use App\Models\ReturnShipment;
use App\Services\Admin\Reports\TransactionReportService;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\WhoBoreTheDiscounts;
use App\Services\Marketplace\ReconciliationService;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Marketplace\TheLedgerFollowsAnEdit;
use App\Services\Refund\TheCommissionOfARefund;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\SharesADiscountWithAShop;

/**
 * The discount a customer is given for having been referred is the platform's. The owner decided on 2026-12-26, for orders placed from then on, that it goes back to
 * the platform with the goods, as a coupon of the platform does, and that a shop which ships and takes the money itself is paid it like any other. Goods of a hundred are sold at ten per cent off by the real checkout, delivered and given back;
 * the commission is 7.5% of the hundred.
 */
class AReferralDiscountGoesBackWithTheGoodsTest extends ApiAddressTestCase
{
    use SharesADiscountWithAShop;

    private const DELIVERY = 25.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfSharedDiscounts();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return iterable<string, array{string, int}> */
    public static function storefronts(): iterable
    {
        yield 'dinars' => ['KW', self::KUWAITI_PRODUCT];
        yield 'riyals' => ['SA', self::SAUDI_PRODUCT];
    }

    #[DataProvider('storefronts')]
    public function test_a_sale_given_back_whole_leaves_the_shop_none_of_it(string $country, int $product): void
    {
        $order = $this->sellToAReferredCustomer($country, $product, [100]);
        $this->assertSame(['referral' => ['discount' => 10.0, 'platform' => 10.0, 'shop' => 0.0]], $this->sharesOf($order));

        $this->deliverTheOrder($order);
        $this->assertTheShopHolds(92.5, 'the shop is paid for its goods as if there were no discount');
        $this->assertTheReportsAgreeWithTheWallet($order, 92.5);

        $this->returnTheGoodsOf($order);

        $this->assertTheShopHolds(0.0, 'nothing is left of a sale given back whole');
        $this->assertSame([0.0, 0.0], $this->commissionInTheWallets());
        $this->assertSame(10.0, $this->takenBackOf($order));
        $this->assertEveryReconciliationIsClean();
    }

    /** The two books of an order without the record end where they always ended: ten with the shop. */
    #[DataProvider('storefronts')]
    public function test_an_order_placed_before_the_decision_keeps_the_rule_of_before(string $country, int $product): void
    {
        $order = $this->sellBeforeTheDecision(fn (): object => $this->sellToAReferredCustomer($country, $product, [100]));

        $this->deliverTheOrder($order);
        $this->returnTheGoodsOf($order);

        $this->assertTheShopHolds(10.0, 'the rule of 2026-12-23');
        $this->assertSame(0.0, $this->takenBackOf($order));
    }

    /** Between the two decisions of 2026-12-26 an order has its coupon on record and not its referral discount. An edit gives it no record either. */
    public function test_an_order_that_has_only_its_coupon_on_record_gives_only_that_back(): void
    {
        config([TheLedgerFollowsAnEdit::SETTING => true]);
        $coupon = $this->aCouponOfThePlatform('SA', 'inhouse', discount: 20);
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100], coupon: $coupon->code);
        DB::table('order_discount_shares')->where(['order_id' => $order->id, 'source' => DiscountTerms::REFERRAL])->delete();

        $this->saveTheOrderAs($order, [self::SAUDI_PRODUCT => 100]);
        $this->assertSame(['coupon'], array_keys($this->sharesOf($order)));
        $this->deliverTheOrder($order);
        $this->returnTheGoodsOf($order);

        $this->assertTheShopHolds(8.0, 'the referral discount alone, ten per cent of eighty');
    }

    /** While the commission is kept on a refund, as it ships, the shop is out by the commission and by nothing else. */
    #[DataProvider('storefronts')]
    public function test_while_a_refund_keeps_the_commission_the_discount_goes_back_all_the_same(string $country, int $product): void
    {
        config([TheCommissionOfARefund::SETTING => false]);
        $order = $this->sellToAReferredCustomer($country, $product, [100]);
        $this->deliverTheOrder($order);

        $this->returnTheGoodsOf($order);

        $this->assertSame([-7.5, 0.0], [$this->earned(), $this->onTheLedger()], 'the ledger gives the commission back under either setting');
    }

    /** @return iterable<string, array{string, int, list<float>, float, float}> storefront, product, prices, per cent off, the smallest coin */
    public static function severalLines(): iterable
    {
        yield 'dinars' => ['KW', self::KUWAITI_PRODUCT, [12.345, 7.251, 3.107], 7.7, 0.001];
        yield 'riyals' => ['SA', self::SAUDI_PRODUCT, [100.55, 33.33, 0.99], 7.7, 0.01];
    }

    /** @param list<float> $prices */
    #[DataProvider('severalLines')]
    public function test_a_sale_given_back_line_by_line_gives_back_each_part_and_no_more(string $country, int $product, array $prices, float $percent, float $coin): void
    {
        $order = $this->sellToAReferredCustomer($country, $product, $prices, percent: $percent);
        $discount = (float) $order->refer_and_earn_discount;
        $worked = array_sum($prices) * $percent / 100;
        $this->assertEqualsWithDelta($country === 'KW' ? round($worked, 3) : $worked, $discount, 1e-9, 'whole fils in Kuwait; the riyals of this world are kept in dollars and stay as they are');
        $this->deliverTheOrder($order);

        $lines = DB::table('order_details')->where('order_id', $order->id)->orderBy('id')->pluck('id')->all();
        foreach ($lines as $position => $line) {
            $this->giveBackTheLine($order, $line);

            $back = DB::table('order_discount_returns')->where(['order_id' => $order->id, 'order_details_id' => $line])->sole();
            $this->assertEqualsWithDelta($prices[$position] * $percent / 100, (float) $back->platform_amount, $coin, 'the part of this line, to the coin');
            $this->assertEqualsWithDelta($this->onTheLedger(), $this->earned(), $coin, 'the wallet and the ledger');
        }

        $this->assertEqualsWithDelta($discount, $this->takenBackOf($order), 1e-9, 'all of it and not a coin more');
        $this->assertEqualsWithDelta([0.0, 0.0], [$this->earned(), $this->onTheLedger()], 0.0001);
        $this->assertEveryReconciliationIsClean();
    }

    /** A line can be given back in several refunds. Each takes its part, in whole coins, and the last one what is left. */
    public function test_a_line_given_back_in_parts_gives_back_the_discount_once(): void
    {
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100]);
        $this->deliverTheOrder($order);
        $whole = $this->fileRefundOn(order: $order, customer: $order->customer);
        $this->assertSame(90.0, round((float) $whole->amount, 6));

        $taken = [];
        foreach ([30, 30, 30] as $part => $amount) {
            $refund = $part === 0 ? $whole->id : DB::table('refund_requests')->insertGetId(['id' => $whole->id + $part, 'status' => 'pending'] + (array) $whole);
            DB::table('refund_requests')->where('id', $refund)->update(['amount' => $amount]);
            $this->approveTheRefund((object) ['id' => $refund]);
            $taken[] = round((float) DB::table('order_discount_returns')->where('refund_request_id', $refund)->value('platform_amount'), 6);
        }

        $this->assertSame([3.33, 3.33, 3.34], $taken);
        $this->assertEqualsWithDelta([0.0, 0.0], [$this->earned(), $this->onTheLedger()], 0.0001);
    }

    public function test_a_refund_that_is_paid_is_not_paid_again(): void
    {
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100]);
        $this->deliverTheOrder($order);
        $refund = $this->fileRefundOn(order: $order, customer: $order->customer);
        $this->approveTheRefund($refund);

        $this->approveTheRefund($refund);

        $this->assertTheShopHolds(0.0, 'the second time moves nothing');
        $this->assertSame([10.0, 1], [$this->takenBackOf($order), DB::table('order_discount_returns')->count()]);
    }

    /** The seller approves from the app, the goods travel back and are received, and the desk pays: the discount goes back with the money, once. */
    public function test_a_return_the_seller_approved_and_received_takes_it_back_when_the_money_is_paid(): void
    {
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100]);
        $this->deliverTheOrder($order);
        $refund = $this->fileRefundOn(order: $order, customer: $order->customer);

        $this->sellerApp('post', 'refund/refund-status-update', [
            'refund_status' => 'approved', 'refund_request_id' => $refund->id, 'approved_note' => 'It is coming back',
        ])->assertOk();
        $return = ReturnShipment::query()->where('refund_request_id', $refund->id)->sole();
        app(ReturnLogisticsService::class)->markInTransit($return);
        app(ReturnLogisticsService::class)->receive($return->fresh());
        $this->assertTheShopHolds(92.5, 'the goods are back and the money is not yet');

        $this->approveTheRefund($refund);

        $this->assertTheShopHolds(0.0, 'both are back');
        $this->assertSame(10.0, $this->takenBackOf($order));
    }

    /**
     * Money the customer paid before the delivery, by who ships.
     *
     * @return iterable<string, array{string}>
     */
    public static function whoShips(): iterable
    {
        yield 'the platform' => ['inhouse_shipping'];
        yield 'the shop' => ['sellerwise_shipping'];
    }

    #[DataProvider('whoShips')]
    public function test_a_sale_paid_beforehand_gives_it_back_too(string $shippedBy): void
    {
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100]);
        $this->isPaidBeforehand($order, $shippedBy);
        $this->deliverTheOrder($order);
        $delivery = $shippedBy === 'sellerwise_shipping' ? self::DELIVERY : 0.0;
        $this->assertSame(92.5 + $delivery, $this->earned());

        $this->returnTheGoodsOf($order);

        $this->assertSame([$delivery, 0.0, 10.0], [$this->earned(), $this->onTheLedger(), $this->takenBackOf($order)]);
    }

    /** Nothing was paid out to the shop, so a cancellation has nothing to ask of it. */
    public function test_a_paid_order_cancelled_before_its_delivery_asks_nothing_of_the_shop(): void
    {
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100]);
        $this->isPaidBeforehand($order, 'inhouse_shipping');

        $this->openTheAdminPanel();
        $this->postJson(route('admin.orders.status'), ['id' => $order->id, 'order_status' => 'canceled'])->assertOk();

        $this->assertSame('canceled', DB::table('orders')->where('id', $order->id)->value('order_status'));
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->takenBackOf($order)]);
    }

    /** @return iterable<string, array{string}> */
    public static function moneyAShopTakesItself(): iterable
    {
        yield 'cash' => ['cash_on_delivery'];
        yield 'a payment outside the platform' => ['offline_payment'];
    }

    /**
     * A shop that ships and takes the money itself has the discount less in its hands, and the platform makes it up at the delivery, once. The same sale without a
     * discount leaves the shop as much, and when either is given back it is left with the delivery alone.
     */
    #[DataProvider('moneyAShopTakesItself')]
    public function test_a_shop_that_took_the_money_itself_is_paid_the_discount_and_gives_it_back(string $payment): void
    {
        $holds = [];
        foreach (['no discount' => 0, 'a referral' => 10] as $sale => $percent) {
            $this->emptyTheBooks();
            $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100], percent: $percent);
            $this->theShopShipsAndTakesTheMoney($order, $payment);
            $this->deliverTheOrder($order);
            $delivered = $this->heldByAShopThatTookTheMoney();
            $onTheLedger = $this->onTheLedger();
            $this->assertTheReportsAgreeWithTheWallet($order, $delivered, received: $onTheLedger);
            $this->returnTheGoodsOf($order);
            $holds[$sale] = [$delivered, $onTheLedger, $this->heldByAShopThatTookTheMoney(), $this->onTheLedger(), $this->takenBackOf($order)];
        }

        $this->assertSame([
            'no discount' => [92.5 + self::DELIVERY, 92.5, self::DELIVERY, 0.0, 0.0],
            'a referral' => [92.5 + self::DELIVERY, 92.5, self::DELIVERY, 0.0, 10.0],
        ], $holds);
        $this->assertSame([10.0], DB::table('transactions')->where('payment_for', 'referral_discount')->pluck('amount')->map(floatval(...))->all(), 'one expense');
    }

    /** An order placed before is settled after as it was before: the shop has what the customer paid, and a refund asks it for no more than the money. */
    #[DataProvider('moneyAShopTakesItself')]
    public function test_an_older_order_settled_now_is_paid_no_discount_and_asked_for_none(string $payment): void
    {
        $order = $this->sellBeforeTheDecision(fn (): object => $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100]));
        $this->theShopShipsAndTakesTheMoney($order, $payment);

        $this->deliverTheOrder($order);
        $this->assertSame([82.5 + self::DELIVERY, 92.5], [$this->heldByAShopThatTookTheMoney(), $this->onTheLedger()]);
        $this->assertTheReportsAgreeWithTheWallet($order, 82.5 + self::DELIVERY, received: 92.5);
        $this->returnTheGoodsOf($order);

        $this->assertSame([self::DELIVERY, 10.0, 0.0], [$this->heldByAShopThatTookTheMoney(), $this->onTheLedger(), $this->takenBackOf($order)]);
    }

    /** A refund never asks for a discount the shop was not paid: this order says delivered, and was never settled. */
    public function test_an_order_that_was_never_settled_is_asked_for_no_discount(): void
    {
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100]);
        DB::table('orders')->where('id', $order->id)->update(['order_status' => 'delivered', 'payment_status' => 'paid']);
        DB::table('order_details')->where('order_id', $order->id)->update(['delivery_status' => 'delivered']);

        $this->returnTheGoodsOf($order);

        $this->assertSame(-90.0, $this->earned(), 'the money of the refund and nothing for the discount');
    }

    /** Lines given back one by one take back their parts of what such a shop was paid, and all of it in the end. */
    #[DataProvider('severalLines')]
    public function test_such_a_shop_gives_back_each_part_and_no_more(string $country, int $product, array $prices, float $percent, float $coin): void
    {
        $order = $this->sellToAReferredCustomer($country, $product, $prices, percent: $percent);
        $this->theShopShipsAndTakesTheMoney($order, 'cash_on_delivery');
        $this->deliverTheOrder($order);
        $discount = (float) $order->refer_and_earn_discount;
        $this->assertEqualsWithDelta($discount, $this->earned(), 0.0001, 'the discount went through its wallet and the rest is in its hands');

        $lines = DB::table('order_details')->where('order_id', $order->id)->orderBy('id')->pluck('id');
        foreach ($lines as $line) {
            $this->giveBackTheLine($order, $line);
            $this->assertEqualsWithDelta($this->onTheLedger() + self::DELIVERY, $this->heldByAShopThatTookTheMoney(), $coin, 'the wallet and the ledger');
        }

        $this->assertEqualsWithDelta($discount, $this->takenBackOf($order), 1e-9);
        $this->assertEqualsWithDelta(self::DELIVERY, $this->heldByAShopThatTookTheMoney(), 0.0001);
        $this->assertEveryReconciliationIsClean();
    }

    /** @return iterable<string, array{array<int, float>, float}> what the order is saved with, and the shop's due of it */
    public static function edits(): iterable
    {
        yield 'a line more' => [[self::SAUDI_PRODUCT => 100, self::SAUDI_PRODUCT + 100 => 40, 0 => 60], 185.0];
        yield 'a line less' => [[self::SAUDI_PRODUCT => 100], 92.5];
    }

    /** The discount of an edited order stays the amount it was, and is laid on the lines the order has now. */
    #[DataProvider('edits')]
    public function test_an_edited_order_gives_it_back_by_the_lines_it_has_now(array $lines, float $due): void
    {
        config([TheLedgerFollowsAnEdit::SETTING => true]);
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100, 40]);
        $this->assertSame(14.0, $this->sharesOf($order)['referral']['platform']);
        if (isset($lines[0])) {
            $lines[$this->anotherProductLike(self::SAUDI_PRODUCT, price: 60)] = $lines[0];
            unset($lines[0]);
        }

        $this->saveTheOrderAs($order, $lines);

        $this->assertSame(['referral' => ['discount' => 14.0, 'platform' => 14.0, 'shop' => 0.0]], $this->sharesOf($order));
        $this->assertSame(2, DB::table('order_discount_shares')->where('order_id', $order->id)->whereNotNull('replaced_at')->count(), 'the first shares are kept');
        $this->deliverTheOrder($order);
        $edited = DB::table('orders')->where('id', $order->id)->sole();
        $this->assertSame([array_sum($lines) - 14.0, 14.0], [(float) $edited->order_amount, (float) $edited->refer_and_earn_discount], 'the customer keeps the discount');
        $this->assertTheShopHolds($due, 'the goods of the edited order less their commission');
        $this->assertTheReportsAgreeWithTheWallet($order, $due);

        foreach (DB::table('order_details')->where('order_id', $order->id)->pluck('id') as $line) {
            $this->giveBackTheLine($order, $line);
        }
        $this->assertTheShopHolds(0.0, 'nothing is left');
        $this->assertSame(14.0, $this->takenBackOf($order));
        $this->assertEveryReconciliationIsClean();
    }

    /** An order paid beforehand and saved again as it was costs what it did: neither side owes the other the discount. */
    public function test_an_edit_that_changes_nothing_asks_the_customer_for_nothing(): void
    {
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100]);
        $this->isPaidBeforehand($order, 'inhouse_shipping');
        DB::table('orders')->where('id', $order->id)->update(['shipping_cost' => 0, 'order_amount' => 90]);

        $this->saveTheOrderAs($order, [self::SAUDI_PRODUCT => 100]);

        $edit = DB::table('order_edit_histories')->where('order_id', $order->id)->sole();
        $this->assertSame([90.0, 0.0, 0.0], [(float) $edit->order_amount, (float) $edit->order_due_amount, (float) $edit->order_return_amount]);
    }

    public function test_an_edited_order_of_a_shop_that_takes_the_money_itself_is_paid_the_discount_once(): void
    {
        config([TheLedgerFollowsAnEdit::SETTING => true]);
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100, 40]);
        $this->saveTheOrderAs($order, [self::SAUDI_PRODUCT => 100]);
        DB::table('orders')->where('id', $order->id)->update(['shipping_responsibility' => 'sellerwise_shipping']);

        $this->deliverTheOrder($order);
        $this->assertSame([92.5, 92.5, 14.0], [$this->heldByAShopThatTookTheMoney(), $this->onTheLedger(), $this->earned()], '86 in cash, 14 from the platform, less 7.5');

        $this->returnTheGoodsOf($order);
        $this->assertSame([0.0, 0.0], [$this->heldByAShopThatTookTheMoney(), $this->onTheLedger()]);
    }

    /** What is left of the goods is all a discount can come off. */
    public function test_an_edit_that_leaves_less_than_the_discount_leaves_that_much_of_it(): void
    {
        config([TheLedgerFollowsAnEdit::SETTING => true]);
        $order = $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100, 5], percent: 50);

        $this->saveTheOrderAs($order, [self::SAUDI_PRODUCT + 100 => 5]);

        $edited = DB::table('orders')->where('id', $order->id)->sole();
        $this->assertSame([0.0, 5.0], [(float) $edited->order_amount, (float) $edited->refer_and_earn_discount]);
        $this->assertSame(['referral' => ['discount' => 5.0, 'platform' => 5.0, 'shop' => 0.0]], $this->sharesOf($order));
    }

    /** An edit of an older order is worth what it always was: the discount is off the customer's price no longer, and nothing about that is changed. */
    public function test_an_edit_of_an_older_order_is_what_it_was(): void
    {
        $order = $this->sellBeforeTheDecision(fn (): object => $this->sellToAReferredCustomer('SA', self::SAUDI_PRODUCT, [100, 40]));

        $this->saveTheOrderAs($order, [self::SAUDI_PRODUCT => 100]);

        $edited = DB::table('orders')->where('id', $order->id)->sole();
        $this->assertSame([100.0, 14.0], [(float) $edited->order_amount, (float) $edited->refer_and_earn_discount]);
        $this->assertSame([], $this->sharesOf($order));
    }

    /** Beside a coupon that the platform and the shop share, each discount goes back by its own shares. */
    #[DataProvider('storefronts')]
    public function test_a_coupon_in_the_same_order_goes_back_beside_it(string $country, int $product): void
    {
        $coupon = $this->aCouponOfThePlatform($country, 'shared', discount: 20, shopShare: 25);
        $this->theShopSays('accepted', DiscountTerms::ofCoupon($coupon));
        $order = $this->sellToAReferredCustomer($country, $product, [100], coupon: $coupon->code);
        $this->assertSame([
            'coupon' => ['discount' => 20.0, 'platform' => 15.0, 'shop' => 5.0], 'referral' => ['discount' => 8.0, 'platform' => 8.0, 'shop' => 0.0],
        ], $this->sharesOf($order));

        $this->deliverTheOrder($order);
        $this->assertTheShopHolds(89.0, '80 paid for the goods before the referral discount, less 6 of commission, and 15 of the coupon');
        $this->assertTheReportsAgreeWithTheWallet($order, 89.0);
        $this->assertSame([15.0, 5.0], array_map(
            static fn (string $party): float => round((float) DB::table('orders')->selectRaw(WhoBoreTheDiscounts::borneBySql($party) . ' as borne')->value('borne'), 6),
            [DiscountTerms::PLATFORM, DiscountTerms::SHOP],
        ), 'the charts of the reports count the coupon there and the referral discount by itself');
        $this->returnTheGoodsOf($order);

        $this->assertTheShopHolds(0.0, 'nothing is left');
        $this->assertSame(23.0, $this->takenBackOf($order));
    }

    /** @param list<float> $prices */
    private function sellToAReferredCustomer(string $country, int $product, array $prices, float $percent = 10, ?string $coupon = null): object
    {
        $customer = $this->makeCustomer();
        $this->referTheCustomer($customer, $percent);
        $this->putTheLinesInTheCartOf(customer: $customer, country: $country, productId: $product, lines: array_map(static fn (float $price): array => ['price' => $price], $prices));
        $this->asTheApp(customer: $customer, country: $country)
            ->getJson('/api/v1/customer/order/place' . ($coupon === null ? '' : '?coupon_code=' . $coupon))->assertOk();

        return $this->theOrderJustPlacedBy($customer);
    }

    /** @param callable(): object $sell */
    private function sellBeforeTheDecision(callable $sell): object
    {
        config([DiscountAgreements::SETTING => false]);
        $order = $sell();
        config([DiscountAgreements::SETTING => true]);
        $this->assertSame([], $this->sharesOf($order));

        return $order;
    }

    private function theShopShipsAndTakesTheMoney(object $order, string $payment): void
    {
        DB::table('orders')->where('id', $order->id)->update([
            'payment_method' => $payment, 'shipping_responsibility' => 'sellerwise_shipping', 'shipping_cost' => self::DELIVERY,
            'order_amount' => $order->order_amount + self::DELIVERY, 'payment_status' => $payment === 'offline_payment' ? 'paid' : 'unpaid',
        ]);
    }

    private function isPaidBeforehand(object $order, string $shippedBy): void
    {
        DB::table('orders')->where('id', $order->id)->update([
            'payment_method' => 'ssl_commerz', 'payment_status' => 'paid', 'shipping_responsibility' => $shippedBy, 'shipping_cost' => self::DELIVERY,
            'order_amount' => $order->order_amount + self::DELIVERY,
        ]);
        DB::table('order_transactions')->insert([
            'transaction_id' => 'paid-beforehand', 'order_id' => $order->id, 'customer_id' => $order->customer_id, 'seller_id' => self::TILL_SELLER, 'seller_is' => 'seller',
            'order_amount' => $order->order_amount + self::DELIVERY, 'seller_amount' => $order->order_amount - $order->admin_commission, 'admin_commission' => $order->admin_commission,
            'payment_method' => 'ssl_commerz', 'status' => 'pending',
        ]);
    }

    private function emptyTheBooks(): void
    {
        DB::table('seller_wallets')->update(['total_earning' => 1000, 'collected_cash' => 0, 'commission_given' => 0]);
        DB::table('vendor_ledger_entries')->delete();
    }

    /** What went through its earnings, and the cash in its own hands less the commission it owes on it. */
    private function heldByAShopThatTookTheMoney(): float
    {
        $wallet = DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->sole();

        return round($this->earned() + ($wallet->collected_cash > 0 ? $wallet->collected_cash - $wallet->commission_given : 0), 4);
    }

    private function assertTheShopHolds(float $amount, string $what): void
    {
        $this->assertSame([$amount, $amount], [$this->earned(), $this->onTheLedger()], "the wallet and the ledger: {$what}");
    }

    /** The transaction report counts the discount once and as the platform's, and the breakdown of the seller app says what the wallet got. */
    private function assertTheReportsAgreeWithTheWallet(object $order, float $due, ?float $received = null): void
    {
        [$row] = array_values(app(TransactionReportService::class)->getOrderTransactionListFormatedData(
            OrderTransaction::with(['order', 'orderDetails'])->where('order_id', $order->id)->get(),
        ));
        $referral = (float) DB::table('orders')->where('id', $order->id)->value('refer_and_earn_discount');
        $this->assertSame($due, round($row['vendor_net_income'], 4), 'the net income of the shop');
        $this->assertSame([$referral, 0.0], [(float) $row['referral_discount'], (float) $row['admin_set_discount']]);

        $fees = $this->sellerApp('get', "orders/{$order->id}/breakdown")->assertOk()->json('fees');
        $this->assertSame($received ?? $due, (float) $fees['seller_receives'], 'the breakdown, which counts no delivery');
        $this->assertNotContains('referral', array_column($fees['discounts'], 'source'), 'the released app knows a coupon and a set');
    }

    private function assertEveryReconciliationIsClean(): void
    {
        foreach (app(ReconciliationService::class)->run() as $check) {
            $this->assertSame([], $check['discrepancies'], $check['label']);
        }
        $exitCode = Artisan::call('orders:reconcile', ['--json' => true]);
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([], array_values(array_filter($report['checks'], static fn (array $check): bool => $check['status'] === 'fail')));
        $this->assertSame(0, $exitCode);
    }

    private function takenBackOf(object $order): float
    {
        return round((float) DB::table('order_discount_returns')->where('order_id', $order->id)->sum('platform_amount'), 6) + 0.0;
    }

    /** @return array{float, float} what the shop is counted to have given and what the platform is counted to have earned */
    private function commissionInTheWallets(): array
    {
        return [
            round((float) DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->value('commission_given'), 4) + 0.0,
            round((float) DB::table('admin_wallets')->where('admin_id', 1)->sum('commission_earned'), 4) + 0.0,
        ];
    }
}
