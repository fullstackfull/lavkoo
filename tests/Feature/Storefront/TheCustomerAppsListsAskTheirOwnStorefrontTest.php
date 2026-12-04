<?php

namespace Tests\Feature\Storefront;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\User;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontVisibility;
use ReflectionProperty;
use Tests\Support\BuildsStorefrontVisibilityWorld;
use Tests\TestCase;

/**
 * B-13, third clause: the CUSTOMER APP's lists honour the hide per storefront.
 *
 * The caches and the APIs of this mechanism were measured to the hilt and the app was not. What the earlier review established was an
 * ARGUMENT -- no response gained, lost or renamed a field, only list MEMBERSHIP narrows, and api/v2 and api/v3 are never narrowed, so the
 * seller app is untouched -- and an argument is not a measurement. Every reading of these lists went through the CONTROLLER with a
 * hand-built `Request`, after a test had bound the storefront by swapping the container instance. The app does neither: it sends
 * `X-Storefront` to an address, and nothing had ever checked that the header reaches the narrowing on the four routes its lists call.
 *
 * **That is not a detail of plumbing on these four routes, it is the whole question.** `/api/v1/categories`, `/api/v1/brands`,
 * `/api/v1/banners` and `/api/v1/coupon/list` carry NO `storefront` middleware -- no group above them binds a context -- so the narrowing
 * reaches them only through {@see StorefrontCatalog::contextOfUnboundRequest()}, which reads the request itself when nothing bound one.
 * That fallback is the only thing standing between a Kuwaiti shopper and a Saudi storefront's hidden categories, and it had no test on
 * any of these addresses.
 *
 * It is also why `app()->runningInConsole()` is switched off for this class, the way `BuildsStorefrontCatalog::serveAsHttpRequest` does:
 * the fallback asks that question first, and a test process is a console whatever address it calls, so a run that leaves it alone proves
 * the opposite of what it looks like. Measured both ways while writing this: with the flag left as PHPUnit sets it, the Kuwaiti request
 * is served the Saudi storefront's hidden category and hidden brand, in a green test.
 *
 * Both of the mechanism's two default rules are exercised on the app's own addresses, because they are opposites and a test of one says
 * nothing about the other: a CATEGORY or a BRAND is HIDDEN by a mapping row, and a BANNER or a COUPON is ASSIGNED by one.
 */
class TheCustomerAppsListsAskTheirOwnStorefrontTest extends TestCase
{
    use BuildsStorefrontVisibilityWorld;

    private const MAIN_BANNER_EVERYWHERE = 3;

    private const MAIN_BANNER_MAPPED = 4;

    /** @var array{private: string, public: string}|null */
    private static ?array $passportKeys = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontVisibilityWorld();
        $this->seedStorefrontVisibilityWorld();
        $this->insertBanner(id: self::MAIN_BANNER_EVERYWHERE, title: 'Everywhere main', type: 'Main Banner');
        $this->insertBanner(id: self::MAIN_BANNER_MAPPED, title: 'Mapped main', type: 'Main Banner');
        $this->useThrowawayPassportKeys();

        // The request these endpoints are reached by is an HTTP one, and the narrowing's unbound-request fallback asks that first.
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
    }

    /* ------------------------------------------------------------------------------------------------------------------- dormancy */

    public function test_with_the_markets_switched_off_every_list_answers_what_it_answers_today(): void
    {
        StorefrontVisibility::set(entityType: StorefrontVisibility::CATEGORY, entityId: self::MAPPED_CATEGORY, countries: ['KW']);
        StorefrontVisibility::set(entityType: StorefrontVisibility::BRAND, entityId: self::MAPPED_BRAND, countries: ['KW']);
        StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: self::MAIN_BANNER_MAPPED, countries: ['SA']);
        StorefrontVisibility::set(entityType: StorefrontVisibility::COUPON, entityId: $this->couponId('MAPPED'), countries: ['SA']);

        foreach ([null, 'SA', 'KW'] as $header) {
            self::assertSame([self::SHARED_CATEGORY, self::MAPPED_CATEGORY], $this->appCategoryIds($header), 'the category list');
            self::assertSame([self::SHARED_BRAND, self::MAPPED_BRAND], $this->appBrandIds($header), 'the brand list');
            self::assertSame(['Everywhere main', 'Mapped main'], $this->appBannerTitles($header), 'the banner list');
            self::assertSame(['Everywhere banner', 'Mapped banner'], $this->appHomePromoTitles($header), 'the home promo list');
            self::assertSame(['EVERYWHERE', 'MAPPED'], $this->appCouponCodes($header), 'the coupon list');
        }
    }

    public function test_with_the_markets_on_and_no_mapping_row_every_list_answers_what_it_answers_today(): void
    {
        $this->switchStorefrontsOn();

        foreach ([null, 'SA', 'KW'] as $header) {
            self::assertSame([self::SHARED_CATEGORY, self::MAPPED_CATEGORY], $this->appCategoryIds($header), 'the category list');
            self::assertSame([self::SHARED_BRAND, self::MAPPED_BRAND], $this->appBrandIds($header), 'the brand list');
            self::assertSame(['Everywhere main', 'Mapped main'], $this->appBannerTitles($header), 'the banner list');
            self::assertSame(['EVERYWHERE', 'MAPPED'], $this->appCouponCodes($header), 'the coupon list');
        }
    }

    /* ------------------------------------------------------------------------------- the app's four lists, narrowed by its own header */

    public function test_the_apps_category_list_drops_a_category_hidden_for_the_market_that_asked(): void
    {
        $this->switchStorefrontsOn();
        StorefrontVisibility::set(entityType: StorefrontVisibility::CATEGORY, entityId: self::MAPPED_CATEGORY, countries: ['KW']);

        self::assertSame([self::SHARED_CATEGORY], $this->appCategoryIds('KW'), 'the Kuwaiti app was offered a category Kuwait hides');
        self::assertSame([self::SHARED_CATEGORY, self::MAPPED_CATEGORY], $this->appCategoryIds('SA'), 'and Saudi Arabia still shows it');
        self::assertNotNull(
            Category::withoutGlobalScope('storefront_visibility')->find(self::MAPPED_CATEGORY),
            'the central category row is untouched: hiding is a mapping',
        );
    }

    public function test_the_apps_brand_list_drops_a_brand_hidden_for_the_market_that_asked(): void
    {
        $this->switchStorefrontsOn();
        StorefrontVisibility::set(entityType: StorefrontVisibility::BRAND, entityId: self::MAPPED_BRAND, countries: ['KW']);

        self::assertSame([self::SHARED_BRAND], $this->appBrandIds('KW'), 'the Kuwaiti app was offered a brand Kuwait hides');
        self::assertSame([self::SHARED_BRAND, self::MAPPED_BRAND], $this->appBrandIds('SA'));
        self::assertNotNull(Brand::withoutGlobalScope('storefront_visibility')->find(self::MAPPED_BRAND), 'the central brand row is untouched');
    }

    public function test_the_apps_banner_list_shows_an_assigned_banner_only_in_the_market_it_is_assigned_to(): void
    {
        $this->switchStorefrontsOn();
        StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: self::MAIN_BANNER_MAPPED, countries: ['SA']);

        self::assertSame(['Everywhere main'], $this->appBannerTitles('KW'), 'the Kuwaiti app was shown a banner assigned to Saudi Arabia');
        self::assertSame(['Everywhere main', 'Mapped main'], $this->appBannerTitles('SA'));
        self::assertNotNull(Banner::withoutGlobalScope('storefront_visibility')->find(self::MAIN_BANNER_MAPPED), 'the central banner row is untouched');
    }

    /** The home screen's promo grid is a second list of the same table, read by its own endpoint, so it is asked its own question. */
    public function test_the_apps_home_promo_grid_follows_the_same_assignment(): void
    {
        $this->switchStorefrontsOn();
        StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: 2, countries: ['SA']);

        self::assertSame(['Everywhere banner'], $this->appHomePromoTitles('KW'));
        self::assertSame(['Everywhere banner', 'Mapped banner'], $this->appHomePromoTitles('SA'));
    }

    public function test_the_apps_coupon_list_offers_a_coupon_only_in_the_market_it_is_limited_to(): void
    {
        $this->switchStorefrontsOn();
        $mapped = $this->couponId('MAPPED');
        StorefrontVisibility::set(entityType: StorefrontVisibility::COUPON, entityId: $mapped, countries: ['SA']);

        self::assertSame(['EVERYWHERE'], $this->appCouponCodes('KW'), 'the Kuwaiti app was offered a coupon limited to Saudi Arabia');
        self::assertSame(['EVERYWHERE', 'MAPPED'], $this->appCouponCodes('SA'));
        self::assertNotNull(Coupon::withoutGlobalScope('storefront_visibility')->find($mapped), 'the central coupon row is untouched');
    }

    /**
     * The app sends a header; a request that sends none is the one the installed apps send today, and it is answered by the DEFAULT
     * market. Without this the four tests above would pass just as well if the header were ignored and every answer were Kuwait's.
     */
    public function test_a_request_that_names_no_market_is_answered_by_the_default_market(): void
    {
        $this->switchStorefrontsOn();
        StorefrontVisibility::set(entityType: StorefrontVisibility::CATEGORY, entityId: self::MAPPED_CATEGORY, countries: ['SA']);
        StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: self::MAIN_BANNER_MAPPED, countries: ['KW']);

        self::assertSame([self::SHARED_CATEGORY], $this->appCategoryIds(null), 'a headerless request is the Saudi storefront');
        self::assertSame(['Everywhere main'], $this->appBannerTitles(null));
        self::assertSame([self::SHARED_CATEGORY, self::MAPPED_CATEGORY], $this->appCategoryIds('KW'), 'and Kuwait is still its own');
    }

    /**
     * One market's answer is never served to another out of a cache: the lists above are read through caches keyed per storefront, so the
     * order the two markets ask in must not change either answer.
     */
    public function test_the_market_that_asks_second_is_not_served_the_first_markets_answer(): void
    {
        $this->switchStorefrontsOn();
        StorefrontVisibility::set(entityType: StorefrontVisibility::CATEGORY, entityId: self::MAPPED_CATEGORY, countries: ['KW']);
        StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: self::MAIN_BANNER_MAPPED, countries: ['SA']);

        self::assertSame([self::SHARED_CATEGORY, self::MAPPED_CATEGORY], $this->appCategoryIds('SA'), 'Saudi Arabia first');
        self::assertSame([self::SHARED_CATEGORY], $this->appCategoryIds('KW'), 'then Kuwait, with the Saudi answer already warm');
        self::assertSame(['Everywhere main'], $this->appBannerTitles('KW'), 'Kuwait first');
        self::assertSame(['Everywhere main', 'Mapped main'], $this->appBannerTitles('SA'), 'then Saudi Arabia');
    }

    /** Nothing about the SHAPE of an answer changes: only membership narrows, which is what both Flutter apps already handle. */
    public function test_a_narrowed_list_carries_the_same_fields_as_an_unnarrowed_one(): void
    {
        $this->switchStorefrontsOn();
        StorefrontVisibility::set(entityType: StorefrontVisibility::CATEGORY, entityId: self::MAPPED_CATEGORY, countries: ['KW']);

        $saudi = $this->appList('/api/v1/categories', 'SA');
        $kuwaiti = $this->appList('/api/v1/categories', 'KW');

        self::assertCount(2, $saudi);
        self::assertCount(1, $kuwaiti);
        self::assertSame(array_keys($saudi[0]), array_keys($kuwaiti[0]), 'a narrowed answer gained, lost or renamed a field');
    }

    /* ------------------------------------------------------------------------------------------------------------------- the lists */

    /** @return list<int> */
    private function appCategoryIds(?string $storefront): array
    {
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $this->appList('/api/v1/categories', $storefront));
        sort($ids);

        return $ids;
    }

    /** @return list<int> */
    private function appBrandIds(?string $storefront): array
    {
        $ids = array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->appJson('/api/v1/brands?limit=50&offset=1', $storefront)['brands'],
        );
        sort($ids);

        return $ids;
    }

    /** @return list<string> */
    private function appBannerTitles(?string $storefront): array
    {
        return $this->titlesOf($this->appList('/api/v1/banners', $storefront));
    }

    /** @return list<string> */
    private function appHomePromoTitles(?string $storefront): array
    {
        return $this->titlesOf($this->appList('/api/v1/banners/home-promos', $storefront));
    }

    /** @return list<string> */
    private function appCouponCodes(?string $storefront): array
    {
        $customer = new User();
        $customer->id = 5;

        $body = $this->actingAs($customer, 'api')
            ->getJson('/api/v1/coupon/list?limit=50&offset=1', $this->appHeaders($storefront))->assertOk()->json();

        $codes = array_map(static fn (array $row): string => (string) $row['code'], $body['coupons']);
        sort($codes);

        return $codes;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function titlesOf(array $rows): array
    {
        $titles = array_map(static fn (array $row): string => (string) $row['title'], $rows);
        sort($titles);

        return $titles;
    }

    /** @return list<array<string, mixed>> */
    private function appList(string $uri, ?string $storefront): array
    {
        return $this->appJson($uri, $storefront);
    }

    /** One request of the customer app: its address, and the market header it sends when it has one. */
    private function appJson(string $uri, ?string $storefront): array
    {
        $separator = str_contains($uri, '?') ? '&' : '?';

        // Per request, and never through `withHeaders()`: that merges into the test client's default headers and keeps sending them
        // for the rest of the test, so a request meant to name NO market would carry the one named on the line above. The tests here
        // that ask what a headerless request is answered would be green and worthless.
        return $this->getJson($uri . $separator . 'guest_id=7', $this->appHeaders($storefront))->assertOk()->json();
    }

    /** @return array<string, string> */
    private function appHeaders(?string $storefront): array
    {
        return $storefront === null ? [] : [StorefrontResolver::HEADER => $storefront];
    }

    private function couponId(string $code): int
    {
        return (int) Coupon::withoutGlobalScope('storefront_visibility')->where('code', $code)->value('id');
    }

    /** The `auth:api` guard builds Passport's resource server, which wants keys this installation's test environment has none of. */
    private function useThrowawayPassportKeys(): void
    {
        if (self::$passportKeys === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $private);
            self::$passportKeys = ['private' => $private, 'public' => openssl_pkey_get_details($key)['key']];
        }

        config(['passport.private_key' => self::$passportKeys['private'], 'passport.public_key' => self::$passportKeys['public']]);
    }
}
