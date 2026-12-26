<?php

namespace Tests\Feature\Storefront;

use App\Models\ThemeSection;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontContext;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\StorefrontTestCase;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\BuildsThemeWorld;

/**
 * I1-12.3's last uncovered clause, finished: a Kuwaiti coupon on the two WEB PAGES a customer meets one on, in dinars.
 *
 * {@see StorefrontCouponCustomerViewTest} drove the clause's other half, the two API lists, and said so: "These are the lists. The two pages
 * are the increment after this one." These are the pages -- the coupon strip of the home page and the coupons page of the account -- and with
 * them the row's sentence "no test renders a Kuwaiti coupon where a customer sees it" is answered everywhere it named.
 *
 * The pages are where the risk actually lives. The lists answer the coupon ROWS and nothing converts them; both of these pages print through
 * `webCurrencyConverter()`, which asks `currency_model` for its rate and `decimal_point_settings` for its places, and `StorefrontCurrency`
 * overrides both on a non-default storefront. The world here is the money world, whose platform converts from the riyal at 3.75 and states TWO
 * decimal places, so each override is visible in the printed string by itself: lose the model and 1.505 is multiplied, lose the places and it
 * is rounded to 1.51. A customer reads that number on the screen where they decide to use the coupon.
 *
 * The SIGN does not come from where the call reads as though it does, and the mutations below are how that was settled rather than assumed.
 * `webCurrencyConverter()` passes `getCurrencyCode('web')` into `setCurrencySymbol()`, but `getCurrencySymbol()` ignores the code it is handed:
 * it answers `StorefrontCurrency::symbolInForce()` first, and falls back to the session's `currency_symbol`, which `loadCurrency()` wrote from
 * the `system_default_currency` this storefront also overrides. Two independent sources that agree -- so breaking either one on its own leaves
 * every case here green, and only breaking both turns KD into SAR. Stated because a reader of the one line would expect otherwise.
 *
 * Every case runs on both of the platform's currency models, and the Saudi figures below are the measured baseline of each: 10.00SAR where the
 * platform sells in one currency and 37.50SAR where it converts. The second is the conversion happening, on the same page, in the same render,
 * to the market that has always had it -- which is what makes the Kuwaiti 1.505 beside it a measurement rather than an assumption.
 *
 * What is NOT covered: the home page is rendered through `theme-sections.home`, the way {@see StorefrontThemeProductRailTest} renders it, so
 * the route around it is not driven here; the account page IS driven over its real route, with its middleware, its controller's query and its
 * template. The Aster theme prints both of these differently and is not rendered by any test.
 */
class StorefrontCouponOnTheCustomersPagesTest extends StorefrontTestCase
{
    use BuildsStorefrontCouponWorld;
    use BuildsStorefrontMoneyWorld;
    use BuildsThemeWorld;

    private const ACCOUNT_PAGE = '/user-coupons';

    private const KUWAITI = 'DINAR';

    private const SAUDI = 'RIYAL';

    /** What the admin form stores for Kuwait, to the dinar's three places. */
    private const KUWAITI_DISCOUNT = 1.505;

    private const KUWAITI_MINIMUM = 10.505;

    private const SAUDI_DISCOUNT = 10.0;

    private const SAUDI_MINIMUM = 20.0;

    /** The two figures of the Kuwaiti coupon as a page prints them: the stored dinars, to three places, marked with the dinar's own sign. */
    private const KUWAITI_DISCOUNT_SHOWN = '1.505KD';

    private const KUWAITI_MINIMUM_SHOWN = '10.505KD';

    /** The platform's own setting, which the dinar's three places have to override to reach the page. */
    private const PLATFORM_DECIMALS = 2;

    /** The riyal's rate on the converting platform. Every assertion about Kuwait below is about it not being applied. */
    private const RIYAL_RATE = 3.75;

    /** @var array<string, string> the pages a customer meets a coupon on, and the method that renders each */
    private const PAGES = [
        'the coupon strip of the home page' => 'theHomePage',
        'the coupons page of the account' => 'theAccountCouponsPage',
    ];

    /** @var array<string, string> */
    private const PLATFORMS = [
        'a platform that sells in one currency' => 'single_currency',
        'a platform that converts from a base currency' => 'multi_currency',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createCheckoutPageTables();
        $this->buildStorefrontMoneyWorld();
        $this->buildStorefrontCouponWorld();
        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();

        $this->giveCoupon(code: self::KUWAITI, country: 'KW', attributes: ['discount' => self::KUWAITI_DISCOUNT, 'min_purchase' => self::KUWAITI_MINIMUM]);
        $this->giveCoupon(code: self::SAUDI, country: null, attributes: ['discount' => self::SAUDI_DISCOUNT, 'min_purchase' => self::SAUDI_MINIMUM]);
        $this->giveTheOneThemeACouponStrip();
        $this->signIn($this->makeCustomer(['is_active' => 1]));

        // The first render of a session is the one that works the language out, and it would be the only render with a text direction -- which
        // has nothing to do with the coupon. Pinned the way {@see WebOrderPageMarketTest} pins it.
        session(['local' => 'en', 'direction' => 'ltr']);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function everyPageOnEveryPlatform(): array
    {
        $cases = [];

        foreach (self::PAGES as $page => $render) {
            foreach (self::PLATFORMS as $platform => $model) {
                $cases[$page . ', on ' . $platform] = [$render, $model];
            }
        }

        return $cases;
    }

    /**
     * The same pages with the figures the SAUDI market prints on each platform, measured on the head this test was written against.
     *
     * They are the baseline, not a rule being restated: 10.00SAR is the stored amount at the platform's two places, and 37.50SAR is that amount
     * through the platform's own converter at the riyal's rate. Nothing in this work may move either of them.
     *
     * @return array<string, array{0: string, 1: string, 2: list<string>}>
     */
    public static function everyPageWithTheSaudiBaseline(): array
    {
        $shown = ['single_currency' => ['10.00SAR', '20.00SAR'], 'multi_currency' => ['37.50SAR', '75.00SAR']];
        $cases = [];

        foreach (self::PAGES as $page => $render) {
            foreach (self::PLATFORMS as $platform => $model) {
                $cases[$page . ', on ' . $platform] = [$render, $model, $shown[$model]];
            }
        }

        return $cases;
    }

    /**
     * The same pages with every figure they print while the currency switch is shut: both coupons, both through the platform's converter.
     *
     * 1.51 is the dinar's 1.505 at the platform's two places, and 5.64 is that same amount multiplied by the riyal's rate -- which is precisely
     * what a Kuwaiti customer must never be shown, and precisely what they are shown while the feature that stops it is off.
     *
     * @return array<string, array{0: string, 1: string, 2: list<string>}>
     */
    public static function everyPageWithTheDormantFigures(): array
    {
        $shown = [
            'single_currency' => ['1.51SAR', '10.51SAR', '10.00SAR', '20.00SAR'],
            'multi_currency' => ['5.64SAR', '39.39SAR', '37.50SAR', '75.00SAR'],
        ];
        $cases = [];

        foreach (self::PAGES as $page => $render) {
            foreach (self::PLATFORMS as $platform => $model) {
                $cases[$page . ', on ' . $platform] = [$render, $model, $shown[$model]];
            }
        }

        return $cases;
    }

    #[DataProvider('everyPageOnEveryPlatform')]
    public function test_the_page_shows_a_kuwaiti_coupon_in_dinars(string $render, string $model): void
    {
        $this->runThePlatformAs($model);

        $this->assertSame(
            [self::KUWAITI_DISCOUNT_SHOWN, self::KUWAITI_MINIMUM_SHOWN],
            $this->moneyPrintedOn($this->{$render}('KW')),
            sprintf(
                'the page prints the coupon as it is stored and in the market\'s own money. A conversion would have multiplied it by %s, and the platform\'s own currency would have marked it SAR.',
                self::RIYAL_RATE,
            ),
        );
    }

    /**
     * The dinar's third place, which is the clause that cannot be read off the figures alone.
     *
     * KWD is written with three places and this platform's setting says two, so three on the page came from the currency and nowhere else. A
     * lost override does not drop the coupon or change its sign: it quietly rounds 1.505 to 1.51, which looks like a price.
     */
    #[DataProvider('everyPageOnEveryPlatform')]
    public function test_the_third_place_of_the_dinar_reaches_the_page_though_the_platform_states_two(string $render, string $model): void
    {
        $this->runThePlatformAs($model);

        $this->assertSame(self::PLATFORM_DECIMALS, (int) getWebConfig('decimal_point_settings'), 'the platform states two places');

        foreach ($this->moneyPrintedOn($this->{$render}('KW')) as $figure) {
            $this->assertMatchesRegularExpression(
                '/\.\d{3}[A-Z]+$/',
                $figure,
                $figure . ' is printed to the platform\'s places rather than the dinar\'s three, so a customer is shown a rounded dinar.',
            );
        }
    }

    #[DataProvider('everyPageWithTheSaudiBaseline')]
    public function test_the_saudi_page_prints_exactly_what_it_printed_before(string $render, string $model, array $shown): void
    {
        $this->runThePlatformAs($model);

        $this->assertSame($shown, $this->moneyPrintedOn($this->{$render}('SA')), 'the default market keeps the platform\'s own figures');
    }

    #[DataProvider('everyPageOnEveryPlatform')]
    public function test_the_page_of_one_market_never_offers_the_others_code(string $render, string $model): void
    {
        $this->runThePlatformAs($model);

        $kuwaiti = $this->{$render}('KW');
        $this->assertStringContainsString(self::KUWAITI, $kuwaiti, 'Kuwait is offered its own coupon');
        $this->assertStringNotContainsString(self::SAUDI, $kuwaiti, 'and not a code written for another market');

        $saudi = $this->{$render}('SA');
        $this->assertStringContainsString(self::SAUDI, $saudi);
        $this->assertStringNotContainsString(self::KUWAITI, $saudi);
    }

    /**
     * The whole thing is dormant behind its switch, and this is what says the dinar on the pages above comes from the feature and from nothing else.
     *
     * With the currency switch shut, {@see CouponCountry::narrow()} narrows nothing by design -- a coupon's country says which currency it was
     * typed in, and that means nothing while no storefront trades in its own money -- so both coupons are offered to every visitor and both are
     * printed through the platform's own converter at its own two places. These figures are that state, measured: the pages as they are today.
     *
     * It is also the strongest single statement this class makes. Breaking any ONE part of the seam leaves the pages correct, because the sign
     * has two sources that agree (see the mutations recorded on the row); shutting the switch turns the whole seam off at once, and the four
     * figures below are what the customer is shown then.
     *
     * @param list<string> $shown
     */
    #[DataProvider('everyPageWithTheDormantFigures')]
    public function test_a_shut_currency_switch_leaves_the_pages_as_they_are_today(string $render, string $model, array $shown): void
    {
        $this->runThePlatformAs($model);
        config(['gcc.storefronts.currency.enabled' => false]);

        $page = $this->{$render}('KW');

        // Canonicalizing: with nothing narrowed both coupons are on the page, and the two pages order them by different columns.
        $this->assertEqualsCanonicalizing($shown, $this->moneyPrintedOn($page), 'every amount is the platform\'s own, in the platform\'s money');
        $this->assertStringContainsString(self::KUWAITI, $page);
        $this->assertStringContainsString(self::SAUDI, $page, 'and nothing is narrowed to a market while the switch is shut');
    }

    /**
     * Every amount of money a page printed, in the order it printed them.
     *
     * Read as "digits, then a currency's sign", from the signs of the money world itself rather than a list written here -- so a figure marked
     * with the wrong currency is caught by the same assertion as a figure of the wrong size, and a second currency appearing on a page is
     * caught by neither being able to hide in a substring match.
     *
     * @return list<string>
     */
    private function moneyPrintedOn(string $page): array
    {
        $signs = implode('|', array_map(static fn (array $currency): string => preg_quote($currency['symbol'], '/'), self::MONEY_CURRENCIES));

        preg_match_all('/\d[\d,]*(?:\.\d+)?\x{00A0}?(?:' . $signs . ')/u', $page, $matches);

        // The look sets the letters of a currency apart from its amount, with a space that never breaks.
        return str_replace("\u{00A0}", '', $matches[0]);
    }

    /** The home page of the market, rendered the way {@see StorefrontThemeProductRailTest} renders it: the sections themselves, not the route. */
    private function theHomePage(string $market): string
    {
        $this->app->forgetInstance(StorefrontContext::class);
        $this->serveRequestFromStorefront(country: $market);

        return view('theme-sections.home')->render();
    }

    /**
     * The account's coupons page over its real route, as a signed-in customer of the market.
     *
     * `?storefront=` is the explicit choice `StorefrontResolver::contextForRequest` reads first, and is how a visitor names a market on a
     * platform serving several of them. The request runs the customer guard, the storefront middleware and the controller's own query.
     */
    private function theAccountCouponsPage(string $market): string
    {
        $this->app->forgetInstance(StorefrontContext::class);

        return $this->get(self::ACCOUNT_PAGE . '?storefront=' . $market)->assertOk()->getContent();
    }

    /** One theme, serving every market, carrying the strip. What tells the two markets' pages apart is the money printed on them. */
    private function giveTheOneThemeACouponStrip(): void
    {
        $version = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Lavkoo', country: null, active: true), revision: 1, spacerHeight: 10);

        ThemeSection::query()->create([
            'theme_version_id' => $version->id,
            'page' => 'home',
            'type' => 'coupon_strip',
            'sort_order' => 2,
            'settings' => ['title' => 'Offers', 'limit' => 4],
        ]);
    }
}
