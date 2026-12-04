<?php

namespace Tests\Feature\Storefront;

use App\Models\User;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontContext;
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
}
