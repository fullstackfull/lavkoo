<?php

namespace Tests\Feature\DiscountShares;

use App\Models\DiscountAgreement;
use App\Services\Checkout\BundleOffers;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\Marketplace\TheLedgerFollowsAnEdit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\SharesADiscountWithAShop;

/** An order that is edited is shared again, over what it holds now and by the terms it was placed under, whatever was agreed or changed since. */
class AnEditKeepsTheTermsOfTheSaleTest extends ApiAddressTestCase
{
    use SharesADiscountWithAShop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfSharedDiscounts();
        config([TheLedgerFollowsAnEdit::SETTING => true]);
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
    public function test_the_coupon_is_laid_on_the_new_lines_by_the_shares_of_the_sale(string $country, int $product): void
    {
        $coupon = $this->aCouponOfThePlatform($country, 'shared', discount: 10, shopShare: 40, attributes: ['discount_type' => 'percentage', 'max_discount' => 1000]);
        $terms = DiscountTerms::ofCoupon($coupon);
        $this->theShopSays(DiscountAgreement::ACCEPTED, $terms);
        $order = $this->sellThroughTheCheckout(country: $country, productId: $product, price: 100, coupon: $coupon->code);
        $this->assertSame(['coupon' => ['discount' => 10.0, 'platform' => 6.0, 'shop' => 4.0]], $this->sharesOf($order));

        // The shop ends its agreement and the platform takes all of the coupon on itself: neither reaches an order that is placed.
        $this->theShopSays(DiscountAgreement::ENDED, $terms);
        $coupon->forceFill(['coupon_bearer' => 'inhouse'])->save();
        $added = $this->anotherProductLike($product, price: 50);
        $this->saveTheOrderAs($order, [$product => 100, $added => 50]);

        $this->assertSame(['coupon' => ['discount' => 15.0, 'platform' => 9.0, 'shop' => 6.0]], $this->sharesOf($order));
        $this->assertSame('shared', DB::table('orders')->where('id', $order->id)->value('coupon_discount_bearer'));
        $this->assertSame(1, DB::table('order_discount_shares')->where('order_id', $order->id)->whereNotNull('replaced_at')->count(), 'the first share is kept');

        $this->deliverTheOrder($order);
        $due = 150 - 6 - 0.075 * 135;
        $this->assertEqualsWithDelta([$due, $due], [$this->earned(), $this->onTheLedger()], 0.0051);

        foreach (DB::table('order_details')->where('order_id', $order->id)->pluck('id') as $line) {
            $this->giveBackTheLine($order, $line);
        }
        $this->assertEqualsWithDelta([0.0, 0.0], [$this->earned(), $this->onTheLedger()], 0.00001);
    }

    public function test_a_line_that_leaves_the_order_takes_its_share_with_it(): void
    {
        $products = [self::SAUDI_PRODUCT, $this->aProductOf(self::TILL_SELLER, self::SAUDI_PRODUCT, 601, 60), $this->aProductOf(self::TILL_SELLER, self::SAUDI_PRODUCT, 701, 40)];
        $this->giveTheTillItsOwnStock(productId: self::SAUDI_PRODUCT);
        DB::table('products')->where('id', self::SAUDI_PRODUCT)->update(['unit_price' => 100, 'discount' => 0]);
        $set = $this->sellASet(productIds: $products, percent: 10, attributes: ['settings' => [
            'product_ids' => implode(',', $products), 'discount' => 10, 'who_pays' => 'shared', 'shop_share' => 50,
        ]]);
        $this->theShopSays(DiscountAgreement::ACCEPTED, BundleOffers::termsOfASection(['settings' => $set->settings]));
        $order = $this->sellTogether('SA', $products)[self::TILL_SELLER];
        $this->assertSame(['set' => ['discount' => 20.0, 'platform' => 10.0, 'shop' => 10.0]], $this->sharesOf($order));

        $this->saveTheOrderAs($order, [$products[0] => 100, $products[1] => 60]);

        $shares = $this->sharesOf($order);
        $this->assertSame(['set' => ['discount' => 16.0, 'platform' => 8.0, 'shop' => 8.0]], $shares);
        $this->deliverTheOrder($order);
        $this->assertEqualsWithDelta($this->onTheLedger(), $this->earned(), 0.0051);
        $this->assertEqualsWithDelta(160 - 8 - 0.075 * 144, $this->onTheLedger(), 0.0051);
    }
}
