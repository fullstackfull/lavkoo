<?php

namespace Tests\Feature\DiscountShares;

use App\Models\DiscountAgreement;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\Refund\TheCommissionOfARefund;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\SharesADiscountWithAShop;

/**
 * A coupon of ten on goods of a hundred, sold through the real checkout, delivered and given back, by who pays for it. The commission is 7.5% of what the
 * customer paid for the goods, 6.75 of 90, whoever paid the ten.
 */
class WhoPaysForACouponTest extends ApiAddressTestCase
{
    use SharesADiscountWithAShop;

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

    /** @return iterable<string, array{string, int, string, float|null, float, float}> storefront, product, who pays, the shop's share, what the shop and the platform bear */
    public static function whoPays(): iterable
    {
        foreach (['dinars' => ['KW', self::KUWAITI_PRODUCT], 'riyals' => ['SA', self::SAUDI_PRODUCT]] as $money => [$country, $product]) {
            yield "the platform, {$money}" => [$country, $product, 'inhouse', null, 0.0, 10.0];
            yield "the shop, {$money}" => [$country, $product, 'seller', null, 10.0, 0.0];
            yield "shared, {$money}" => [$country, $product, 'shared', 33.33, $country === 'KW' ? 3.333 : 3.33, $country === 'KW' ? 6.667 : 6.67];
        }
    }

    #[DataProvider('whoPays')]
    public function test_each_party_bears_its_part_from_the_sale_to_the_refund(string $country, int $product, string $bearer, ?float $share, float $shop, float $platform): void
    {
        $coupon = $this->aCouponOfThePlatform($country, $bearer, shopShare: $share);
        $this->theShopSays(DiscountAgreement::ACCEPTED, DiscountTerms::ofCoupon($coupon));
        $order = $this->sellThroughTheCheckout(country: $country, productId: $product, price: 100, coupon: $coupon->code);

        $this->assertSame(['coupon' => ['discount' => 10.0, 'platform' => $platform, 'shop' => $shop]], $this->sharesOf($order));
        $this->assertSame($bearer, DB::table('orders')->where('id', $order->id)->value('coupon_discount_bearer'));
        $this->assertSame([90.0, 6.75], $this->commissionRecordedOf($order));

        $this->deliverTheOrder($order);
        $dueToTheShop = round(100 - $shop - 6.75, 4);
        $this->assertSame([$dueToTheShop, $dueToTheShop], [$this->earned(), $this->onTheLedger()], 'the wallet and the ledger');
        $this->assertSame(array_filter(['admin' => $platform, 'seller' => $shop]), $this->expensesOf($order));

        $this->returnTheGoodsOf($order);
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->onTheLedger()], 'a sale given back whole leaves nothing in either');
        $this->assertSame([$platform, $shop], $this->takenBackOf($order));
    }

    #[DataProvider('whoPays')]
    public function test_the_platform_pays_until_the_shop_has_agreed(string $country, int $product, string $bearer, ?float $share): void
    {
        $coupon = $this->aCouponOfThePlatform($country, $bearer, shopShare: $share);
        $order = $this->sellThroughTheCheckout(country: $country, productId: $product, price: 100, coupon: $coupon->code);
        $this->deliverTheOrder($order);

        $this->assertSame(['coupon' => ['discount' => 10.0, 'platform' => 10.0, 'shop' => 0.0]], $this->sharesOf($order));
        $this->assertSame('inhouse', DB::table('orders')->where('id', $order->id)->value('coupon_discount_bearer'));
        $this->assertSame([93.25, 93.25], [$this->earned(), $this->onTheLedger()]);
        $asked = DB::table('order_discount_shares')->where('order_id', $order->id)->value('asked_who_pays');
        $this->assertSame(['inhouse' => 'platform', 'seller' => 'shop', 'shared' => 'shared'][$bearer], $asked, 'what was asked for is written beside it');
    }

    /** @return iterable<string, array{string, float|null, float}> */
    public static function whoPaysForADelivery(): iterable
    {
        yield 'the platform' => ['inhouse', null, 0.0];
        yield 'the shop' => ['seller', null, 25.0];
        yield 'shared' => ['shared', 40, 10.0];
    }

    /** The goods are sold at their price and the commission is charged on it: only the delivery of 25 was given. */
    #[DataProvider('whoPaysForADelivery')]
    public function test_a_free_delivery_leaves_the_commission_as_it_is(string $bearer, ?float $share, float $borne): void
    {
        $coupon = $this->aCouponOfThePlatform('SA', $bearer, discount: 0, shopShare: $share, attributes: ['coupon_type' => 'free_delivery']);
        $this->theShopSays(DiscountAgreement::ACCEPTED, DiscountTerms::ofCoupon($coupon));
        $this->setSetting(type: 'shipping_method', value: 'inhouse_shipping');
        Cache::flush();
        $customer = $this->makeCustomer();
        $this->putTheLineInTheCartOf(customer: $customer, country: 'SA', productId: self::SAUDI_PRODUCT, price: 100);
        DB::table('carts')->update(['product_type' => 'physical']);
        $this->asTheApp(customer: $customer, country: 'SA')->getJson('/api/v1/customer/order/place?coupon_code=' . $coupon->code)->assertOk();
        $order = $this->theOrderJustPlacedBy($customer);

        $this->assertSame(['coupon' => ['discount' => 25.0, 'platform' => 25.0 - $borne, 'shop' => $borne]], $this->sharesOf($order));
        $this->assertSame([[100.0, 7.5], 7.5], [$this->commissionRecordedOf($order), round((float) $order->admin_commission, 4)]);
        $this->deliverTheOrder($order);
        $this->assertSame([92.5 - $borne, 92.5 - $borne], [$this->earned(), $this->onTheLedger()]);
        $this->returnTheGoodsOf($order);
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->onTheLedger()]);
    }

    public function test_a_shop_that_refused_or_ended_its_agreement_bears_nothing_of_the_orders_after_it(): void
    {
        $coupon = $this->aCouponOfThePlatform('SA', 'seller', attributes: ['limit' => 100]);
        $terms = DiscountTerms::ofCoupon($coupon);
        $borne = [];
        foreach ([DiscountAgreement::REFUSED, DiscountAgreement::ACCEPTED, DiscountAgreement::ENDED] as $decision) {
            $this->theShopSays($decision, $terms);
            $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: $coupon->code);
            $borne[$decision] = $this->sharesOf($order)['coupon']['shop'];
        }

        $this->assertSame([DiscountAgreement::REFUSED => 0.0, DiscountAgreement::ACCEPTED => 10.0, DiscountAgreement::ENDED => 0.0], $borne);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function otherTerms(): iterable
    {
        yield 'a larger discount' => [['discount' => 11]];
        yield 'a longer time' => [['expire_date' => '2100-01-31']];
        yield 'a larger share' => [['shop_share_percent' => 60]];
        yield 'more uses' => [['limit' => 4]];
        yield 'a smaller purchase' => [['min_purchase' => 0.5]];
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('otherTerms')]
    public function test_terms_that_were_changed_are_asked_for_again(array $change): void
    {
        $coupon = $this->aCouponOfThePlatform('SA', 'shared', shopShare: 50);
        $this->theShopSays(DiscountAgreement::ACCEPTED, DiscountTerms::ofCoupon($coupon));
        $coupon->forceFill($change)->save();

        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: $coupon->code);

        $this->assertSame(0.0, $this->sharesOf($order)['coupon']['shop']);
    }

    public function test_an_agreement_given_beforehand_covers_what_is_within_it_while_it_lasts(): void
    {
        $agreements = app(DiscountAgreements::class);
        $agreements->agreeBeforehand(
            sellerId: self::TILL_SELLER, bounds: ['shop_percent_up_to' => 50, 'discount_percent_up_to' => 20, 'until' => '2026-12-31'], by: $this->theOwnerOfTheShop(),
        );
        $borneBy = function (string $bearer, float $discount, ?float $share, string $type = 'percentage'): float {
            $coupon = $this->aCouponOfThePlatform('SA', $bearer, discount: $discount, shopShare: $share, attributes: ['discount_type' => $type, 'max_discount' => 1000]);

            return $this->sharesOf($this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: $coupon->code))['coupon']['shop'];
        };

        $this->assertSame(10.0, $borneBy('shared', 20, 50));
        $this->assertSame(0.0, $borneBy('shared', 21, 50), 'a larger discount than agreed');
        $this->assertSame(0.0, $borneBy('shared', 20, 51), 'a larger share than agreed');
        $this->assertSame(0.0, $borneBy('seller', 20, null), 'all of it');
        $this->assertSame(0.0, $borneBy('shared', 20, 50, 'amount'), 'an amount has no per cent to compare');

        Carbon::setTestNow('2027-01-01 09:00:00');
        $this->assertSame(0.0, $borneBy('shared', 20, 50), 'its last day has passed');
        Carbon::setTestNow('2026-12-10 09:00:00');
        $agreements->endTheStandingOf(self::TILL_SELLER, $this->theOwnerOfTheShop());
        $this->assertSame(0.0, $borneBy('shared', 20, 50), 'the shop ended it');
    }

    public function test_a_coupon_the_shop_made_itself_is_the_shops(): void
    {
        $coupon = $this->aCouponOfThePlatform('SA', 'seller', attributes: ['added_by' => 'seller']);
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: $coupon->code);

        $this->assertSame(['coupon' => ['discount' => 10.0, 'platform' => 0.0, 'shop' => 10.0]], $this->sharesOf($order));
    }

    /** @return iterable<string, array{string, int, float}> */
    public static function sales(): iterable
    {
        yield 'dinars' => ['KW', self::KUWAITI_PRODUCT, 12.345];
        yield 'riyals' => ['SA', self::SAUDI_PRODUCT, 40.55];
    }

    #[DataProvider('sales')]
    public function test_lines_given_back_one_after_another_never_take_back_more_than_was_paid(string $country, int $product, float $price): void
    {
        $coupon = $this->aCouponOfThePlatform($country, 'shared', discount: 10, shopShare: 37.5);
        $this->theShopSays(DiscountAgreement::ACCEPTED, DiscountTerms::ofCoupon($coupon));
        $order = $this->sellSeveralThroughTheCheckout(
            country: $country, productId: $product, lines: [['price' => $price], ['price' => 3 * $price], ['price' => $price - 1.11]], coupon: $coupon->code,
        );
        $this->deliverTheOrder($order);
        $this->assertEqualsWithDelta($this->onTheLedger(), $this->earned(), 0.0051);

        foreach (DB::table('order_details')->where('order_id', $order->id)->orderByDesc('id')->pluck('id') as $line) {
            $this->giveBackTheLine($order, $line);
            $this->assertEqualsWithDelta($this->onTheLedger(), $this->earned(), 0.0051, 'after each');
        }

        $this->assertSame([0.0, 0.0], [$this->earned(), $this->onTheLedger()]);
        $this->assertSame([6.25, 3.75], $this->takenBackOf($order));
    }

    /** A line refunded in parts of money: a third, a third and the rest. */
    #[DataProvider('sales')]
    public function test_one_line_given_back_in_parts_of_its_money(string $country, int $product, float $price): void
    {
        $coupon = $this->aCouponOfThePlatform($country, 'shared', discount: 10, shopShare: 50);
        $this->theShopSays(DiscountAgreement::ACCEPTED, DiscountTerms::ofCoupon($coupon));
        $order = $this->sellThroughTheCheckout(country: $country, productId: $product, price: $price, coupon: $coupon->code);
        $this->deliverTheOrder($order);
        $whole = $this->fileRefundOn(order: $order, customer: $order->customer);
        $third = round($whole->amount / 3, 2);

        $platform = [];
        foreach ([$third, $third, $whole->amount - 2 * $third] as $position => $amount) {
            $id = $position === 0 ? $whole->id : DB::table('refund_requests')->insertGetId(['status' => 'pending'] + array_diff_key((array) $whole, ['id' => 0]));
            DB::table('refund_requests')->where('id', $id)->update(['amount' => $amount]);
            $this->approveTheRefund(DB::table('refund_requests')->find($id));
            $platform[] = $this->takenBackOf($order)[0];
        }

        $this->assertTrue($platform[0] > 1.6 && $platform[0] < 1.7, 'a third of five');
        $this->assertSame([5.0, 5.0], $this->takenBackOf($order));
        $this->assertEqualsWithDelta([0.0, 0.0], [$this->earned(), $this->onTheLedger()], 0.00001);
    }

    public function test_with_the_commission_kept_by_the_platform_the_two_books_differ_by_it_alone(): void
    {
        config([TheCommissionOfARefund::SETTING => false]);
        $coupon = $this->aCouponOfThePlatform('SA', 'inhouse');
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: $coupon->code);
        $this->deliverTheOrder($order);

        $this->returnTheGoodsOf($order);

        $this->assertSame([-6.75, 0.0], [$this->earned(), $this->onTheLedger()]);
    }

    public function test_before_its_migration_has_run_an_order_is_placed_and_settled_as_it_was(): void
    {
        (require database_path('migrations/2027_03_25_100000_say_who_pays_for_a_discount.php'))->down();
        $coupon = $this->aCouponOfThePlatform('SA', 'seller');
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: $coupon->code);
        $this->deliverTheOrder($order);

        $this->assertSame('seller', DB::table('orders')->where('id', $order->id)->value('coupon_discount_bearer'));
        $this->assertSame([100.0, 7.5], $this->commissionRecordedOf($order));
        $this->assertSame(83.25, $this->earned());
        $this->returnTheGoodsOf($order);
        $this->assertSame(0.0, $this->earned());
    }

    public function test_an_order_placed_before_it_was_recorded_is_read_as_it_was(): void
    {
        config([DiscountAgreements::SETTING => false]);
        $coupon = $this->aCouponOfThePlatform('SA', 'inhouse');
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: $coupon->code);
        config([DiscountAgreements::SETTING => true]);
        $this->deliverTheOrder($order);

        $this->assertSame([], $this->sharesOf($order));
        $this->assertSame(93.25, $this->earned());
        $this->returnTheGoodsOf($order);
        $this->assertSame([10.0, 10.0], [$this->earned(), $this->onTheLedger()], 'what the platform paid then stays with the shop, as it did');
    }

    public function test_the_migration_is_not_rolled_back_over_what_was_settled(): void
    {
        $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: $this->aCouponOfThePlatform('SA', 'inhouse')->code);

        $this->expectException(\RuntimeException::class);
        (require database_path(self::SHARES_MIGRATION))->down();
    }

    /** @return array{float, float} */
    private function commissionRecordedOf(object $order): array
    {
        $recorded = DB::table('order_item_commissions')->where('order_id', $order->id)->sole();

        return [round((float) $recorded->commissionable_amount, 4), round((float) $recorded->commission_amount, 4)];
    }

    /** @return array<string, float> */
    private function expensesOf(object $order): array
    {
        return DB::table('transactions')->where(['order_id' => $order->id, 'payment_for' => 'coupon_discount'])->orderBy('paid_by')->pluck('amount', 'paid_by')
            ->map(static fn (mixed $amount): float => round((float) $amount, 4))->all();
    }

    /** @return array{float, float} what refunds took back of the platform's part and of the shop's */
    private function takenBackOf(object $order): array
    {
        $returns = DB::table('order_discount_returns')->where('order_id', $order->id);

        return [round((float) $returns->sum('platform_amount'), 6), round((float) $returns->sum('shop_amount'), 6)];
    }
}
