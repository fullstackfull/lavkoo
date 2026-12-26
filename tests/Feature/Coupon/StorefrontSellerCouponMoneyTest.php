<?php

namespace Tests\Feature\Coupon;

use App\Http\Middleware\SellerMiddleware;
use App\Http\Middleware\SellerStaffAccessMiddleware;
use App\Models\Seller;
use App\Models\Coupon;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\CouponCountry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * What a SELLER's coupon is worth, and whose storefront offers it, when the seller works in a market that trades in its own currency
 * (i:285's last clause; GCC-05 slice 5).
 *
 * The admin's coupon tool was given the storefront's money in round 13: the form names a storefront, the route carries
 * `money.market:coupon`, and `CouponService::getAddData()` ends with `CouponCountry::attributesOfNewCoupon()`, so a Kuwaiti coupon is
 * stored as typed, at rate one, and offered by Kuwait alone. The two SELLER tools were left, and GCC-05 said why: "all Saudi until
 * sellers have markets". Sellers have markets now -- `seller_market_scopes` and `SellerMarketScope` are on this tree, and
 * `ProductService` already asks `newProductAttributes()` so a seller's new PRODUCT lands in the market they hold -- so the condition
 * that sentence waited on is met, and these cases measure what the coupon tools do with it.
 */
class StorefrontSellerCouponMoneyTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use BuildsStorefrontCouponWorld;
    use GrantsSellerMarkets;
    use RestoresLanguageFiles;

    /** The rate the platform converts at, so a figure typed in another currency is divided by it. */
    private const RIYAL_RATE = 3.75;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        $this->withoutTheShellMiddleware();
        $this->runCouponCountryMigration();
        $this->createTheMarketGrantTable();

        DB::table('currencies')->insert([
            'id' => 2, 'name' => 'Kuwaiti Dinar', 'code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 1, 'status' => 1,
        ]);
        // `BuildsCouponOwnershipWorld` seeds row 1 as SAR, so this world held no USD row and `Convert::usd()` invented a dollar rate of
        // 1 through its `?? 1`. Every figure asserted below is that arithmetic and is unchanged by putting the shipped row back at 1 --
        // the factor stays RIYAL_RATE / 1 -- but the store becomes one the platform offers rather than one whose dollar rate nothing
        // declares, which {@see \App\Services\Money\TheStoresExchangeRate} refuses.
        DB::table('currencies')->insert([
            'id' => 3, 'name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'status' => 1,
        ]);
        DB::table('business_settings')->where('type', 'currency_model')->update(['value' => json_encode('multi_currency')]);
        DB::table('currencies')->where('id', 1)->update(['exchange_rate' => self::RIYAL_RATE]);

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            SellerMarketScope::SWITCH => true,
        ]);

        $this->grantMarket(sellerId: self::VENDOR, market: 'KW');

        CouponCountry::flush();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * The two surfaces a seller types a coupon on, and how each one is driven.
     *
     * @return array<string, array{string}>
     */
    public static function theSellersTwoSurfaces(): array
    {
        return ['the vendor panel' => ['panel'], 'the seller app' => ['app']];
    }

    #[DataProvider('theSellersTwoSurfaces')]
    public function test_a_sellers_coupon_is_stored_in_the_money_of_the_market_they_work_in(string $surface): void
    {
        $stored = $this->sellerTypesACoupon(surface: $surface, code: 'KWSELLER', minimum: '10.505', discount: '1.505');

        $this->assertEqualsWithDelta(10.505, (float) $stored->min_purchase, 0.0000001, $surface
            . ' stored a minimum purchase of ' . $stored->min_purchase . ' for a seller who typed 10.505 in the dinars of the market'
            . ' they work in: 2.801 is that figure divided by the riyal rate of ' . self::RIYAL_RATE);
        $this->assertEqualsWithDelta(1.505, (float) $stored->discount, 0.0000001, $surface
            . ' stored a discount of ' . $stored->discount . ' where the seller typed 1.505 dinars');
    }

    #[DataProvider('theSellersTwoSurfaces')]
    public function test_a_sellers_coupon_belongs_to_the_market_they_work_in(string $surface): void
    {
        $stored = $this->sellerTypesACoupon(surface: $surface, code: 'KWSELLER', minimum: '10.505', discount: '1.505');

        $this->assertSame('KW', $stored->storefront_country, $surface
            . ' stored the coupon with storefront_country ' . var_export($stored->storefront_country, true)
            . ': NULL is the default storefront\'s coupon, in the platform\'s money, so Kuwait would never offer it and Saudi Arabia would');
        $this->assertContains('KWSELLER', $this->codesOfferedBy('KW'), 'the market the seller works in does not offer their own coupon');
        $this->assertNotContains('KWSELLER', $this->codesOfferedBy('SA'), 'the default storefront offers a coupon typed in another currency');
    }

    #[DataProvider('theSellersTwoSurfaces')]
    public function test_a_seller_who_holds_no_market_writes_what_this_surface_has_always_written(string $surface): void
    {
        DB::table(SellerMarketScope::TABLE)->delete();

        $stored = $this->sellerTypesACoupon(surface: $surface, code: 'NOGRANT', minimum: '10.505', discount: '1.505');

        $this->assertEqualsWithDelta(10.505 / self::RIYAL_RATE, (float) $stored->min_purchase, 0.0000001, $surface
            . ' changed what it writes for a shop that holds no market, which is every shop while the grant is unused');
        $this->assertNull($stored->storefront_country, $surface . ' stamped a market on the coupon of a shop that holds none');
    }

    public function test_the_panel_asks_a_shop_that_holds_more_than_one_market_which_one_a_coupon_is_for(): void
    {
        $this->grantMarket(sellerId: self::VENDOR, market: 'AE');
        $this->actAsTheVendorInThePanel();

        $this->post(route('vendor.coupon.add'), $this->couponFields(code: 'TWOMARKETS', minimum: '10.505', discount: '1.505'));
        $this->assertDatabaseMissing('coupons', ['code' => 'TWOMARKETS']);
        $this->post(route('vendor.coupon.add'), [SellerMarketScope::REQUEST_FIELD => 'QA'] + $this->couponFields(code: 'TWOMARKETS', minimum: '10.505', discount: '1.505'));
        $this->assertDatabaseMissing('coupons', ['code' => 'TWOMARKETS']);

        $this->post(route('vendor.coupon.add'), [SellerMarketScope::REQUEST_FIELD => 'KW'] + $this->couponFields(code: 'TWOMARKETS', minimum: '10.505', discount: '1.505'));
        $stored = DB::table('coupons')->where('code', 'TWOMARKETS')->first();

        $this->assertSame('KW', $stored?->storefront_country, 'the coupon does not belong to the market the shop named on the form');
        $this->assertEqualsWithDelta(10.505, (float) $stored->min_purchase, 0.0000001, 'the figure was not read in the money of the market that was named');
    }

    #[DataProvider('theSellersTwoSurfaces')]
    public function test_an_edit_re_types_the_figures_in_the_coupons_own_market_and_leaves_that_market_alone(string $surface): void
    {
        $stored = $this->sellerTypesACoupon(surface: $surface, code: 'KWSELLER', minimum: '10.505', discount: '1.505');
        // The grant goes away between the two writes, so a market read from the seller rather than from the coupon is now NULL: an edit
        // that re-asked which market the seller works in would re-type these figures in the platform's money and lose the country.
        DB::table(SellerMarketScope::TABLE)->delete();

        $edited = $this->sellerEditsTheCoupon(surface: $surface, id: (int) $stored->id, minimum: '20.250', discount: '2.250');

        $this->assertSame('KW', $edited->storefront_country, $surface
            . ' moved the coupon to storefront_country ' . var_export($edited->storefront_country, true)
            . ' on an edit: a coupon\'s amounts are typed in one currency and its country never changes, which is why the admin\'s own'
            . ' edit leaves it alone');
        $this->assertEqualsWithDelta(20.250, (float) $edited->min_purchase, 0.0000001, $surface
            . ' re-typed the minimum purchase as ' . $edited->min_purchase . ', not the 20.250 dinars the seller typed into the coupon\'s'
            . ' own market');
        $this->assertEqualsWithDelta(2.250, (float) $edited->discount, 0.0000001, $surface
            . ' re-typed the discount as ' . $edited->discount . ' where the seller typed 2.250 dinars');
    }

    /** The codes a storefront may offer, through the scope every coupon read asks. */
    private function codesOfferedBy(string $country): array
    {
        return Coupon::forStorefront($country)->pluck('code')->all();
    }

    /** The seller the market is granted to, as the shared world creates them. */
    private const VENDOR = 5;

    /** The token that world gave that seller, which is how the app's own middleware signs them in. */
    private const VENDOR_TOKEN = 'vendor-five-bearer-token-0123456789abcdef';

    private function asTheVendor(): static
    {
        return $this->withHeader('Authorization', 'Bearer ' . self::VENDOR_TOKEN);
    }

    private function actAsTheVendorInThePanel(): void
    {
        $this->withoutMiddleware([SellerMiddleware::class, SellerStaffAccessMiddleware::class]);
        $this->actingAs((new Seller())->forceFill(['id' => self::VENDOR, 'f_name' => 'Vendor']), 'seller');
    }

    private function sellerEditsTheCoupon(string $surface, int $id, string $minimum, string $discount): object
    {
        $fields = [
            'coupon_type' => 'discount_on_purchase',
            'coupon_bearer' => 'seller',
            'customer_id' => 1,
            'limit' => 11,
            'discount_type' => 'amount',
            'discount' => $discount,
            'min_purchase' => $minimum,
            'code' => 'KWSELLER',
            'title' => 'Edited offer',
            'start_date' => '2026-01-01',
            'expire_date' => '2030-01-01',
        ];

        if ($surface === 'app') {
            $this->asTheVendor()->putJson('/api/v3/seller/coupon/update/' . $id, $fields)->assertOk();
        } else {
            $this->actAsTheVendorInThePanel();
            $this->post(route('vendor.coupon.update', $id), $fields);
        }

        $edited = DB::table('coupons')->where('id', $id)->first();
        $this->assertNotNull($edited, $surface . ' lost the coupon it was editing');

        return $edited;
    }

    private function sellerTypesACoupon(string $surface, string $code, string $minimum, string $discount): object
    {
        $fields = $this->couponFields(code: $code, minimum: $minimum, discount: $discount);

        if ($surface === 'app') {
            $this->asTheVendor()->postJson('/api/v3/seller/coupon/store', $fields)->assertOk();
        } else {
            $this->actAsTheVendorInThePanel();
            $this->post(route('vendor.coupon.add'), $fields);
        }

        $stored = DB::table('coupons')->where('code', $code)->first();
        $this->assertNotNull($stored, $surface . ' wrote no coupon at all');

        return $stored;
    }

    /** @return array<string, int|string> */
    private function couponFields(string $code, string $minimum, string $discount): array
    {
        return [
            'coupon_type' => 'discount_on_purchase',
            'coupon_bearer' => 'seller',
            'customer_id' => 1,
            'limit' => 10,
            'discount_type' => 'amount',
            'discount' => $discount,
            'min_purchase' => $minimum,
            'code' => $code,
            'title' => 'Seller offer',
            'start_date' => '2026-01-01',
            'expire_date' => '2030-01-01',
        ];
    }
}
