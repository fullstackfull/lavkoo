<?php

namespace Tests\Feature\Coupon;

use App\Models\Coupon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\SharesADiscountWithAShop;

/** An order that is edited keeps the coupon it was sold with, on the terms it was sold on, whatever became of the coupon since. */
class AnEditKeepsTheCouponOfTheSaleTest extends ApiAddressTestCase
{
    use SharesADiscountWithAShop;

    private const EVERY_SHOP = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfSharedDiscounts();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();

        parent::tearDown();
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function whatBecameOfTheCoupon(): iterable
    {
        yield 'nothing' => [['title' => 'Another title']];
        yield 'it ended' => [['expire_date' => '2020-02-01']];
        yield 'it was switched off' => [['status' => 0]];
        yield 'it was moved to a later start' => [['start_date' => '2099-01-01']];
        yield 'it was given to another shop' => [['seller_id' => self::ANOTHER_SELLER]];
        yield 'it gives less now' => [['discount' => 5]];
        yield 'the shop is asked to pay for it now' => [['coupon_bearer' => 'seller']];
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('whatBecameOfTheCoupon')]
    public function test_a_percentage_is_taken_of_what_the_order_holds_now(array $change): void
    {
        $coupon = $this->aPercentageForEveryShop('KW');
        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 100, coupon: $coupon->code);
        $sold = $this->couponOf($order);
        $this->assertEquals(10.0, $sold['discount'], 'or this proves nothing');

        DB::table('coupons')->where('id', $coupon->id)->update($change);
        $this->saveTheOrderAs($order, [self::KUWAITI_PRODUCT => 100, $this->anotherProductLike(self::KUWAITI_PRODUCT, price: 50) => 50]);

        $this->assertEquals(['discount' => 15.0] + $sold, $this->couponOf($order));
        $this->assertEqualsWithDelta(15.0, $this->sharesOf($order)['coupon']['discount'], 0.00001);
    }

    public function test_an_amount_stays_the_amount_the_order_got_of_it(): void
    {
        $this->openAnotherShop();
        $products = [$this->aProductOf(self::TILL_SELLER, self::SAUDI_PRODUCT, 601, 100), $this->aProductOf(self::ANOTHER_SELLER, self::SAUDI_PRODUCT, 602, 300)];
        // The least a basket has to hold was held by the two orders together.
        $coupon = $this->aCouponOfThePlatform('SA', 'inhouse', attributes: ['seller_id' => self::EVERY_SHOP, 'discount_type' => 'amount', 'discount' => 20, 'min_purchase' => 350]);
        $order = $this->sellTogether('SA', $products, coupon: $coupon->code)[self::TILL_SELLER];
        $this->assertEquals(5.0, $this->couponOf($order)['discount'], 'a quarter of the basket, or this proves nothing');

        $this->saveTheOrderAs($order, [601 => 100, $this->aProductOf(self::TILL_SELLER, self::SAUDI_PRODUCT, 603, 50) => 50]);

        $this->assertEquals(['discount' => 5.0, 'code' => $coupon->code, 'bearer' => 'inhouse'], $this->couponOf($order));
    }

    /** Nothing says any more whether it was an amount or a percentage, so the customer keeps the part that belongs to the goods and gets none for new ones. */
    public function test_a_coupon_that_is_gone_goes_down_with_the_goods_and_not_up_with_them(): void
    {
        $coupon = $this->aPercentageForEveryShop('SA');
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: $coupon->code);
        $sold = $this->couponOf($order);
        $another = $this->anotherProductLike(self::SAUDI_PRODUCT, price: 50);
        Coupon::withoutGlobalScopes()->whereKey($coupon->id)->delete();

        $this->saveTheOrderAs($order, [self::SAUDI_PRODUCT => 100, $another => 50]);
        $this->assertEquals($sold, $this->couponOf($order));

        $this->saveTheOrderAs($order, [$another => 50]);
        $this->assertEqualsWithDelta(10 * 50 / 150, $this->couponOf($order)['discount'], 0.00001);
    }

    public function test_goods_below_the_least_the_coupon_asks_for_lose_it_and_the_order_says_as_one_sold_without_a_coupon(): void
    {
        $coupon = $this->aPercentageForEveryShop('SA', ['min_purchase' => 80]);
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: $coupon->code);

        $this->assertEquals(10.0, $this->couponOf($order)['discount'], 'or this proves nothing');

        $this->saveTheOrderAs($order, [$this->anotherProductLike(self::SAUDI_PRODUCT, price: 50) => 50]);

        // The column takes no null on a real installation, where writing one refused the edit whole.
        $this->assertEquals(['discount' => 0.0, 'code' => null, 'bearer' => 'inhouse'], $this->couponOf($order));
    }

    /** @param array<string, mixed> $attributes */
    private function aPercentageForEveryShop(string $country, array $attributes = []): Coupon
    {
        return $this->aCouponOfThePlatform($country, 'inhouse', attributes: $attributes + [
            'seller_id' => self::EVERY_SHOP, 'discount_type' => 'percentage', 'discount' => 10, 'max_discount' => 1000,
        ]);
    }

    /** @return array{discount: float, code: string|null, bearer: string|null} */
    private function couponOf(object $order): array
    {
        $row = DB::table('orders')->where('id', $order->id)->first();

        return ['discount' => round((float) $row->discount_amount, 6), 'code' => $row->coupon_code, 'bearer' => $row->coupon_discount_bearer];
    }
}
