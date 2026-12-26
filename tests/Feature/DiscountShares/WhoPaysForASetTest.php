<?php

namespace Tests\Feature\DiscountShares;

use App\Models\DiscountAgreement;
use App\Models\ThemeSection;
use App\Services\Checkout\BundleOffers;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\Theme\SectionDataResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\SharesADiscountWithAShop;

/**
 * A set of three products, one of the platform's own at 100, one of a shop's at 60 and one of another shop's at 40, with ten per cent off, through the real
 * checkout. It becomes three orders, and each says who bears what came off its own goods.
 */
class WhoPaysForASetTest extends ApiAddressTestCase
{
    use SharesADiscountWithAShop;

    /** @var list<int> */
    private array $products;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfSharedDiscounts();
        $this->openAnotherShop();
        $this->products = $this->productsOf('SA');
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_each_shop_bears_only_what_it_agreed_to_of_its_own_goods(): void
    {
        $set = $this->aSet('shared', share: 40);
        $this->theShopSays(DiscountAgreement::ACCEPTED, $this->termsOf($set));

        $orders = $this->sellTogether('SA', $this->products);

        $this->assertSame([
            0 => ['set' => ['discount' => 10.0, 'platform' => 10.0, 'shop' => 0.0]],
            self::TILL_SELLER => ['set' => ['discount' => 6.0, 'platform' => 3.6, 'shop' => 2.4]],
            self::ANOTHER_SELLER => ['set' => ['discount' => 4.0, 'platform' => 4.0, 'shop' => 0.0]],
        ], $orders->sortKeys()->map(fn (object $order): array => $this->sharesOf($order))->all(), 'the other shop said nothing');

        foreach ([self::TILL_SELLER => [60, 2.4], self::ANOTHER_SELLER => [40, 0]] as $seller => [$price, $borne]) {
            $this->deliverTheOrder($orders[$seller]);
            $due = round($price - $borne - 0.075 * 0.9 * $price, 4);
            $this->assertSame([$due, $due], [$this->earned($seller), $this->onTheLedger($seller)]);
        }
        $this->assertSame(
            [['admin', 3.6], ['seller', 2.4], ['admin', 4.0]],
            DB::table('transactions')->where('payment_for', 'set_discount')->orderBy('id')->get()->map(static fn (object $row): array => [$row->paid_by, round((float) $row->amount, 4)])->all(),
        );

        foreach ([self::TILL_SELLER, self::ANOTHER_SELLER] as $seller) {
            $this->returnTheGoodsOf($orders[$seller]);
            $this->assertSame([0.0, 0.0], [$this->earned($seller), $this->onTheLedger($seller)]);
        }
    }

    /** @return iterable<string, array{string, int, float}> who pays, the share and what the shop bears of six */
    public static function whoPays(): iterable
    {
        yield 'the platform' => ['platform', 50, 0.0];
        yield 'the shop' => ['shop', 50, 6.0];
        yield 'shared' => ['shared', 25, 1.5];
    }

    #[DataProvider('whoPays')]
    public function test_the_shop_that_agreed_bears_its_part(string $whoPays, int $share, float $borne): void
    {
        $this->theShopSays(DiscountAgreement::ACCEPTED, $this->termsOf($this->aSet($whoPays, $share)));

        $order = $this->sellTogether('SA', $this->products)[self::TILL_SELLER];

        $this->assertSame(['set' => ['discount' => 6.0, 'platform' => 6.0 - $borne, 'shop' => $borne]], $this->sharesOf($order));
    }

    /** A set from before the question was asked has no answer to it, and takes its discount off the platform's own product alone. */
    public function test_a_set_that_does_not_say_who_pays_takes_nothing_off_the_goods_of_a_shop(): void
    {
        $this->sellASet(productIds: $this->products, percent: 10);

        $orders = $this->sellTogether('SA', $this->products);

        $this->assertSame([[], []], [$this->sharesOf($orders[self::TILL_SELLER]), $this->sharesOf($orders[self::ANOTHER_SELLER])]);
        $this->assertSame(['set' => ['discount' => 10.0, 'platform' => 10.0, 'shop' => 0.0]], $this->sharesOf($orders[0]));
    }

    public function test_the_price_on_the_set_is_the_price_that_is_charged(): void
    {
        foreach (['own_products' => 190.0, 'platform' => 180.0, 'shared' => 180.0] as $whoPays => $price) {
            $set = $this->aSet($whoPays);
            $shown = app(SectionDataResolver::class)->bundle($set->settings);
            $this->assertEqualsWithDelta($price, $shown['discounted'], 0.000001, $whoPays);
            $charged = $this->sellTogether('SA', $this->products)->sum(static fn (object $order): float => $order->order_amount - $order->shipping_cost);
            $this->assertEqualsWithDelta($price, $charged, 0.000001, $whoPays);
            $set->delete();
        }
    }

    public function test_off_or_before_the_migration_a_set_is_what_it_was(): void
    {
        $this->aSet('platform');
        config([DiscountAgreements::SETTING => false]);
        $this->startANewRequest();
        $order = $this->sellTogether('SA', $this->products)[self::TILL_SELLER];
        $this->assertSame([[], 0.0], [$this->sharesOf($order), (float) DB::table('order_details')->where('order_id', $order->id)->value('bundle_discount')]);

        config([DiscountAgreements::SETTING => true]);
        (require database_path(self::SHARES_MIGRATION))->down();
        $this->startANewRequest();
        $order = $this->sellTogether('SA', $this->products)[self::TILL_SELLER];
        $this->assertSame(0.0, (float) DB::table('order_details')->where('order_id', $order->id)->value('bundle_discount'));
    }

    /** The coupon comes off what the set has left, and each is borne by its own terms. */
    public function test_a_set_and_a_coupon_on_one_order_are_borne_each_by_its_own_terms(): void
    {
        $this->theShopSays(DiscountAgreement::ACCEPTED, $this->termsOf($this->aSet('shop')));
        $coupon = $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 30);
        $this->theShopSays(DiscountAgreement::ACCEPTED, DiscountTerms::ofCoupon($coupon));

        $order = $this->sellTogether('SA', $this->products, coupon: $coupon->code)[self::TILL_SELLER];

        $this->assertSame([
            'coupon' => ['discount' => 10.0, 'platform' => 7.0, 'shop' => 3.0],
            'set' => ['discount' => 6.0, 'platform' => 0.0, 'shop' => 6.0],
        ], $this->sharesOf($order));
        $this->deliverTheOrder($order);
        $due = 60 - 6 - 3 - 0.075 * 44;
        $this->assertEqualsWithDelta([$due, $due], [$this->earned(), $this->onTheLedger()], 0.00001);
        $this->returnTheGoodsOf($order);
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->onTheLedger()]);
    }

    public function test_dinars_are_shared_to_the_fils(): void
    {
        $products = $this->productsOf('KW', 12.345, 7.777, 3.335);
        $set = $this->aSet('shared', share: 33, products: $products);
        $this->theShopSays(DiscountAgreement::ACCEPTED, $this->termsOf($set));

        $order = $this->sellTogether('KW', $products)[self::TILL_SELLER];
        $share = DB::table('order_discount_shares')->where('order_id', $order->id)->sole();

        $this->assertSame(0.257, round((float) $share->shop_amount, 9), 'a third of 0.7777 less a hundredth, in whole fils');
        $this->assertEqualsWithDelta((float) $share->discount, $share->platform_amount + $share->shop_amount, 1e-9);
        $this->deliverTheOrder($order);
        $this->assertEqualsWithDelta($this->onTheLedger(), $this->earned(), 0.00001);
    }

    /** @return list<int> one of the platform's own, one of a shop's and one of another's */
    private function productsOf(string $country, float $own = 100, float $first = 60, float $second = 40): array
    {
        $like = $country === 'KW' ? self::KUWAITI_PRODUCT : self::SAUDI_PRODUCT;

        return [
            $this->aProductOf(null, $like, 500 + $like, $own),
            $this->aProductOf(self::TILL_SELLER, $like, 600 + $like, $first),
            $this->aProductOf(self::ANOTHER_SELLER, $like, 700 + $like, $second),
        ];
    }

    /** @param list<int>|null $products */
    private function aSet(string $whoPays, int $share = 50, ?array $products = null): ThemeSection
    {
        return $this->sellASet(productIds: $products ?? $this->products, percent: 10, attributes: ['settings' => [
            'product_ids' => implode(',', $products ?? $this->products), 'discount' => 10, 'who_pays' => $whoPays, 'shop_share' => $share,
        ]]);
    }

    private function termsOf(ThemeSection $set): DiscountTerms
    {
        return BundleOffers::termsOfASection(['settings' => $set->settings]);
    }
}
