<?php

namespace Tests\Feature\Coupon;

use App\Http\Middleware\SellerMiddleware;
use App\Http\Middleware\SellerStaffAccessMiddleware;
use App\Models\Seller;
use App\Services\Coupon\CouponDiscount;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A coupon a SELLER types is stored at face value under the single-currency model, on both of the seller's own surfaces (I1-12, I-279).
 *
 * The criterion's evidence covered the admin add route only, and named the rest as "the vendor panel and seller app create path
 * (CouponService::getCouponData)". That name is one path too few: the vendor PANEL goes through `CouponService::getCouponData` and
 * `currencyConverter()`, while the seller APP's `/api/v3/seller/coupon/store` builds the model inline and converts with `Convert::usd()`.
 * Two helpers, two code paths, one typed figure -- so the question of whether a seller's coupon is stored as typed has two answers to read,
 * and the cases below read both.
 *
 * Under the single-currency model both helpers are the identity (`currencyConverter` returns its argument, `Convert::usd` returns
 * `floatval` of it), which is what makes face value provable here without an exchange rate in the way. The cases run a two-decimal riyal
 * and a THREE-decimal Kuwaiti dinar, because a third decimal is where a conversion or a cast loses money, and the column holds it
 * (`decimal(40,20)`).
 *
 * TWO DIVERGENCES BETWEEN THE SURFACES ARE PINNED AS FACTS, not as faults, because neither changes a discount and neither is this
 * criterion's to decide:
 *
 * 1. The CAP of an amount coupon, whose form sends no cap field on either surface. The panel stores 0 (`getCouponData` fills
 *    `max_discount` only for a percentage coupon); the app falls back to the discount (`store` fills it for every
 *    `discount_on_purchase`, from `max_discount` or else `discount`). Nothing reads it for an amount coupon --
 *    `CouponDiscount::of()` hands back the figure untouched unless the type is `percentage` -- which the last case proves by asking it,
 *    rather than leaving the divergence to be read as harmless.
 * 2. The MINIMUM-PURCHASE RULE. `CouponService::checkConditions()` refuses a flat discount above the minimum purchase on the panel; the
 *    app's `store` has no such check and takes the coupon. That is the admin rule the coupon notes warn against confusing with
 *    eligibility, and it is recorded here on the surface where it is absent.
 *
 * Not covered here, and no longer open: a `first_order` coupon on these surfaces, where the app and the panel used to write `customer_id`
 * differently. The owner delegated that question and it was decided on 2026-12-21 -- every write path stores 0, "Owner-register decision
 * §3.19" in docs/gcc/DECISIONS.md -- so the answer is pinned by
 * {@see \Tests\Feature\Coupon\AFirstOrderCouponIsEveryonesOnEverySurfaceTest} rather than by a case added to this file, whose subject is
 * the three money figures and not whose coupon it is.
 */
class SellerCouponIsStoredAtFaceValueTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    private const PERCENTAGE_OFF = 20;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        $this->withoutTheShellMiddleware();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * The single-currency platforms these cases run on: the currency the platform trades in, how many decimals it shows, and the three
     * money figures a seller types. The dinar figures carry a third decimal; the riyal figures are whole minor units.
     *
     * @return array<string, array{array<string, mixed>}>
     */
    public static function singleCurrencyPlatforms(): array
    {
        return [
            'riyal, two decimals' => [[
                'currency' => 'SAR', 'rate' => 1.0, 'decimals' => 2,
                'typed' => ['min_purchase' => 50.0, 'discount' => 5.0, 'max_discount' => 10.0],
            ]],
            'Kuwaiti dinar, three decimals' => [[
                'currency' => 'KWD', 'rate' => 0.307, 'decimals' => 3,
                'typed' => ['min_purchase' => 50.505, 'discount' => 5.505, 'max_discount' => 10.505],
            ]],
        ];
    }

    /** @param array<string, mixed> $platform */
    #[DataProvider('singleCurrencyPlatforms')]
    public function test_the_seller_app_stores_the_flat_discount_and_minimum_the_seller_typed(array $platform): void
    {
        $this->tradeIn(platform: $platform);

        $stored = $this->storeThroughTheApp(coupon: [
            'code' => 'APPFLAT',
            'discount_type' => 'amount',
            'min_purchase' => $platform['typed']['min_purchase'],
            'discount' => $platform['typed']['discount'],
        ]);

        $this->assertSame(
            $platform['typed']['discount'],
            (float) $stored->discount,
            'the seller app stored a flat discount of ' . $stored->discount . ' where the seller typed ' . $platform['typed']['discount']
            . ' in ' . $platform['currency'] . ', which is money the shop either keeps or gives away',
        );
        $this->assertSame(
            $platform['typed']['min_purchase'],
            (float) $stored->min_purchase,
            'the seller app stored a minimum purchase of ' . $stored->min_purchase . ' where the seller typed '
            . $platform['typed']['min_purchase'] . ', so the coupon applies to a different cart than the one the seller chose',
        );
    }

    /** @param array<string, mixed> $platform */
    #[DataProvider('singleCurrencyPlatforms')]
    public function test_the_seller_app_stores_a_percentage_coupons_cap_at_face_value_and_the_percentage_unconverted(array $platform): void
    {
        $this->tradeIn(platform: $platform);

        $stored = $this->storeThroughTheApp(coupon: [
            'code' => 'APPSHARE',
            'discount_type' => 'percentage',
            'min_purchase' => $platform['typed']['min_purchase'],
            'discount' => self::PERCENTAGE_OFF,
            'max_discount' => $platform['typed']['max_discount'],
        ]);

        $this->assertSame(
            $platform['typed']['max_discount'],
            (float) $stored->max_discount,
            'the cap is the only figure that limits a percentage coupon, and the seller app stored ' . $stored->max_discount
            . ' where the seller typed ' . $platform['typed']['max_discount'] . ' ' . $platform['currency'],
        );
        $this->assertSame(
            (float) self::PERCENTAGE_OFF,
            (float) $stored->discount,
            'a percentage is a share and not an amount of money, so it must reach the column as typed and not through a currency helper',
        );
    }

    /**
     * The percentage assertion above has no teeth under a single currency, where `Convert::usd()` is the identity: sending a share
     * through it changes nothing, and a mutation that does so stays green. Here is where it bites. The platform converts from a base
     * currency, so the two MONEY figures are divided by the default currency's rate -- and the share must not be, or a 20 per cent
     * coupon would be stored as 5.33 per cent and the customer would get a quarter of the discount the seller offered.
     */
    public function test_a_percentage_is_a_share_and_not_money_so_the_converting_model_leaves_it_alone(): void
    {
        DB::table('currencies')->where('id', 1)->update(['code' => 'SAR', 'exchange_rate' => 3.75]);
        // The row this world renames to SAR is the installation's own USD row, so renaming it left the store with no USD row at all --
        // and `Convert::usd()` then invented a dollar rate of 1 through its `?? 1`. The figures asserted below are that arithmetic, and
        // they are unchanged by putting the shipped row back at 1: the factor is 3.75 / 1 either way. What changes is that the store is
        // now one the platform actually offers, rather than one whose dollar rate nothing declares, which
        // {@see \App\Services\Money\TheStoresExchangeRate} refuses.
        DB::table('currencies')->insert(['id' => 3, 'name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->where('type', 'currency_model')->update(['value' => json_encode(value: 'multi_currency')]);

        $stored = $this->storeThroughTheApp(coupon: [
            'code' => 'APPSHAREUSD',
            'discount_type' => 'percentage',
            'min_purchase' => 187.5,
            'discount' => self::PERCENTAGE_OFF,
            'max_discount' => 37.5,
        ]);

        $this->assertSame(
            (float) self::PERCENTAGE_OFF,
            (float) $stored->discount,
            'a share was divided by the default currency rate, so the coupon now takes ' . $stored->discount . ' per cent off instead of '
            . self::PERCENTAGE_OFF,
        );
        $this->assertSame(
            [50.0, 10.0],
            [(float) $stored->min_purchase, (float) $stored->max_discount],
            'the two money figures of the same coupon ARE converted, at 3.75 to the dollar: 187.5 and 37.5 as typed are 50 and 10 stored. '
            . 'This is the contrast the case is built on -- if the money stops being converted here the first assertion proves nothing',
        );
    }

    /** @param array<string, mixed> $platform */
    #[DataProvider('singleCurrencyPlatforms')]
    public function test_the_seller_apps_update_route_stores_the_figures_the_seller_typed(array $platform): void
    {
        $this->tradeIn(platform: $platform);
        $couponId = DB::table('coupons')->where('code', 'MINE')->value('id');

        $this->asTheVendor()->putJson('/api/v3/seller/coupon/update/' . $couponId, [
            'coupon_type' => 'discount_on_purchase',
            'discount_type' => 'amount',
            'customer_id' => 0,
            'limit' => 3,
            'code' => 'MINE',
            'title' => 'Edited offer',
            'min_purchase' => $platform['typed']['min_purchase'],
            'discount' => $platform['typed']['discount'],
            'start_date' => now()->toDateString(),
            'expire_date' => now()->addDays(30)->toDateString(),
        ])->assertOk();

        $stored = DB::table('coupons')->where('id', $couponId)->first();

        $this->assertSame(
            [$platform['typed']['discount'], $platform['typed']['min_purchase']],
            [(float) $stored->discount, (float) $stored->min_purchase],
            'an edit is a second write of the same two figures, and a coupon that survives its creation can still lose a decimal here',
        );
    }

    public function test_the_panel_and_the_app_store_one_amount_coupon_two_ways_and_no_discount_follows_from_it(): void
    {
        $this->tradeIn(platform: self::singleCurrencyPlatforms()['Kuwaiti dinar, three decimals'][0]);
        // No cap is typed, because an amount coupon's form sends no cap field on either surface: this is the fallback each write path
        // reaches for when the field is absent, which is where the two of them part.
        $typed = ['min_purchase' => 50.505, 'discount' => 5.505];

        $throughTheApp = $this->storeThroughTheApp(coupon: ['code' => 'APPAMOUNT', 'discount_type' => 'amount'] + $typed);
        $throughThePanel = $this->addThroughThePanel(coupon: ['code' => 'PANELAMOUNT', 'discount_type' => 'amount'] + $typed);

        $this->assertSame(
            [(float) $throughTheApp->discount, (float) $throughTheApp->min_purchase],
            [(float) $throughThePanel->discount, (float) $throughThePanel->min_purchase],
            'the two surfaces of one seller must agree about the discount and the minimum purchase, whatever else they write',
        );
        $this->assertSame(
            [$typed['discount'], 0.0],
            [(float) $throughTheApp->max_discount, (float) $throughThePanel->max_discount],
            'the recorded divergence is the cap: the app stores the discount there and the panel stores nothing. If this fails the two '
            . 'surfaces have been brought into step, which is welcome -- say so here and in I-279 rather than deleting the case',
        );
        $this->assertSame(
            [$typed['discount'], $typed['discount']],
            [
                (float) CouponDiscount::of(
                    eligibleTotal: 400,
                    discountType: $throughTheApp->discount_type,
                    figure: $throughTheApp->discount,
                    maximumDiscount: $throughTheApp->max_discount,
                ),
                (float) CouponDiscount::of(
                    eligibleTotal: 400,
                    discountType: $throughThePanel->discount_type,
                    figure: $throughThePanel->discount,
                    maximumDiscount: $throughThePanel->max_discount,
                ),
            ],
            'and the divergence is inert: a cap of 0 and a cap of 5.505 take the same 5.505 off an eligible 400, because an amount '
            . 'coupon is its own figure and the cap is read for a percentage coupon alone',
        );
    }

    public function test_the_app_takes_a_flat_discount_above_the_minimum_purchase_that_the_panel_refuses(): void
    {
        $this->tradeIn(platform: self::singleCurrencyPlatforms()['riyal, two decimals'][0]);
        $upsideDown = ['min_purchase' => 5.0, 'discount' => 50.0];

        $this->storeThroughTheApp(coupon: ['code' => 'APPUPSIDEDOWN', 'discount_type' => 'amount'] + $upsideDown);

        $this->actAsTheVendorInThePanel();
        $this->post(route('vendor.coupon.add'), $this->panelFields(coupon: ['code' => 'PANELUPSIDEDOWN', 'discount_type' => 'amount'] + $upsideDown));

        $this->assertSame(
            [50.0, null],
            [
                (float) DB::table('coupons')->where('code', 'APPUPSIDEDOWN')->value('discount'),
                DB::table('coupons')->where('code', 'PANELUPSIDEDOWN')->value('discount'),
            ],
            'CouponService::checkConditions() refuses a flat discount above the minimum purchase and the app has no such check, so the '
            . 'same coupon exists on one surface and not the other. Pinned where it is absent; which surface is right is the owner\'s',
        );
    }

    /**
     * Puts the platform in a single currency with the decimals it shows, and nothing else: the storefront switches stay as they ship.
     *
     * @param array<string, mixed> $platform
     */
    private function tradeIn(array $platform): void
    {
        DB::table('currencies')->where('id', 1)->update([
            'name' => $platform['currency'], 'code' => $platform['currency'], 'symbol' => $platform['currency'], 'exchange_rate' => $platform['rate'],
        ]);
        DB::table('business_settings')->updateOrInsert(
            ['type' => 'decimal_point_settings'],
            ['value' => json_encode(value: $platform['decimals'])],
        );
    }

    /**
     * The coupon the seller app's store route writes, read back from the table.
     *
     * @param array<string, mixed> $coupon
     */
    private function storeThroughTheApp(array $coupon): object
    {
        $this->asTheVendor()->postJson('/api/v3/seller/coupon/store', $this->appFields(coupon: $coupon))->assertOk();

        $stored = DB::table('coupons')->where('code', $coupon['code'])->first();
        $this->assertNotNull($stored, 'the seller app wrote no coupon at all for ' . $coupon['code'] . ', so there is no figure to read');

        return $stored;
    }

    /**
     * The coupon the vendor panel's add route writes, read back from the table.
     *
     * @param array<string, mixed> $coupon
     */
    private function addThroughThePanel(array $coupon): object
    {
        $this->actAsTheVendorInThePanel();
        $this->post(route('vendor.coupon.add'), $this->panelFields(coupon: $coupon));

        $stored = DB::table('coupons')->where('code', $coupon['code'])->first();
        $this->assertNotNull($stored, 'the vendor panel wrote no coupon at all for ' . $coupon['code'] . ', so there is no figure to read');

        return $stored;
    }

    /**
     * @param array<string, mixed> $coupon
     * @return array<string, mixed>
     */
    private function appFields(array $coupon): array
    {
        return $coupon + [
            'coupon_type' => 'discount_on_purchase',
            'customer_id' => 0,
            'limit' => 5,
            'title' => 'Seller app offer',
            'start_date' => now()->toDateString(),
            'expire_date' => now()->addDays(30)->toDateString(),
        ];
    }

    /**
     * @param array<string, mixed> $coupon
     * @return array<string, mixed>
     */
    private function panelFields(array $coupon): array
    {
        return $this->appFields(coupon: $coupon) + ['coupon_bearer' => 'seller'];
    }

    private function asTheVendor(): static
    {
        return $this->withHeader('Authorization', 'Bearer ' . self::VENDOR_TOKEN);
    }

    private function actAsTheVendorInThePanel(): void
    {
        $this->withoutMiddleware([SellerMiddleware::class, SellerStaffAccessMiddleware::class]);
        $this->actingAs((new Seller())->forceFill(['id' => self::VENDOR, 'f_name' => 'Vendor']), 'seller');
    }
}
