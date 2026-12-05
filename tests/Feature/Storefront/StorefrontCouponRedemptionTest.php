<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\User;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsStorefrontMoneyWorld;

/**
 * I1-12.3 of the master plan: a coupon created for the Kuwaiti storefront is stored, shown and redeemed in dinars with no Saudi conversion. The first two halves are
 * StorefrontCouponAdminTest and StorefrontCouponAdminViewTest; this is the third. A customer with a cart of 30.000 dinars applies a coupon that is in the table in
 * dinars, a discount of 1.505 and a minimum purchase of 10.505 as the admin form stores a Kuwaiti coupon, through the real routes of the customer API, the apply
 * route and the checkout, and the answer is the amount as stored, never 1.505 divided by the riyal's rate. One case follows a coupon the whole way: typed in the
 * real admin form, read back from the table as typed, redeemed. A coupon is refused when its minimum is greater than the eligible total, the rule of the
 * repository, proved with a minimum one step of the currency above the cart, equal to it and one step below. The Saudi coupon keeps its answer and the same rule
 * in riyals, and each storefront is a stranger to the code of the other. Every case runs on a platform that sells in one currency and on one that converts from a
 * base currency with the riyal at 3.75, which is where a Saudi conversion of a dinar amount would show.
 *
 * The apply route binds no storefront of its own: the request names it, and the test process serves it as a web request that no storefront middleware has reached.
 * The second finder of a coupon (the group-wise one of the checkout) is not proved here: it reads the code the first one has already found and a code is unique, so
 * no route tells it from the first. CouponFindersAreScopedTest guards that it is scoped.
 */
class StorefrontCouponRedemptionTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontCouponWorld;
    use BuildsStorefrontMoneyWorld;

    private const APPLY = '/api/v1/coupon/apply';

    private const COD = '/api/v1/customer/order/place';

    private const KUWAITI = 'DINAR';

    private const SAUDI = 'RIYAL';

    private const KUWAITI_DISCOUNT = 1.505;

    private const SAUDI_DISCOUNT = 10.0;

    /** A coupon of this market that is valid in every way except that it belongs to a different customer. */
    private const ISSUED_TO_SOMEBODY_ELSE = 'HERS';

    /** A coupon written for nobody at all, which is not the same row as one written for everybody. */
    private const NOBODYS = 'NOBODYS';

    /** The product each of the two storefronts sells (a cart of 100.00 riyals, a cart of 30.000 dinars), the coupon typed for it and the nearest minimums on either side of the cart. */
    private const CARTS = [
        'SA' => ['product' => 1, 'code' => self::SAUDI, 'discount' => self::SAUDI_DISCOUNT, 'above' => '100.01', 'equal' => '100.00', 'below' => '99.99'],
        'KW' => ['product' => 3, 'code' => self::KUWAITI, 'discount' => self::KUWAITI_DISCOUNT, 'above' => '30.001', 'equal' => '30.000', 'below' => '29.999'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting(type: 'minimum_order_amount_status', value: '0');
        $this->buildTheCouponsOfTheCheckout();
        $this->giveCoupon(code: self::KUWAITI, country: 'KW', attributes: ['discount' => self::KUWAITI_DISCOUNT, 'min_purchase' => 10.505]);
        // The minimum of each is one the cart of the other storefront would meet, so that only the storefront can keep a code away from the wrong cart.
        $this->giveCoupon(code: self::SAUDI, country: null, attributes: ['discount' => self::SAUDI_DISCOUNT, 'min_purchase' => 20]);
    }

    protected function tearDown(): void
    {
        CouponCountry::flush();

        parent::tearDown();
    }


    /**
     * The gates of the panel (an admin signed in, with the right to a module) are not what is under test: the form passes them and they are put back for what follows.
     *
     * @param array<string, mixed> $form what the admin types, over the fields every coupon of the test shares
     */
    private function typeTheCouponInTheAdminForm(array $form): void
    {
        $gates = [AdminMiddleware::class, ModulePermissionMiddleware::class];

        $this->withoutMiddleware($gates);
        $this->postJson(uri: route('admin.coupon.add'), data: $form + [
            'coupon_type' => 'discount_on_purchase', 'title' => 'Typed in the form', 'start_date' => now()->subDay()->toDateString(), 'expire_date' => now()->addDay()->toDateString(),
            'coupon_bearer' => 'inhouse', 'seller_id' => 'inhouse', 'customer_id' => 0, 'limit' => 2, 'discount_type' => 'amount',
        ])->assertOk()->assertJsonPath('status', 1);
        $this->withMiddleware($gates);
    }

    /** @return array<string, array{string}> */
    public static function platforms(): array
    {
        return ['a platform that sells in one currency' => ['single_currency'], 'a platform that converts from a base currency, the riyal at 3.75' => ['multi_currency']];
    }

    /** @return array<string, array{string, string, string}> the platform, the storefront and the minimum purchase of its coupon, for each minimum the cart of that storefront meets */
    public static function minimumsTheCartMeets(): array
    {
        return self::minimumsOfEveryPlatformAndStorefront(positions: ['equal', 'below']);
    }

    /** @return array<string, array{string, string, string}> the same, for the minimum that is greater than the cart */
    public static function minimumsGreaterThanTheCart(): array
    {
        return self::minimumsOfEveryPlatformAndStorefront(positions: ['above']);
    }

    /**
     * @param list<string> $positions
     * @return array<string, array{string, string, string}>
     */
    private static function minimumsOfEveryPlatformAndStorefront(array $positions): array
    {
        $wording = ['above' => 'above', 'equal' => 'equal to', 'below' => 'below'];

        $cases = [];
        foreach (self::platforms() as $platform => [$model]) {
            foreach (self::CARTS as $storefront => $cart) {
                foreach ($positions as $position) {
                    $cases["{$storefront}, {$platform}, a minimum {$wording[$position]} the cart ({$cart[$position]})"] = [$model, $storefront, $cart[$position]];
                }
            }
        }

        return $cases;
    }


    private function customerWithCartsIn(string ...$storefronts): User
    {
        $customer = $this->makeCustomer();
        foreach ($storefronts as $storefront) {
            $this->fillTheCartFrom(customer: $customer, country: $storefront, productId: self::CARTS[$storefront]['product']);
        }

        return $customer;
    }

    /**
     * A request no storefront middleware has reached binds nothing, so what an earlier request bound is forgotten and the storefront is the one the header names.
     * The header the cart was filled with stays on the test's requests until it is removed, and a request that names none must name none.
     */
    private function applyFrom(?string $storefront, User $customer, string $code): TestResponse
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();

        app()->forgetInstance(StorefrontContext::class);
        $this->serveAsHttpRequest(uri: self::APPLY);

        return $this->withoutHeader('X-Storefront')->asCustomer($customer)->getJson(uri: self::APPLY . "?code={$code}", headers: $this->storefrontHeader($storefront));
    }

    private function placeFrom(string $storefront, User $customer, ?string $code = null): TestResponse
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();

        return $this->asCustomer($customer)->getJson(uri: self::COD . ($code === null ? '' : "?coupon_code={$code}"), headers: $this->storefrontHeader($storefront));
    }

    private function assertApplied(float $discount, TestResponse $response, string $message = ''): void
    {
        $response->assertOk();
        $this->assertEqualsWithDelta($discount, $response->json('coupon_discount'), 0.000001, $message);
        $this->assertSame('discount_on_purchase', $response->json('coupon_type'));
    }

    private function assertRefusedWith(string $message, TestResponse $response): void
    {
        $response->assertStatus(202);
        $this->assertSame($message, $response->json());
    }

    #[DataProvider('platforms')]
    public function test_a_kuwaiti_coupon_is_applied_in_dinars_as_it_was_typed(string $model): void
    {
        $this->runThePlatformAs($model);
        $customer = $this->customerWithCartsIn('KW');

        $this->assertApplied(
            discount: self::KUWAITI_DISCOUNT,
            response: $this->applyFrom(storefront: 'KW', customer: $customer, code: self::KUWAITI),
            message: 'the dinars as stored, not 1.505 / 3.75 = 0.401',
        );
    }

    #[DataProvider('platforms')]
    public function test_a_coupon_typed_for_kuwait_in_the_admin_form_is_redeemed_in_dinars_as_typed(string $model): void
    {
        $this->runThePlatformAs($model);
        $this->typeTheCouponInTheAdminForm(['code' => 'TYPED', 'storefront_country' => 'KW', 'discount' => 1.505, 'min_purchase' => 10.505]);
        $stored = DB::table('coupons')->where('code', 'TYPED')->first();
        $this->assertSame('KW', $stored->storefront_country);
        $this->assertEqualsWithDelta(1.505, (float) $stored->discount, 0.0000001, 'the form stored the dinars it was given');
        $this->assertEqualsWithDelta(10.505, (float) $stored->min_purchase, 0.0000001, 'and the minimum purchase it was given');
        $customer = $this->customerWithCartsIn('KW');

        $this->assertApplied(
            discount: 1.505,
            response: $this->applyFrom(storefront: 'KW', customer: $customer, code: 'TYPED'),
            message: 'typed as 1.505 dinars in the form, redeemed as 1.505 dinars',
        );

        $this->placeFrom(storefront: 'KW', customer: $customer, code: 'TYPED')->assertOk();
        $this->assertEqualsWithDelta(1.505, (float) DB::table('orders')->value('discount_amount'), 0.000001, 'and the order of the checkout is lowered by as much');
    }

    #[DataProvider('minimumsTheCartMeets')]
    public function test_a_cart_that_meets_the_minimum_of_its_coupon_in_its_own_money_may_use_it(string $model, string $storefront, string $minimum): void
    {
        $this->runThePlatformAs($model);
        DB::table('coupons')->where('code', self::CARTS[$storefront]['code'])->update(['min_purchase' => $minimum]);
        $customer = $this->customerWithCartsIn($storefront);

        $this->assertApplied(
            discount: self::CARTS[$storefront]['discount'],
            response: $this->applyFrom(storefront: $storefront, customer: $customer, code: self::CARTS[$storefront]['code']),
            message: 'the discount as stored',
        );
    }

    #[DataProvider('minimumsGreaterThanTheCart')]
    public function test_a_cart_below_the_minimum_of_its_coupon_in_its_own_money_is_refused(string $model, string $storefront, string $minimum): void
    {
        $this->runThePlatformAs($model);
        DB::table('coupons')->where('code', self::CARTS[$storefront]['code'])->update(['min_purchase' => $minimum]);
        $customer = $this->customerWithCartsIn($storefront);

        $this->assertRefusedWith(
            message: translate('minimum_purchase_amount_not_reached_for_this_coupon.'),
            response: $this->applyFrom(storefront: $storefront, customer: $customer, code: self::CARTS[$storefront]['code']),
        );
    }

    #[DataProvider('platforms')]
    public function test_the_kuwaiti_code_is_not_found_from_the_saudi_storefront(string $model): void
    {
        $this->runThePlatformAs($model);
        $customer = $this->customerWithCartsIn('SA', 'KW');

        $this->applyFrom(storefront: 'KW', customer: $customer, code: self::KUWAITI)->assertOk();

        foreach (['SA', null] as $storefront) {
            $this->assertRefusedWith(message: translate('invalid_coupon'), response: $this->applyFrom(storefront: $storefront, customer: $customer, code: self::KUWAITI));
        }
    }

    #[DataProvider('platforms')]
    public function test_the_saudi_code_is_not_found_from_the_kuwaiti_storefront(string $model): void
    {
        $this->runThePlatformAs($model);
        $customer = $this->customerWithCartsIn('SA', 'KW');

        $this->applyFrom(storefront: 'SA', customer: $customer, code: self::SAUDI)->assertOk();

        $this->assertRefusedWith(message: translate('invalid_coupon'), response: $this->applyFrom(storefront: 'KW', customer: $customer, code: self::SAUDI));
    }

    #[DataProvider('platforms')]
    public function test_a_saudi_coupon_is_applied_in_saudi_arabia_as_it_always_was(string $model): void
    {
        $this->runThePlatformAs($model);
        $customer = $this->customerWithCartsIn('SA');

        foreach (['SA', null] as $storefront) {
            $this->assertApplied(
                discount: self::SAUDI_DISCOUNT,
                response: $this->applyFrom(storefront: $storefront, customer: $customer, code: self::SAUDI),
                message: 'the amount as stored, from the default storefront and from a request that names none',
            );
        }
    }

    /** @return array<string, array{string, string}> the platform and the storefront of a checkout */
    public static function checkoutsOfEveryPlatform(): array
    {
        $cases = [];
        foreach (self::platforms() as $platform => [$model]) {
            foreach (array_keys(self::CARTS) as $storefront) {
                $cases["{$storefront}, {$platform}"] = [$model, $storefront];
            }
        }

        return $cases;
    }

    #[DataProvider('checkoutsOfEveryPlatform')]
    public function test_a_checkout_lowers_the_order_by_the_amount_of_its_own_coupon_as_stored(string $model, string $storefront): void
    {
        $this->runThePlatformAs($model);
        $discount = self::CARTS[$storefront]['discount'];

        $this->placeFrom(storefront: $storefront, customer: $this->customerWithCartsIn($storefront))->assertOk();
        $this->placeFrom(storefront: $storefront, customer: $this->customerWithCartsIn($storefront), code: self::CARTS[$storefront]['code'])->assertOk();

        [$without, $with] = DB::table('orders')->orderBy('id')->get()->all();
        $this->assertEqualsWithDelta(0.0, (float) $without->discount_amount, 0.000001);
        $this->assertSame(self::CARTS[$storefront]['code'], $with->coupon_code);
        $this->assertEqualsWithDelta($discount, (float) $with->discount_amount, 0.000001, 'the amount as stored');
        $this->assertEqualsWithDelta($discount, (float) $without->order_amount - (float) $with->order_amount, 0.000001, 'the same cart costs that much less');
        $this->assertEqualsWithDelta($discount, (float) DB::table('order_details_rewards')->value('reward_amount'), 0.000001, 'and the reward of the order records it');
    }

    #[DataProvider('checkoutsOfEveryPlatform')]
    public function test_a_checkout_takes_nothing_off_for_the_code_of_the_other_storefront(string $model, string $storefront): void
    {
        $this->runThePlatformAs($model);
        $codeOfTheOther = self::CARTS[$storefront === 'KW' ? 'SA' : 'KW']['code'];

        $this->placeFrom(storefront: $storefront, customer: $this->customerWithCartsIn($storefront), code: $codeOfTheOther)->assertOk();

        $this->assertEqualsWithDelta(0.0, (float) DB::table('orders')->value('discount_amount'), 0.000001, 'an amount typed in another currency is never deducted');
        $this->assertSame(0, DB::table('order_details_rewards')->count());
    }

    /**
     * A coupon written FOR ONE CUSTOMER takes nothing off ANOTHER customer's order.
     *
     * The note at the top of this class says the checkout's own coupon finder is not told apart from the apply route's, because a code is
     * unique and both find the same row. That is true of FINDING and not of what is done once found. The customer rule lives in
     * {@see OrderManager::getTotalCouponAmount()} ALONE -- `getGroupWiseCouponArray()`, which its own comment calls the function whose answer
     * is written onto the order, has no `customer_id` check of any kind -- and nothing gates the second on the first:
     * `getVendorWiseCartList()` calls them one after the other and never reads the first one's `status`.
     *
     * What carries the refusal through is narrower than a gate, which is the reason to drive it rather than read it. A refusal returns
     * `['status' => false, 'messages' => ...]` and NOTHING else, so the caller's `['discount'] ?? 0` and `['total_cart_amount'] ?? 0` are
     * both 0 and the second function's own `if ($applicableAmount <= 0 || $discountAmount <= 0 ...)` returns a coupon code of 0. The order is
     * therefore clean today because of the SHAPE of a refusal. A refusal that ever grew a `discount` key beside its `status` would pass that
     * guard, and this case is where that would be caught rather than on somebody's order.
     *
     * The second leg is what stops a false pass: the same cart on the same platform DOES take the discount for a code this customer may use,
     * so the zero above is the customer rule biting and not an inert cart, a shut switch or a checkout that discounts nothing.
     */
    /**
     * A coupon whose customer is UNSET is spent by ANY customer, though no list offers it to a single one of them.
     *
     * This pins a disagreement between two readings of one column rather than a behaviour anybody chose. `coupons.customer_id` is
     * nullable in production and the migration's own comment on it says `0 = all customer`; NULL is neither 0 nor a customer. The three
     * customer-facing lists narrow with `whereIn('customer_id', [$customer_id, '0'])`, which never matches NULL, so they offer such a
     * coupon to nobody -- pinned in StorefrontCouponCustomerViewTest::test_no_list_offers_a_coupon_whose_customer_is_unset. The checkout
     * asks the opposite question, `$coupon['customer_id'] != 0 && $coupon['customer_id'] != $user['id']`, and in PHP `null != 0` is
     * FALSE, so that guard never fires and the coupon is everybody's. Invisible to all, spendable by all.
     *
     * It is reachable rather than theoretical. `Vendor\CouponRequest` and the v3 seller `store` both require `customer_id` only
     * `required_if:coupon_type,discount_on_purchase,free_delivery` and then write it unconditionally, so a seller's `first_order` coupon
     * stores NULL -- while the admin's `CouponService::getAddData()` writes 0 for that same type. The v3 seller API is the path actually
     * open, since it validates `coupon_type` as `required` with no `in:` rule; the vendor web form offers only the two types that do
     * require a customer, so there it takes a POST made by hand. Repairing the write side is its own increment, and the choice between
     * two non-equivalent repairs is the owner's; this case exists first so that making it cannot quietly change what either reader does
     * with the rows already written.
     */
    #[DataProvider('checkoutsOfEveryPlatform')]
    public function test_a_checkout_spends_a_coupon_whose_customer_is_unset(string $model, string $storefront): void
    {
        $this->runThePlatformAs($model);
        $discount = self::CARTS[$storefront]['discount'];
        $this->giveCoupon(
            code: self::NOBODYS,
            country: $storefront === 'KW' ? 'KW' : null,
            attributes: ['discount' => $discount, 'min_purchase' => 0, 'customer_id' => null],
        );
        $this->assertNull(
            DB::table('coupons')->where('code', self::NOBODYS)->value('customer_id'),
            'the row really holds an unset customer, so what follows is about NULL and not about a 0 written in its place',
        );

        $this->placeFrom(storefront: $storefront, customer: $this->customerWithCartsIn($storefront), code: self::NOBODYS)->assertOk();

        $order = DB::table('orders')->orderBy('id')->first();
        $this->assertEqualsWithDelta(
            $discount,
            (float) $order->discount_amount,
            0.000001,
            'the checkout reads an unset customer as everybody and deducts, where every list reads it as nobody and stays silent',
        );
        $this->assertSame(self::NOBODYS, $order->coupon_code, 'and writes the code onto the order');
    }

    #[DataProvider('checkoutsOfEveryPlatform')]
    public function test_a_checkout_takes_nothing_off_for_a_coupon_issued_to_another_customer(string $model, string $storefront): void
    {
        $this->runThePlatformAs($model);
        $discount = self::CARTS[$storefront]['discount'];

        $this->giveCoupon(
            code: self::ISSUED_TO_SOMEBODY_ELSE,
            country: $storefront === 'KW' ? 'KW' : null,
            attributes: ['discount' => $discount, 'min_purchase' => 0, 'customer_id' => $this->makeCustomer()->id],
        );

        $this->placeFrom(storefront: $storefront, customer: $this->customerWithCartsIn($storefront), code: self::ISSUED_TO_SOMEBODY_ELSE)->assertOk();
        $this->placeFrom(storefront: $storefront, customer: $this->customerWithCartsIn($storefront), code: self::CARTS[$storefront]['code'])->assertOk();

        [$hers, $his] = DB::table('orders')->orderBy('id')->get()->all();

        $this->assertEqualsWithDelta(0.0, (float) $hers->discount_amount, 0.000001, 'another customer\'s coupon takes nothing off this order');
        $this->assertNotSame(self::ISSUED_TO_SOMEBODY_ELSE, $hers->coupon_code, 'and her code is not written onto his order');
        $this->assertEqualsWithDelta($discount, (float) $his->discount_amount, 0.000001, 'while a code this customer may use is deducted from the very same cart');
    }

    /**
     * The premise of the two cases below, pinned rather than assumed: this customer really does hold BOTH markets' rows at once, each
     * ticked, in two cart groups. Read straight out of the table, past every scope, because the scopes are what the cases are about --
     * a customer who turned out to hold one row would make them pass for the wrong reason.
     */
    private function assertHoldsBothMarketsRowsTicked(User $customer): void
    {
        $rows = DB::table('carts')->where('customer_id', $customer->id)->get();

        $this->assertSame([1, 3], $rows->pluck('product_id')->map(fn ($id) => (int) $id)->sort()->values()->all(), 'the Saudi row and the Kuwaiti row');
        $this->assertCount(2, $rows->pluck('cart_group_id')->unique(), 'in two cart groups, as two markets are');
        $this->assertSame([1, 1], $rows->pluck('is_checked')->map(fn ($checked) => (int) $checked)->all(), 'both ticked, so both would count if the sum were pooled');
    }

    /**
     * I1-13: the eligible subtotal a coupon is judged and worked out against is made from the rows of the storefront the request is
     * served from, and from no other.
     *
     * This was read off the code and held by nothing. `StorefrontCartIsolationTest` pins that a cart ANSWERS only its own storefront's
     * rows, which is a different claim: `OrderManager::getTotalCouponAmount()` builds `$onlyProductTotalAmount` out of
     * `CartManager::getCartListQueryAPI()`, and nothing asked what that sum comes to for a customer who holds TWO markets' rows at once.
     *
     * The discount of a PERCENTAGE coupon is its share of that subtotal, so the figure the apply route answers says what the subtotal
     * was: a tenth of the Saudi rows is 10.00 and a tenth of the Kuwaiti rows is 3.000, while a tenth of the two of them pooled would be
     * 13.00 from either storefront. Neither answer can be produced by a cart that was read whole. The maximum discount is lifted out of
     * the way (1000) so that what is measured is the share and not the cap.
     */
    #[DataProvider('platforms')]
    public function test_the_discount_of_a_percentage_coupon_is_the_share_of_its_own_storefronts_rows(string $model): void
    {
        $this->runThePlatformAs($model);
        DB::table('coupons')->update(['discount' => 10, 'discount_type' => 'percentage', 'max_discount' => 1000, 'min_purchase' => 0]);
        $customer = $this->customerWithCartsIn('SA', 'KW');
        $this->assertHoldsBothMarketsRowsTicked($customer);

        $this->assertApplied(
            discount: 10.0,
            response: $this->applyFrom(storefront: 'SA', customer: $customer, code: self::SAUDI),
            message: 'a tenth of the Saudi rows alone (100.00), never of 130',
        );
        $this->assertApplied(
            discount: 3.0,
            response: $this->applyFrom(storefront: 'KW', customer: $customer, code: self::KUWAITI),
            message: 'a tenth of the Kuwaiti rows alone (30.000), to the dinar third decimal',
        );
    }

    /**
     * The same subtotal read a second way, through the other rule that depends on it. A minimum purchase of 50 is above the Kuwaiti
     * rows (30.000) and below the Saudi rows (100.00); pooled, every eligible total would be about 130 and BOTH coupons would be
     * accepted. So the Kuwaiti refusal is the measurement and the Saudi acceptance is the control that keeps it from being blanket.
     */
    #[DataProvider('platforms')]
    public function test_a_minimum_purchase_is_judged_against_the_rows_of_its_own_storefront(string $model): void
    {
        $this->runThePlatformAs($model);
        DB::table('coupons')->update(['min_purchase' => 50]);
        $customer = $this->customerWithCartsIn('SA', 'KW');
        $this->assertHoldsBothMarketsRowsTicked($customer);

        $this->assertApplied(
            discount: self::SAUDI_DISCOUNT,
            response: $this->applyFrom(storefront: 'SA', customer: $customer, code: self::SAUDI),
            message: 'the Saudi rows alone are 100.00, which meets the 50',
        );
        $this->assertRefusedWith(
            message: translate('minimum_purchase_amount_not_reached_for_this_coupon.'),
            response: $this->applyFrom(storefront: 'KW', customer: $customer, code: self::KUWAITI),
        );
    }
}
