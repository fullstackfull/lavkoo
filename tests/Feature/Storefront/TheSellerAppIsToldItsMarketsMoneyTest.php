<?php

namespace Tests\Feature\Storefront;

use App\Services\Marketplace\SellerStorefront;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * `GET api/v3/seller/seller-center/market-config`: which market a seller request works in, and that market's money (K-17.0, K-17.2), and
 * what a build that sends no market gets (K-14).
 *
 * Two things are proved together here because they are one mechanism. The seller API has never resolved a market at all -- `X-Storefront`
 * reached the market SCOPE (K-09) and nothing else, so the app was answered the platform's currency and the platform's decimals whichever
 * market the seller was working in. {@see SellerStorefront} is that resolution and {@see \App\Services\Marketplace\SellerMarketConfig} is
 * its one reader.
 *
 * **The compatibility half is the point of the default.** Every seller build in the field was made before the header existed; the current
 * builds send none either while their own storefront flag is off. So a header-less request must be the Saudi storefront, and
 * `BuildThatSendsNoStorefrontHeaderTest` proves that for the routes a build calls today. This file proves it for the new resolution, with
 * the switch ON -- the state in which it could go wrong -- and proves that `GET api/v1/config`, the answer every installed build actually
 * reads, is unmoved by any of it.
 *
 * Driven through the real route with a real bearer token, so `seller_api_auth` resolves the principal and `seller_market` binds the grant:
 * reading the service by hand could not tell a bound request from an unbound one, and the resolution is about what the bind produced.
 */
class TheSellerAppIsToldItsMarketsMoneyTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;
    use RestoresLanguageFiles;

    private const ADDRESS = '/api/v3/seller/seller-center/market-config';

    /** What the platform itself is set up with, so a per-market answer can be told from the platform's own. */
    private const PLATFORM_DECIMALS = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildSellerMarketWorld();
        // The seller answers sampled by `twoOtherSellerAnswers()` read columns the world builder leaves opt-in.
        // Without them `seller-center/overview` cannot answer at all, and what it answers instead is not a seller
        // answer this test may compare.
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->createTheMarketGrantTable();
        $this->givePlatformItsMoneySettings();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    // ---- the platform of today: the resolution is off ----------------------------------------------------------------

    /**
     * **Nothing is switched on, which is every installation today.** The endpoint answers the platform's own configuration and says so, so
     * an app can tell a per-market answer from the global one instead of guessing which it got.
     */
    public function test_with_the_resolution_off_the_answer_is_the_platform_configuration(): void
    {
        $answer = $this->theConfig();

        $answer->assertOk();
        $this->assertFalse($answer->json('per_market'), 'no market decided this answer');
        $this->assertNull($answer->json('market'));
        $this->assertSame('SA', $answer->json('country_code'), 'the platform\'s own country_code setting');
        $this->assertSame('SAR', $answer->json('currency_code'));
        $this->assertSame('SR', $answer->json('currency_symbol'));
        $this->assertSame(self::PLATFORM_DECIMALS, $answer->json('decimal_point_settings'));
    }

    /** And with the resolution off nothing a request names moves it, so a build sending a market is answered the platform's money. */
    #[DataProvider('everyOtherMarket')]
    public function test_with_the_resolution_off_a_named_market_moves_nothing(string $market): void
    {
        $this->switchStorefrontsOn();
        config(['gcc.storefronts.currency.enabled' => true]);

        $answer = $this->theConfig(market: $market);

        $this->assertFalse($answer->json('per_market'));
        $this->assertSame('SAR', $answer->json('currency_code'), 'a market named while the resolution is off is not read');
        $this->assertSame(self::PLATFORM_DECIMALS, $answer->json('decimal_point_settings'));
        $this->assertNull(app(SellerStorefront::class)->market(), 'nothing is resolved while the switch is off');
    }

    // ---- K-14: the build that sends no market --------------------------------------------------------------------------

    /**
     * The installed build, with the resolution ON and all six markets open: no header, so Saudi Arabia -- and Saudi Arabia because the
     * configuration's default country says so, which the next test measures by moving it.
     */
    public function test_with_the_resolution_on_a_build_that_sends_no_market_works_in_the_saudi_storefront(): void
    {
        $this->switchTheResolutionOn();

        $answer = $this->theConfig();

        $this->assertTrue($answer->json('per_market'));
        $this->assertSame('SA', $answer->json('market'));
        $this->assertSame('SA', $answer->json('country_code'));
        $this->assertSame('SAR', $answer->json('currency_code'), 'the default market reads the platform\'s own money');
        $this->assertSame(self::PLATFORM_DECIMALS, $answer->json('decimal_point_settings'));
    }

    /** It is the configured default that decides and not a country code written in this code. */
    public function test_the_market_a_header_less_build_works_in_is_the_configured_default(): void
    {
        $this->switchTheResolutionOn();
        config(['gcc.storefronts.default_country' => 'AE']);

        $this->assertSame('AE', $this->theConfig()->json('market'));
    }

    /** A header the resolver cannot use is not a market, so it falls to the default exactly as no header does. */
    #[DataProvider('headersThatNameNoMarket')]
    public function test_a_header_that_names_no_market_works_in_the_default_market(string $value): void
    {
        $this->switchTheResolutionOn();

        $answer = $this->theConfig(market: $value);

        $this->assertSame('SA', $answer->json('market'));
        $this->assertSame('SAR', $answer->json('currency_code'));
    }

    /** @return array<string, array{0: string}> */
    public static function headersThatNameNoMarket(): array
    {
        return [
            'a market the platform does not serve' => ['ZZ'],
            'a name rather than a code' => ['Kuwait'],
            'a two-letter word that is no market of this platform' => ['GB'],
        ];
    }

    /** A market that is configured but switched off serves nobody, so naming it is naming no market: it falls to the default too. */
    public function test_a_market_that_is_configured_but_not_active_works_in_the_default_market(): void
    {
        $this->switchTheResolutionOn();
        config(['gcc.storefronts.countries.AE.active' => false]);

        $answer = $this->theConfig(market: 'AE');

        $this->assertSame('SA', $answer->json('market'), 'an inactive market cannot be worked in');
        $this->assertSame('SAR', $answer->json('currency_code'));
    }

    /** @return array<string, array{0: string}> */
    public static function everyOtherMarket(): array
    {
        return ['AE' => ['AE'], 'KW' => ['KW'], 'QA' => ['QA'], 'BH' => ['BH'], 'OM' => ['OM']];
    }

    // ---- the header, for a principal whose rows do not restrict it -----------------------------------------------------

    /** An unrestricted principal -- every seller while the market grants are off -- names its market with the header the app already sends. */
    public function test_an_unrestricted_seller_works_in_the_market_its_header_names(): void
    {
        $this->switchTheResolutionOn();

        $answer = $this->theConfig(market: 'AE');

        $this->assertSame('AE', $answer->json('market'));
        $this->assertSame('AE', $answer->json('country_code'), 'the country this seller is working in, not the platform\'s setting');
        $this->assertSame('AED', $answer->json('currency_code'));
        $this->assertSame('AED', $answer->json('currency_symbol'));
    }

    /** `market` is what the app sends back to be served there, and `country_code` is what it reads a phone number and an address by. */
    public function test_a_seller_in_a_second_shop_is_told_the_shop_and_the_country_it_stands_in(): void
    {
        $this->switchTheResolutionOn();
        config(['gcc.storefronts.countries.XA' => ['path' => 'sa-outlet', 'currency' => 'SAR', 'active' => true, 'country' => 'SA']]);

        $answer = $this->theConfig(market: 'XA');

        $this->assertSame(['XA', 'SA', 'SAR'], [$answer->json('market'), $answer->json('country_code'), $answer->json('currency_code')]);
    }

    /**
     * The decimals are the MARKET's and not the platform's, which is the figure this endpoint exists for: a Kuwaiti seller's app rounding a
     * dinar at two places loses a third of a fils on every amount it prints.
     */
    public function test_a_three_decimal_market_is_answered_three_decimals_while_saudi_arabia_keeps_two(): void
    {
        $this->switchTheResolutionOn();

        $this->assertSame(3, $this->theConfig(market: 'KW')->json('decimal_point_settings'));
        $this->assertSame('KWD', $this->theConfig(market: 'KW')->json('currency_code'));
        $this->assertSame(self::PLATFORM_DECIMALS, $this->theConfig(market: 'SA')->json('decimal_point_settings'));
    }

    /** Each of the five markets that trade in their own money is answered that money, and no two of them are answered the same. */
    #[DataProvider('marketsWithTheirOwnMoney')]
    public function test_each_market_is_answered_its_own_currency_and_decimals(string $market, string $currency, int $decimals): void
    {
        $this->switchTheResolutionOn();

        $answer = $this->theConfig(market: $market);

        $this->assertSame($market, $answer->json('market'));
        $this->assertSame($currency, $answer->json('currency_code'));
        $this->assertSame($decimals, $answer->json('decimal_point_settings'));
    }

    /** @return array<string, array{0: string, 1: string, 2: int}> */
    public static function marketsWithTheirOwnMoney(): array
    {
        return [
            'the Emirates' => ['AE', 'AED', 2],
            'Kuwait' => ['KW', 'KWD', 3],
            'Qatar' => ['QA', 'QAR', 2],
            'Bahrain' => ['BH', 'BHD', 3],
            'Oman' => ['OM', 'OMR', 3],
        ];
    }

    // ---- the principal's scope ---------------------------------------------------------------------------------------

    /** A grant of exactly one market works in it with nothing named: the scope decides, not the header. */
    public function test_a_seller_granted_one_market_works_in_it_without_naming_it(): void
    {
        $this->switchTheResolutionOn();
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'KW');

        $answer = $this->theConfig();

        $this->assertSame('KW', $answer->json('market'));
        $this->assertSame('KWD', $answer->json('currency_code'));
        $this->assertSame(3, $answer->json('decimal_point_settings'));
    }

    /**
     * **The header widens nothing here either.** A request naming a market the rows do not hold is refused by `EnforceSellerMarketScope`
     * before the controller runs, so this endpoint is not a way to read another market's configuration out of a restricted account.
     */
    public function test_naming_a_market_outside_the_grant_is_refused_before_the_endpoint_runs(): void
    {
        $this->switchTheResolutionOn();
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');

        $refused = $this->theConfig(market: self::UNGRANTED_MARKET);

        $refused->assertStatus(403);
        $this->assertSame('market_scope', $refused->json('errors.0.code'));
        $this->assertNull($refused->json('currency_code'), 'the refusal carries no market configuration at all');

        // The unrestricted twin: the same call naming the market the rows DO hold is answered, so the 403 is the grant and not the address.
        $this->assertSame('AED', $this->theConfig(market: 'AE')->json('currency_code'));
    }

    /**
     * A grant of several markets that names none, and does not hold the default market: there is no one market, and a seller of Kuwait and
     * Bahrain has no business being told the riyal is their money. The answer is the platform's configuration with `per_market` false --
     * the same shape the markets list already refuses a create with, and never a quiet fall back to a market the seller does not hold.
     */
    public function test_a_grant_of_two_markets_that_names_none_works_in_no_market_rather_than_in_the_default(): void
    {
        $this->switchTheResolutionOn();
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'KW');
        $this->grantMarket(sellerId: self::SELLER, market: 'BH');

        $answer = $this->theConfig();

        $this->assertFalse($answer->json('per_market'));
        $this->assertNull($answer->json('market'));
        $this->assertSame('SAR', $answer->json('currency_code'), 'the platform\'s configuration, said to be the platform\'s');
        $this->assertSame(3, $this->theConfig(market: 'KW')->json('decimal_point_settings'), 'naming one of the two settles it');
    }

    /** A grant of several that DOES hold the default market falls to the default, which is a market the seller holds. */
    public function test_a_grant_that_holds_the_default_market_falls_to_it(): void
    {
        $this->switchTheResolutionOn();
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');

        $answer = $this->theConfig();

        $this->assertTrue($answer->json('per_market'));
        $this->assertSame('SA', $answer->json('market'));
    }

    // ---- what the resolution does NOT do -----------------------------------------------------------------------------

    /**
     * The seller API stays cross-country: resolving a market for the configuration answer must not start narrowing a seller's own rows, and
     * must not bind the context every storefront reader reads. A seller sees every product and every order of their shop, whichever market
     * it belongs to, and that is `SellerMarketScope`'s business and not this one's.
     */
    public function test_the_resolution_binds_no_storefront_context_and_narrows_nothing(): void
    {
        $this->switchTheResolutionOn();

        $this->theConfig(market: 'AE')->assertOk();

        $this->assertSame(
            [],
            array_values(array_filter(
                array_map(static fn ($route) => $route->uri(), iterator_to_array(Route::getRoutes())),
                fn (string $uri): bool => str_starts_with($uri, 'api/v3/seller') && in_array('storefront', $this->middlewareOf($uri), true),
            )),
            'a seller route binding a storefront would narrow the catalogue a seller works on',
        );
    }

    /**
     * **Nothing else a seller asks moves.** The resolution exists for one answer, so turning it on must leave every other seller answer
     * byte for byte what it was -- which is the Saudi-behaviour rule, measured rather than asserted in a comment. `GET api/v1/config`, the
     * answer every installed build actually reads, resolves no storefront at all and is pinned by
     * `BuildThatSendsNoStorefrontHeaderTest::test_the_configuration_an_installed_build_asks_for_first_is_read_in_the_default_market`.
     */
    public function test_turning_the_resolution_on_changes_no_other_seller_answer(): void
    {
        $before = $this->twoOtherSellerAnswers();

        $this->switchTheResolutionOn();

        $this->assertSame($before, $this->twoOtherSellerAnswers(), 'resolving a market moved an answer this change is not about');
        $this->assertNotSame([], $before, 'the answers compared are real ones');
    }

    /**
     * And naming a market does not move them either, with the resolution on: the seller API is cross-country, so a seller working in the
     * Emirates still reads their whole shop.
     */
    public function test_naming_a_market_changes_no_other_seller_answer(): void
    {
        $this->switchTheResolutionOn();

        $this->assertSame($this->twoOtherSellerAnswers(), $this->twoOtherSellerAnswers(market: 'AE'));
    }

    /** @return array<string, array<mixed>> two seller answers that have nothing to do with this change, keyed by address */
    private function twoOtherSellerAnswers(?string $market = null): array
    {
        $answers = [];

        foreach (['/api/v3/seller/seller-center/markets', '/api/v3/seller/seller-center/overview'] as $address) {
            $answer = $this->asTheSeller(address: $address, market: $market);

            // An answer is only worth comparing if it ANSWERED. Compared without this, two failures of the same
            // address match each other and the comparison reports that nothing moved -- which is how a 500 from
            // this very address survived a green suite: the bodies differed only inside their stack traces.
            $answer->assertOk();

            $answers[$address] = [$answer->status(), $answer->json()];
        }

        return $answers;
    }

    /** The endpoint is the caller's own: without a seller credential the address answers nothing. */
    public function test_without_a_seller_token_the_endpoint_answers_nothing(): void
    {
        $this->switchTheResolutionOn();

        $this->flushHeaders();
        $answered = $this->withHeaders(['Accept' => 'application/json'])->json('GET', self::ADDRESS);

        $this->assertNotSame(200, $answered->status());
    }

    // ---- what the tests build and read -----------------------------------------------------------------------------

    private function switchTheResolutionOn(): void
    {
        config([SellerStorefront::SWITCH => true, 'gcc.storefronts.currency.enabled' => true]);
        $this->switchStorefrontsOn();
    }

    private function theConfig(?string $market = null): TestResponse
    {
        return $this->asTheSeller(address: self::ADDRESS, market: $market);
    }

    private function asTheSeller(string $address, ?string $market): TestResponse
    {
        $headers = ['Authorization' => 'Bearer ' . self::SELLER_TOKEN, 'Accept' => 'application/json']
            + ($market === null ? [] : [StorefrontResolver::HEADER => $market]);

        // `withHeaders()` merges into the headers of the test, so a market named by one call would still be sent by the next.
        $this->flushHeaders();

        return $this->withHeaders($headers)->json('GET', $address);
    }

    /**
     * What the platform is set up with: the five other markets' currency rows, so a market that trades in its own money has one to be
     * found, and the three settings this answer reads. The default market's own money is the riyal the seller world already inserted.
     */
    private function givePlatformItsMoneySettings(): void
    {
        foreach ([2 => ['AED', 'AED'], 3 => ['KWD', 'KWD'], 4 => ['QAR', 'QR'], 5 => ['BHD', 'BD'], 6 => ['OMR', 'RO']] as $id => [$code, $symbol]) {
            DB::table('currencies')->insert([
                'id' => $id, 'name' => $code, 'symbol' => $symbol, 'code' => $code, 'exchange_rate' => 1, 'status' => 1,
                'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
            ]);
        }

        DB::table('business_settings')->insert([
            ['type' => 'currency_model', 'value' => 'multi_currency', 'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00'],
            ['type' => 'decimal_point_settings', 'value' => (string) self::PLATFORM_DECIMALS, 'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00'],
            ['type' => 'currency_symbol_position', 'value' => 'right', 'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00'],
            ['type' => 'country_code', 'value' => 'SA', 'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00'],
        ]);

        Cache::forget('active_currency_list');
        clearWebConfigCacheKeys();
    }

    /**
     * The middleware a route declares, read with `middleware()` and deliberately NOT with `gatherMiddleware()`: gathering also resolves the
     * route's controller, and one controller of this platform opens its constructor with a MySQL-only statement.
     *
     * @return list<string>
     */
    private function middlewareOf(string $uri): array
    {
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === $uri) {
                return $route->middleware();
            }
        }

        return [];
    }
}
