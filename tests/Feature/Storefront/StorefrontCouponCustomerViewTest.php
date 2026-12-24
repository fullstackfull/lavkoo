<?php

namespace Tests\Feature\Storefront;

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
 * I1-12.3's last uncovered clause: a Kuwaiti coupon WHERE THE CUSTOMER SEES IT, in dinars.
 *
 * The row records three halves driven and one not. Stored is {@see StorefrontCouponAdminTest}, shown on the admin screens is
 * {@see StorefrontCouponAdminViewTest}, redeemed is {@see StorefrontCouponRedemptionTest} -- and then: "no test renders a Kuwaiti coupon where a
 * customer sees it (the home coupon strip, the account coupons page, the API coupon lists)". These are the lists. The two pages are the increment
 * after this one.
 *
 * Worth driving rather than reasoning about, because the answer is correct only by a coincidence of three overrides landing together. The
 * customer's lists return the coupon ROWS, and `webCurrencyConverter` -- which both pages print through -- reads `currency_model`,
 * `decimal_point_settings` and `getCurrencyCode('web')`. On a Kuwaiti storefront `StorefrontCurrency` overrides all three (to
 * `single_currency`, to 3, and to KWD), so the rate becomes 1 and the stored dinars pass through untouched. Break any one of the three and a
 * customer in Kuwait is shown a dinar amount multiplied or divided by the riyal's rate, on the screen where they decide whether to use the
 * coupon. Nothing was asking.
 *
 * So every case runs twice: on a platform that sells in one currency, and on one that converts from a base currency with the riyal at 3.75,
 * which is where a Saudi conversion of a dinar amount shows as another number. The coupon is the one the admin form stores for Kuwait -- a
 * discount of 1.505 and a minimum purchase of 10.505 -- so a conversion is visible in the figure itself: 1.505 becomes 0.401333 divided by
 * that rate, or 5.64375 multiplied by it, and neither is 1.505.
 *
 * The last three cases are not about money. They ask whose checkouts each list counts (A2-10): a guest order carries an id from
 * `guest_users`' own counter, which starts at 1 as the customers' does, so a count that matched `customer_id` alone took a coupon off the
 * list of a customer whose id a stranger's guest order shared. The same question is asked of the apply route and the checkout by
 * {@see CouponBehaviourPinsTest}; these are the lists.
 */
class StorefrontCouponCustomerViewTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontCouponWorld;
    use BuildsStorefrontMoneyWorld;

    private const LIST = '/api/v1/coupon/list';

    private const APPLICABLE = '/api/v1/coupon/applicable-list';

    /** The third list, which names a shop in its path rather than taking the caller's whole market. */
    private const SELLER_WISE = '/api/v1/coupons/%s/seller-wise-coupons';

    private const IN_HOUSE_SLUG = 'in-house-shop';

    private const VENDOR_SLUG = 'a-kuwaiti-vendor';

    /** The seller the vendor shop belongs to, and a second one whose coupon that shop's list must not carry. */
    private const VENDOR_SELLER = 7;

    private const OTHER_SELLER = 8;

    private const KUWAITI = 'DINAR';

    private const SAUDI = 'RIYAL';

    /** What the admin form stores for Kuwait, to the dinar's three places. */
    private const KUWAITI_DISCOUNT = 1.505;

    private const KUWAITI_MINIMUM = 10.505;

    private const SAUDI_DISCOUNT = 10.0;

    private const SAUDI_MINIMUM = 20.0;

    /** The riyal's rate on the converting platform, named here because every assertion below is about it not being applied. */
    private const RIYAL_RATE = 3.75;

    /** The product each storefront sells, so a cart exists for the applicable list to answer against. */
    private const PRODUCT_OF = ['SA' => 1, 'KW' => 3];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting(type: 'minimum_order_amount_status', value: '0');
        $this->buildTheCouponsOfTheCheckout();

        $this->giveCoupon(code: self::KUWAITI, country: 'KW', attributes: ['discount' => self::KUWAITI_DISCOUNT, 'min_purchase' => self::KUWAITI_MINIMUM]);
        $this->giveCoupon(code: self::SAUDI, country: null, attributes: ['discount' => self::SAUDI_DISCOUNT, 'min_purchase' => self::SAUDI_MINIMUM]);

        $this->giveTheShopsTheSlugTheThirdListLooksUpBy();
    }

    protected function tearDown(): void
    {
        CouponCountry::flush();

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function platforms(): array
    {
        return [
            'a platform that sells in one currency' => ['single_currency'],
            'a platform that converts from a base currency' => ['multi_currency'],
        ];
    }

    #[DataProvider('platforms')]
    public function test_the_coupon_list_answers_a_kuwaiti_coupon_in_dinars(string $platform): void
    {
        $this->runThePlatformAs($platform);

        $coupon = $this->theOnlyCouponIn($this->listFrom(self::LIST, 'KW'));

        $this->assertSame(self::KUWAITI, $coupon['code']);
        $this->assertStoredAsTyped(self::KUWAITI_DISCOUNT, $coupon['discount'], 'the discount');
        $this->assertStoredAsTyped(self::KUWAITI_MINIMUM, $coupon['min_purchase'], 'the minimum purchase');
    }

    #[DataProvider('platforms')]
    public function test_the_applicable_list_answers_it_in_dinars_too(string $platform): void
    {
        $this->runThePlatformAs($platform);

        $customer = $this->customerWithACartIn('KW');
        $coupon = $this->theOnlyCouponIn($this->listFrom(self::APPLICABLE, 'KW', $customer), null);

        $this->assertSame(self::KUWAITI, $coupon['code']);
        $this->assertStoredAsTyped(self::KUWAITI_DISCOUNT, $coupon['discount'], 'the discount');
        $this->assertStoredAsTyped(self::KUWAITI_MINIMUM, $coupon['min_purchase'], 'the minimum purchase');
    }

    /** The Saudi answer is the baseline and gains nothing: its figures are the platform's own, in riyals. */
    #[DataProvider('platforms')]
    public function test_the_saudi_list_keeps_the_answer_it_always_gave(string $platform): void
    {
        $this->runThePlatformAs($platform);

        $coupon = $this->theOnlyCouponIn($this->listFrom(self::LIST, 'SA'));

        $this->assertSame(self::SAUDI, $coupon['code']);
        $this->assertStoredAsTyped(self::SAUDI_DISCOUNT, $coupon['discount'], 'the discount');
        $this->assertStoredAsTyped(self::SAUDI_MINIMUM, $coupon['min_purchase'], 'the minimum purchase');
    }

    /** A code of one market is not offered to a customer of the other, on both lists. */
    #[DataProvider('platforms')]
    public function test_neither_list_offers_the_other_markets_code(string $platform): void
    {
        $this->runThePlatformAs($platform);

        $this->assertSame([self::KUWAITI], $this->codesIn($this->listFrom(self::LIST, 'KW')));
        $this->assertSame([self::SAUDI], $this->codesIn($this->listFrom(self::LIST, 'SA')));
        $this->assertSame(
            [self::KUWAITI],
            $this->codesIn($this->listFrom(self::APPLICABLE, 'KW', $this->customerWithACartIn('KW')), null),
        );
    }

    /**
     * The third list, which the row named beside the other two and which nothing drove: the coupons of ONE SHOP.
     *
     * It reaches the same rows through a different query -- a shop named in the path, `whereNull('seller_id')` for the in-house one -- and it
     * carries `forStorefront()` like its siblings. The money is the same money, so a Kuwaiti coupon has to arrive in dinars here too.
     */
    #[DataProvider('platforms')]
    public function test_the_shops_own_list_answers_a_kuwaiti_coupon_in_dinars(string $platform): void
    {
        $this->runThePlatformAs($platform);

        $coupon = $this->theOnlyCouponIn($this->sellerWiseListOf(self::IN_HOUSE_SLUG, 'KW'));

        $this->assertSame(self::KUWAITI, $coupon['code']);
        $this->assertStoredAsTyped(self::KUWAITI_DISCOUNT, $coupon['discount'], 'the discount');
        $this->assertStoredAsTyped(self::KUWAITI_MINIMUM, $coupon['min_purchase'], 'the minimum purchase');
    }

    #[DataProvider('platforms')]
    public function test_the_shops_own_list_of_one_market_never_offers_the_others_code(string $platform): void
    {
        $this->runThePlatformAs($platform);

        $this->assertSame([self::KUWAITI], $this->codesIn($this->sellerWiseListOf(self::IN_HOUSE_SLUG, 'KW')));
        $this->assertSame([self::SAUDI], $this->codesIn($this->sellerWiseListOf(self::IN_HOUSE_SLUG, 'SA')));
    }

    /**
     * A vendor's shop answers its own seller's coupons and the ones offered to every seller, and not a second vendor's.
     *
     * `$sellerIds = ['0']` and then `$sellerIds[] = $shop['seller_id']`, so the vendor branch is `whereIn('seller_id', ['0', <this seller>])`.
     * NULL is not in that set, which is why the in-house coupon of the market -- the one every case above reads -- is absent here rather than
     * missing: an admin coupon belongs to the admin shop's list.
     */
    public function test_a_vendors_list_carries_its_own_sellers_coupon_and_not_another_sellers(): void
    {
        $this->giveCoupon(code: 'OURS', country: 'KW', attributes: ['seller_id' => self::VENDOR_SELLER]);
        $this->giveCoupon(code: 'THEIRS', country: 'KW', attributes: ['seller_id' => self::OTHER_SELLER]);
        $this->giveCoupon(code: 'EVERYONES', country: 'KW', attributes: ['seller_id' => 0]);

        $this->assertEqualsCanonicalizing(
            ['EVERYONES', 'OURS'],
            $this->codesIn($this->sellerWiseListOf(self::VENDOR_SLUG, 'KW')),
            'a shop offers what its own seller wrote and what every seller may offer, and never a competitor\'s code',
        );
    }

    /**
     * A coupon written FOR ONE CUSTOMER is not offered to a different one.
     *
     * All three customer-facing lists are asked, because the rule is the platform's and not one route's. Two of them already held it:
     * `list()` and `applicable_list()` both read `whereIn('customer_id', [$customer_id, '0'])`. The third -- this shop list -- narrowed
     * `customer_id` only when nobody was signed in, so a signed-in customer asking a shop for its coupons was answered the code, title and
     * discount of a coupon the admin had issued to somebody else. Being the sole outlier of three is what makes that an oversight rather than
     * a rule to preserve, and asking all three here means a future change that loosens either of the other two is caught by the same case. The apply path refuses such a code
     * ({@see \App\Utils\OrderManager::getTotalCouponAmount} returns `coupon_not_valid` when `customer_id` is neither 0 nor the caller's), so
     * nothing could be spent with it; what leaked was that another customer has it, and what it is worth.
     */
    public function test_no_list_offers_a_logged_in_customer_a_coupon_issued_to_somebody_else(): void
    {
        $somebodyElse = $this->makeCustomer();
        $this->giveCoupon(code: 'PRIVATE', country: 'KW', attributes: ['customer_id' => $somebodyElse->id]);

        $offered = 'the coupons of this market offered to everybody, and not the one written for another customer';

        $this->assertSame([self::KUWAITI], $this->codesIn($this->listFrom(self::LIST, 'KW')), $offered . ' -- the market list');
        $this->assertSame(
            [self::KUWAITI],
            $this->codesIn($this->sellerWiseListOf(self::IN_HOUSE_SLUG, 'KW', $this->makeCustomer())),
            $offered . ' -- the shop list, which is the one that disclosed it',
        );
        $this->assertSame(
            [self::KUWAITI],
            $this->codesIn($this->listFrom(self::APPLICABLE, 'KW', $this->customerWithACartIn('KW')), null),
            $offered . ' -- the applicable list',
        );
    }

    /**
     * A coupon whose customer is UNSET is offered by none of them either, which is a different statement from the one above.
     *
     * `coupons.customer_id` is NULLABLE in production -- `2022_12_17_035723_few_field_add_to_coupons_table` declares it
     * `bigInteger ... nullable()` with the comment `0 = all customer` -- and `whereIn('customer_id', [$customer_id, '0'])` never matches
     * NULL. So an unset customer is NOT read as "everybody": the row is offered to nobody at all, signed in or not. That is the platform's
     * own answer and not a choice made here, and the column's own comment agrees with it -- 0 means everybody, and NULL is not 0.
     *
     * It is pinned because it only became true of the SHOP list when that list was made to agree with its siblings: before, a signed-in
     * caller was answered an unset-customer coupon there and nowhere else. A behaviour that changed deserves a statement rather than a
     * silence, and the harness could not make one until `BuildsStorefrontCouponWorld` declared the column as production declares it.
     */
    public function test_no_list_offers_a_coupon_whose_customer_is_unset(): void
    {
        $this->giveCoupon(code: 'NOBODYS', country: 'KW', attributes: ['customer_id' => null]);
        $this->assertNull(
            DB::table('coupons')->where('code', 'NOBODYS')->value('customer_id'),
            'the fixture really stored an unset customer -- without this the silence below could be about a row that was never written',
        );

        // The signed-OUT ask comes first on purpose: `actingAs` is sticky for the rest of the test, so a signed-out assertion written
        // after a signed-in one would quietly be a second signed-in one and would prove nothing about an anonymous caller.
        $this->assertSame([self::KUWAITI], $this->codesIn($this->sellerWiseListAnonymously(self::IN_HOUSE_SLUG, 'KW')), 'the shop list, nobody signed in');
        $this->assertSame([self::KUWAITI], $this->codesIn($this->listFrom(self::LIST, 'KW')), 'the market list');
        $this->assertSame([self::KUWAITI], $this->codesIn($this->sellerWiseListOf(self::IN_HOUSE_SLUG, 'KW')), 'the shop list, signed in');
        $this->assertSame(
            [self::KUWAITI],
            $this->codesIn($this->listFrom(self::APPLICABLE, 'KW', $this->customerWithACartIn('KW')), null),
            'the applicable list',
        );
    }

    /** The same rule with nobody signed in, which is the one case the route already narrowed -- kept so the fix above cannot cost it. */
    public function test_an_anonymous_caller_is_offered_only_the_coupons_meant_for_everybody(): void
    {
        $this->giveCoupon(code: 'PRIVATE', country: 'KW', attributes: ['customer_id' => $this->makeCustomer()->id]);

        $this->assertSame([self::KUWAITI], $this->codesIn($this->sellerWiseListAnonymously(self::IN_HOUSE_SLUG, 'KW')));
    }

    // ---- whose checkouts the lists count --------------------------------------------------------------------------------------------

    /**
     * An order as a GUEST checkout writes it, under an id a registered customer also holds.
     *
     * `orders.customer_id` comes from `guest_users`' own auto-increment counter, whose floor is 1 exactly as the customers' is, so the same
     * integer names both and `is_guest` is the only column telling them apart. `customer_type` is written as 'customer' for a guest order
     * too, which is why it is set here: a count that read it as the guest filter excluded nothing.
     */
    private function aGuestsOrderCarrying(?string $code, int $customerId): void
    {
        DB::table('orders')->insert([
            'customer_id' => $customerId, 'is_guest' => 1, 'customer_type' => 'customer', 'order_type' => 'default_type',
            'order_status' => 'delivered', 'payment_status' => 'paid', 'coupon_code' => $code, 'order_group_id' => 'a-guests-checkout',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Which list carries a use count, and whose checkouts it counts.
     *
     * `list` carries NONE: it declares a `withCount` and then selects its columns, which drops the subquery, so `order_count` is not in the
     * answer at all -- asserted on the answer's own keys, because that is the only place the difference shows. `applicable_list` selects
     * first and keeps its count, and that count is the one a coupon's remaining uses are judged by, so a guest's order under this
     * customer's id must not raise it.
     */
    public function test_only_the_applicable_list_carries_a_use_count_and_it_counts_the_customers_own_checkouts_alone(): void
    {
        $customer = $this->customerWithACartIn('KW');
        $this->aGuestsOrderCarrying(code: self::KUWAITI, customerId: $customer->id);

        $this->assertArrayNotHasKey('order_count', $this->theOnlyCouponIn($this->listFrom(self::LIST, 'KW', $customer)));
        $this->assertSame(0, (int) $this->theOnlyCouponIn($this->listFrom(self::APPLICABLE, 'KW', $customer), null)['order_count']);
    }

    /** And the applicable list keeps offering it: a coupon of one use is still unused by a customer whose id a guest's order shares. */
    public function test_the_applicable_list_keeps_a_coupon_a_guests_order_appears_to_have_spent(): void
    {
        DB::table('coupons')->where('code', self::KUWAITI)->update(['limit' => 1]);
        $customer = $this->customerWithACartIn('KW');
        $this->aGuestsOrderCarrying(code: self::KUWAITI, customerId: $customer->id);

        $this->assertSame([self::KUWAITI], $this->codesIn($this->listFrom(self::APPLICABLE, 'KW', $customer), null));
    }

    /** The first-order rule asks the same question: a guest's order under the customer's id is not an order of theirs. */
    public function test_the_applicable_list_keeps_a_first_order_coupon_for_a_customer_whose_id_a_guests_order_shares(): void
    {
        $this->giveCoupon(code: 'FIRSTKW', country: 'KW', attributes: ['coupon_type' => 'first_order', 'limit' => 0, 'min_purchase' => 0]);
        $customer = $this->customerWithACartIn('KW');
        $this->aGuestsOrderCarrying(code: null, customerId: $customer->id);

        $this->assertSame([self::KUWAITI, 'FIRSTKW'], $this->codesIn($this->listFrom(self::APPLICABLE, 'KW', $customer), null));
    }

    private function assertStoredAsTyped(float $typed, mixed $answered, string $what): void
    {
        $this->assertEqualsWithDelta(
            $typed,
            (float) $answered,
            0.000001,
            sprintf(
                '%s is answered as it is stored. A Saudi conversion would have made it %s (divided by %s) or %s (multiplied by it), and the customer reads this number before deciding to use the coupon.',
                $what,
                round($typed / self::RIYAL_RATE, 6),
                self::RIYAL_RATE,
                round($typed * self::RIYAL_RATE, 6),
            ),
        );
    }

    /** @return array<string, mixed> */
    private function theOnlyCouponIn(TestResponse $response, ?string $key = 'coupons'): array
    {
        $coupons = $this->couponsIn($response, $key);

        $this->assertIsArray($coupons, 'the answer carries a list of coupons');
        $this->assertCount(1, $coupons, 'this market offers exactly the one coupon that was written for it');

        return $coupons[0];
    }

    /** @return list<string> */
    private function codesIn(TestResponse $response, ?string $key = 'coupons'): array
    {
        return array_values(array_map(static fn (array $coupon): string => $coupon['code'], $this->couponsIn($response, $key) ?? []));
    }

    /**
     * The coupons of an answer. `list` names them under a key beside its paging figures; `applicable-list` answers the bare array and nothing
     * else, so a null key means the body IS the list rather than something went missing.
     */
    private function couponsIn(TestResponse $response, ?string $key): mixed
    {
        return $key === null ? $response->json() : $response->json($key);
    }

    private function customerWithACartIn(string $storefront): User
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: $storefront, productId: self::PRODUCT_OF[$storefront]);

        return $customer;
    }

    /**
     * A list of the market the header names, asked as the customer app asks it.
     *
     * These routes carry no storefront middleware, so what an earlier request bound is forgotten first and the header is the only thing that
     * names a market -- the same reason {@see StorefrontCouponRedemptionTest} forgets the context before the apply route.
     */
    private function listFrom(string $uri, string $storefront, ?User $customer = null): TestResponse
    {
        app()->forgetInstance(StorefrontContext::class);
        $this->serveAsHttpRequest(uri: $uri);

        $response = $this->withoutHeader('X-Storefront')
            ->asCustomer($customer ?? $this->makeCustomer())
            ->getJson(uri: $uri . '?limit=50&offset=1', headers: $this->storefrontHeader($storefront));

        $response->assertOk();

        return $response;
    }

    /**
     * The slug the third list reads, on the shops of the world it reads them from.
     *
     * `shops.slug` is production's column -- `2024_01_14_192546_add_slug_to_shops_table` declares it `string` defaulting to `'en'`, which is
     * copied here rather than remembered, including the odd default. The shared API fixture does not carry it, and that is deliberate on the
     * same grounds {@see \Tests\Support\BuildsSellerMarketWorld::giveOrdersTheColumnsItsWritersWrite} states: a column added to a shared
     * table "appears in the serialised order and moves an answer no test here is about". It would move four: `product-list`,
     * `pos-product-list`, `refund-list` and `refund-single-item` each serialise a shop through `seller.shop`, so every one of their committed
     * shapes in `docs/gcc/seller-v3-shapes` would gain a key, and the contract would have to be regenerated on a real engine and carried into
     * `lavkooappseller`. That is worth doing and is not this increment; what it is NOT is a one-line fixture fix, which is what the row said.
     */
    private function giveTheShopsTheSlugTheThirdListLooksUpBy(): void
    {
        if (!Schema::hasColumn('shops', 'slug')) {
            Schema::table('shops', function (Blueprint $table) {
                $table->string('slug')->default('en');
            });
        }

        DB::table('shops')->where('author_type', 'admin')->update(['slug' => self::IN_HOUSE_SLUG]);

        DB::table('sellers')->updateOrInsert(['id' => self::VENDOR_SELLER], ['f_name' => 'A Kuwaiti vendor', 'status' => 'approved']);
        DB::table('shops')->updateOrInsert(
            ['slug' => self::VENDOR_SLUG],
            ['seller_id' => self::VENDOR_SELLER, 'author_type' => 'vendor', 'name' => 'A Kuwaiti vendor'],
        );
    }

    /** One shop's list, asked the way the app asks it. */
    private function sellerWiseListOf(string $slug, string $storefront, ?User $customer = null): TestResponse
    {
        return $this->listFrom(sprintf(self::SELLER_WISE, $slug), $storefront, $customer);
    }

    /**
     * The same list with nobody signed in. This route carries NO auth middleware -- the only one of the three that does not -- so an app that
     * has not logged anybody in still reaches it, and `$request->user()` is null rather than the request being refused.
     */
    private function sellerWiseListAnonymously(string $slug, string $storefront): TestResponse
    {
        $uri = sprintf(self::SELLER_WISE, $slug);

        app()->forgetInstance(StorefrontContext::class);
        $this->serveAsHttpRequest(uri: $uri);

        $response = $this->withoutHeader('X-Storefront')
            ->getJson(uri: $uri . '?limit=50&offset=1', headers: $this->storefrontHeader($storefront));

        $response->assertOk();

        return $response;
    }

    /**
     * One checkout of two sellers is one use, on the list as at the checkout. The list used to count its two order rows, and took a coupon
     * of two uses away from a customer whom the apply route still granted it.
     */
    public function test_the_applicable_list_counts_checkouts_and_not_their_orders(): void
    {
        DB::table('coupons')->where('code', self::KUWAITI)->update(['limit' => 2]);
        $customer = $this->customerWithACartIn('KW');
        foreach ([90001, 90002] as $orderId) {
            DB::table('orders')->insert([
                'id' => $orderId, 'customer_id' => $customer->id, 'is_guest' => 0, 'customer_type' => 'customer', 'order_group_id' => 'one-checkout',
                'coupon_code' => self::KUWAITI, 'order_status' => 'pending', 'payment_status' => 'unpaid', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->assertSame([self::KUWAITI], $this->codesIn($this->listFrom(self::APPLICABLE, 'KW', $customer), null));

        DB::table('orders')->where('id', 90002)->update(['order_group_id' => 'another-checkout']);

        $this->assertSame([], $this->codesIn($this->listFrom(self::APPLICABLE, 'KW', $customer), null), 'two checkouts are the two uses');
    }
}
