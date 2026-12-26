<?php

namespace Tests\Feature\Pos;

use App\Models\ExperienceCampaign;
use App\Services\Coupon\CouponAllowance;
use App\Services\Coupon\CouponRedemption;
use App\Services\Storefront\CouponCountry;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCampaignCoupons;

/**
 * Whose word a coupon is at the seller app's till: the shop's own row, found by its code, and nothing the body says about it.
 *
 * MEASURED before the repair, through this route. One line of a 100.00 product, `coupon_code` "I-MADE-THIS-UP", `coupon_discount_amount`
 * 5000 and `cart` sent as an object holding the line and the keys `coupon_code` and `coupon_bearer: inhouse` was answered 200. The order
 * said `order_amount` -4900, `discount_amount` 5000, `discount_type` coupon_discount, `coupon_discount_bearer` inhouse, and settling it added
 * the 5000 to that shop's `total_earning`, which the shop may ask to withdraw, with an expense written against the platform. The honest app
 * sends `cart` as a list, so an honest coupon recorded no type and named the PLATFORM as the bearer of a discount the shop gave.
 *
 * The rule is `Services\Pos\SellerAppTillCoupon`, asked by `coupon/check-coupon` and by the sale, so the first test of each group asks both.
 */
class TheSellerAppsTillTakesTheShopsOwnCouponTest extends SellerAppTillTestCase
{
    use BuildsCampaignCoupons;

    /** What the order of one unit at 100.00 says of the shop's coupon, which takes 10.00 off. */
    private const TEN_OFF_AT_THE_SHOPS_COST = [
        'order_amount' => 90.0, 'discount_amount' => 10.0, 'coupon_code' => self::COUPON, 'discount_type' => 'coupon_discount', 'bearer' => 'seller',
    ];

    private const NO_COUPON = [
        'order_amount' => 100.0, 'discount_amount' => 0.0, 'coupon_code' => null, 'discount_type' => null, 'bearer' => 'inhouse',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 100.0);
    }

    /** Sells what the shop's coupon stands beside, saying that this much of a discount stood on the screen. */
    private function sellWithTheCoupon(mixed $discountOnTheScreen, int $units = 1, ?string $idempotencyKey = null): TestResponse
    {
        return $this->sellInTheApp(
            cart: [$this->lineOf(self::PRODUCT, quantity: $units)],
            body: ['coupon_code' => self::COUPON, 'coupon_discount_amount' => $discountOnTheScreen],
            idempotencyKey: $idempotencyKey,
        );
    }

    /** The answer the cashier who typed the code was given. */
    private function theCountersAnswer(float $goods): array
    {
        $answer = $this->asTheApp('coupon/check-coupon', ['code' => self::COUPON, 'user_id' => self::CUSTOMER, 'order_amount' => $goods]);

        return ['status' => $answer->status(), 'discount' => $answer->json('coupon_discount_amount'), 'message' => $answer->json('message')];
    }

    /** What the order says about its coupon, which is what the settlement of the sale reads to decide who pays for it. */
    private function whatTheOrderSaysOfItsCoupon(): array
    {
        $order = $this->lastOrder();

        return [
            'order_amount' => (float) $order->order_amount, 'discount_amount' => (float) $order->discount_amount,
            'coupon_code' => $order->coupon_code, 'discount_type' => $order->discount_type, 'bearer' => $order->coupon_discount_bearer,
        ];
    }

    // ---- an honest app ------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: array<string, mixed>, 1: float}> the coupon's row, and what it takes off two units of 100.00 */
    public static function couponsTheCounterGrants(): array
    {
        return [
            'an amount' => [['discount' => 7.77], 7.77],
            'a percentage of the goods' => [['discount' => 5, 'discount_type' => 'percentage', 'max_discount' => 50], 10.0],
            'a percentage held at its cap' => [['discount' => 50, 'discount_type' => 'percentage', 'max_discount' => 30], 30.0],
            'one every shop may take' => [['seller_id' => 0], 10.0],
            'one made for this customer' => [['customer_id' => self::CUSTOMER], 10.0],
            'one whose minimum the goods just reach' => [['min_purchase' => 200], 10.0],
        ];
    }

    #[DataProvider('couponsTheCounterGrants')]
    public function test_the_sale_takes_off_what_the_cashier_was_told_and_the_shop_bears_it(array $coupon, float $discount): void
    {
        $this->makeTheShopsCoupon($coupon);

        $told = $this->theCountersAnswer(goods: 200.0);
        $this->sellWithTheCoupon($told['discount'], units: 2)->assertOk();

        $this->assertSame([200, $discount], [$told['status'], (float) $told['discount']]);
        $this->assertSame(
            ['order_amount' => 200.0 - $discount, 'discount_amount' => $discount] + self::TEN_OFF_AT_THE_SHOPS_COST,
            $this->whatTheOrderSaysOfItsCoupon(),
        );
        $this->assertSame(200.0 - $discount, $this->takenFromTheWallet());
    }

    /** The posted amount says that a coupon stood on the screen, and nothing about how much it was. */
    public function test_a_posted_amount_decides_no_figure(): void
    {
        $this->makeTheShopsCoupon();

        foreach ([0.01, 5000, '9'] as $posted) {
            $this->sellWithTheCoupon($posted)->assertOk();

            $this->assertSame(self::TEN_OFF_AT_THE_SHOPS_COST, $this->whatTheOrderSaysOfItsCoupon());
        }
    }

    /**
     * Any edit of the cart takes the coupon off the app's screen and leaves its code in the app (`CartController`: `couponAmount = 0`,
     * `couponCode` untouched), so the body of the sale names a coupon the customer was not promised.
     */
    public function test_a_code_the_app_left_behind_is_a_sale_without_a_coupon(): void
    {
        $this->makeTheShopsCoupon();

        foreach ([0, null, ''] as $noDiscountOnTheScreen) {
            $this->sellWithTheCoupon($noDiscountOnTheScreen)->assertOk();

            $this->assertSame(self::NO_COUPON, $this->whatTheOrderSaysOfItsCoupon());
        }
    }

    // ---- a hostile client ---------------------------------------------------------------------------------------------

    /** The body the defect was measured with. */
    public function test_a_code_nobody_made_is_refused_and_nothing_is_written(): void
    {
        $answer = $this->sellInTheApp([$this->lineOf(self::PRODUCT)], [
            'cart' => ['0' => $this->lineOf(self::PRODUCT), 'coupon_code' => 'I-MADE-THIS-UP', 'coupon_bearer' => 'inhouse'],
            'coupon_code' => 'I-MADE-THIS-UP', 'coupon_discount_amount' => 5000,
        ], idempotencyKey: 'hostile-sale');

        $this->assertRefusedOnTheScreen($answer, 'The coupon is not valid');
    }

    /** Beside a coupon of the shop's own, the same keys name nothing either: not the type, not the amount and not who bears it. */
    public function test_nothing_among_the_keys_of_the_cart_names_a_coupon(): void
    {
        $this->makeTheShopsCoupon();
        $cart = ['0' => $this->lineOf(self::PRODUCT)] + [
            'coupon_code' => 'PLATFORM50', 'coupon_bearer' => 'inhouse', 'coupon_discount' => 5000, 'coupon_title' => 'x',
            'discount_type' => 'free_delivery',
        ];

        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], [
            'cart' => $cart, 'coupon_code' => self::COUPON, 'coupon_discount_amount' => 5000,
        ])->assertOk();
        $withACoupon = $this->whatTheOrderSaysOfItsCoupon();
        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['cart' => $cart])->assertOk();

        $this->assertSame(self::TEN_OFF_AT_THE_SHOPS_COST, $withACoupon);
        $this->assertSame(self::NO_COUPON, $this->whatTheOrderSaysOfItsCoupon());
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function couponsNoTillOfThisShopCouldTake(): array
    {
        return [
            "another shop's" => [['seller_id' => self::SELLER_ID + 1]],
            'borne by the platform, for its own goods' => [['coupon_bearer' => 'inhouse', 'added_by' => 'admin', 'seller_id' => null]],
            'borne by the platform, for every shop' => [['coupon_bearer' => 'inhouse', 'added_by' => 'admin', 'seller_id' => 0]],
            'borne by the platform, for this shop' => [['coupon_bearer' => 'inhouse', 'added_by' => 'admin']],
            'free delivery' => [['coupon_type' => 'free_delivery']],
            'first order' => [['coupon_type' => 'first_order']],
        ];
    }

    #[DataProvider('couponsNoTillOfThisShopCouldTake')]
    public function test_a_coupon_no_till_of_this_shop_could_take_is_refused_at_the_sale_as_it_is_at_the_counter(array $coupon): void
    {
        $this->makeTheShopsCoupon($coupon);

        $told = $this->theCountersAnswer(goods: 100.0);
        $answer = $this->sellWithTheCoupon(10);

        $this->assertSame([202, null], [$told['status'], $told['discount']]);
        $this->assertRefusedOnTheScreen($answer, $told['message']);
    }

    // ---- a sale made without a connection and posted later ------------------------------------------------------------

    /**
     * What became of the coupon since the counter took it, and what the counter says of it now.
     *
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function couponsThatLapsed(): array
    {
        return [
            'expired' => [['expire_date' => now()->subDay()->toDateString()], 'The coupon is not valid'],
            // Two days, because this is read before the application has set its time zone: tomorrow in UTC is today in Dhaka after 18:00.
            'not started' => [['start_date' => now()->addDays(2)->toDateString()], 'The coupon is not valid'],
            'switched off' => [['status' => 0], 'The coupon is not valid'],
            'used up' => [['limit' => 0], 'The coupon is not valid'],
            'made for another customer than the one served now' => [['customer_id' => self::CUSTOMER + 1], 'The coupon is not valid'],
            'a minimum the goods no longer reach' => [['min_purchase' => 100.01], 'The order is below the minimum purchase amount'],
        ];
    }

    /**
     * The goods and the cash changed hands when the counter took the coupon, and nothing in the body says the sale is older than the request.
     * A refusal would leave a finished sale in the app's outbox for good, so it is written with the row's own figure and its own bearer: the
     * shop, which may take any amount off its own sale as an extra discount, and never the platform.
     */
    #[DataProvider('couponsThatLapsed')]
    public function test_a_coupon_that_lapsed_since_the_counter_took_it_still_sells_and_the_shop_bears_it(array $since, string $toldNow): void
    {
        $this->makeTheShopsCoupon($since);

        $told = $this->theCountersAnswer(goods: 100.0);
        $sale = $this->sellWithTheCoupon(10, idempotencyKey: 'an-offline-sale');

        $this->assertSame([202, null, $toldNow], [$told['status'], $told['discount'], $told['message']]);
        $sale->assertOk();
        $this->assertSame(self::TEN_OFF_AT_THE_SHOPS_COST, $this->whatTheOrderSaysOfItsCoupon());
    }

    /** The outbox sends the identical body under the identical key until it is answered. A coupon deleted between two sends changes nothing. */
    public function test_a_replayed_sale_is_answered_with_the_first_order_even_after_its_coupon_is_gone(): void
    {
        $this->makeTheShopsCoupon(['expire_date' => now()->subDay()->toDateString()]);

        $first = $this->sellWithTheCoupon(10, idempotencyKey: 'an-offline-sale')->assertOk()->json('order_id');
        DB::table('coupons')->delete();
        $again = $this->sellWithTheCoupon(10, idempotencyKey: 'an-offline-sale')->assertOk()->json('order_id');

        $this->assertNotNull($first);
        $this->assertSame($first, $again);
        $this->assertSame([1, 1, 90.0], [DB::table('orders')->count(), DB::table('wallet_transactions')->count(), $this->takenFromTheWallet()]);
        $this->assertSame(99, (int) DB::table('products')->where('id', self::PRODUCT)->value('current_stock'));
    }

    // ---- the figures of the body --------------------------------------------------------------------------------------

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function figuresTheQuoteAlreadyRefuses(): array
    {
        return [
            'a coupon amount below nothing' => [['coupon_discount_amount' => -1], 'coupon_discount_amount'],
            'a word for a coupon amount' => [['coupon_discount_amount' => 'ten'], 'coupon_discount_amount'],
            'an extra discount below nothing' => [['extra_discount' => -5], 'extra_discount'],
            'a word for an extra discount' => [['extra_discount' => 'five'], 'extra_discount'],
            'a third type of extra discount' => [['extra_discount' => 5, 'extra_discount_type' => 'half'], 'extra_discount_type'],
        ];
    }

    #[DataProvider('figuresTheQuoteAlreadyRefuses')]
    public function test_the_sale_refuses_a_discount_field_the_quote_refuses(array $fields, string $refused): void
    {
        $quote = $this->asTheApp('pos/get-tax-amount', ['cart' => [$this->lineOf(self::PRODUCT)]] + $fields);
        $sale = $this->sellInTheApp([$this->lineOf(self::PRODUCT)], $fields);

        foreach ([$quote, $sale] as $answer) {
            $this->assertSame(403, $answer->status());
            $this->assertSame([$refused], array_column($answer->json('errors'), 'code'));
        }
        $this->assertNothingWasSold();
    }

    public function test_a_code_that_is_not_a_word_is_refused(): void
    {
        $answer = $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['coupon_code' => [self::COUPON], 'coupon_discount_amount' => 10]);

        $this->assertSame([403, ['coupon_code']], [$answer->status(), array_column($answer->json('errors'), 'code')]);
        $this->assertNothingWasSold();
    }

    /** The panels refuse a counter discounted past its own goods before the cashier may pay for it. This till wrote the order below zero. */
    public function test_a_cash_sale_that_comes_to_less_than_nothing_is_refused(): void
    {
        $answer = $this->sellInTheApp(
            cart: [$this->lineOf(self::PRODUCT)],
            body: ['payment_method' => 'cash', 'extra_discount' => 100.01, 'extra_discount_type' => 'amount'],
        );

        $this->assertRefusedOnTheScreen($answer, translate('amount_can_not_be_negative_or_zero'));
    }

    /** A gift is a sale of nothing, and stays one: only below zero is refused. */
    public function test_a_cash_sale_discounted_to_nothing_is_still_written(): void
    {
        $this->sellInTheApp(
            cart: [$this->lineOf(self::PRODUCT)],
            body: ['payment_method' => 'cash', 'extra_discount' => 100, 'extra_discount_type' => 'percent'],
        )->assertOk();

        $this->assertSame([0.0, 0.0], [(float) $this->lastOrder()->order_amount, (float) $this->lastOrder()->paid_amount]);
    }

    // ---- fewer than one unit ------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: mixed}> */
    public static function linesOfFewerThanOneUnit(): array
    {
        $lines = [];
        foreach (['physical', 'digital'] as $productType) {
            foreach (['minus one' => -1, 'none' => 0, 'half a unit' => 0.5, 'a word' => 'two'] as $name => $quantity) {
                $lines["{$name}, {$productType}"] = [$productType, $quantity];
            }
        }

        return $lines;
    }

    /** Minus one digital unit was sold for minus its price, because only the stock writer refused such a line and a digital line has no stock. */
    #[DataProvider('linesOfFewerThanOneUnit')]
    public function test_a_line_of_fewer_than_one_unit_is_refused_whatever_the_product_is(string $productType, mixed $quantity): void
    {
        DB::table('products')->where('id', self::PRODUCT)->update(['product_type' => $productType]);
        $this->shelfProduct(id: self::PRODUCT + 1, stock: 100, till: self::VENDOR_TILL, price: 300.0);

        $answer = $this->sellInTheApp([$this->lineOf(self::PRODUCT, $quantity), $this->lineOf(self::PRODUCT + 1)]);

        $answer->assertOk();
        $this->assertTrue($answer->json('product_not_available'));
        $this->assertNull($answer->json('order_id'));
        $this->assertNothingWasSold();
    }

    // ---- the limits, once they are on ----------------------------------------------------------------------------------

    /**
     * The sale is a use of the coupon in the store of its goods. The counter's check names no goods, so it answers for the coupon's own
     * store, and a use in another store is not one there.
     */
    public function test_a_sale_is_a_use_of_the_coupon_in_the_store_of_its_goods(): void
    {
        $this->sellTheShelfInKuwaitsOwnMoney();
        $this->theCustomerHoldsInTheWalletOf('KW', customerId: self::CUSTOMER, amount: 1000);
        (require database_path('migrations/2027_01_08_100000_create_coupon_redemptions_table.php'))->up();
        if (!Schema::hasColumn('coupons', 'storefront_country')) {
            Schema::table('coupons', static fn (Blueprint $table) => $table->string('storefront_country', 2)->nullable());
        }
        CouponCountry::flush();
        config(['gcc.coupons.limits.enabled' => true]);
        CouponAllowance::forget();
        $this->makeTheShopsCoupon(['limit' => 1, 'storefront_country' => 'KW']);

        $this->assertSame(200, $this->theCountersAnswer(goods: 100.0)['status']);
        $this->sellWithTheCoupon(discountOnTheScreen: 10)->assertOk();

        $use = DB::table('coupon_redemptions')->sole();
        $this->assertSame(
            [self::COUPON, self::CUSTOMER, 'KW', 'KWD', 10.0],
            [$use->coupon_code, (int) $use->customer_id, $use->storefront_country, $use->currency_code, (float) $use->discount],
        );
        $this->assertSame('The coupon is not valid', $this->theCountersAnswer(goods: 100.0)['message']);
        $usesIn = static fn (string $store): int => OrderManager::countCouponUses(customerId: self::CUSTOMER, couponCode: self::COUPON, soldIn: $store);
        $this->assertSame([1, 0], [$usesIn('KW'), $usesIn('SA')]);
        Schema::dropIfExists(CouponRedemption::TABLE);
        CouponAllowance::forget();
        CouponCountry::flush();
    }

    /** The platform's coupon that the shop bears is taken at the counter while its campaign is live and at no other time (i:357). */
    public function test_a_coupon_of_a_campaign_is_taken_at_the_counter_only_while_the_campaign_is_live(): void
    {
        $this->buildTheCampaignTables();
        $this->makeTheShopsCoupon(['added_by' => 'admin', 'seller_id' => 0]);
        $campaign = $this->giveTheCouponToACampaign(code: self::COUPON, status: ExperienceCampaign::STATUS_PAUSED);

        $paused = $this->theCountersAnswer(goods: 100.0);
        $campaign->update(['status' => ExperienceCampaign::STATUS_ACTIVE]);
        $live = $this->theCountersAnswer(goods: 100.0);
        $this->dropTheCampaignTables();

        $this->assertSame([202, 'The coupon is not valid'], [$paused['status'], $paused['message']]);
        $this->assertSame([200, 10], [$live['status'], (int) $live['discount']]);
    }
}
