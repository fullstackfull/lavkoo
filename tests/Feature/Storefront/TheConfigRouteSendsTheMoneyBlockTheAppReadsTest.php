<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\DB;
use ReflectionProperty;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsApiConfigWorld;

/**
 * The money block on the answer the customer app starts from, taken off the ROUTE and committed as the fixture the app's own parser reads.
 *
 * B-03's app criterion was recorded as coded rather than met for one stated reason: "the two halves have not been driven against each other
 * end to end". Each half was proved on its own and neither proof reaches the wire between them.
 *
 * On the server side {@see StorefrontMoneyAndSeoTest::test_the_configuration_an_app_reads_states_the_chosen_markets_decimals} asks
 * `StorefrontCurrency::apiMoney()` for its answer. That settles what the SERVICE says. It does not settle what the ROUTE sends: between the
 * two sit the controller's array merge, the serialisation, and the question of whether the instance answering has seen the header at all --
 * `StorefrontCurrency` is resolved out of the container, and that test has to call `app()->forgetInstance(StorefrontCurrency::class)` by hand
 * to get a fresh one. `serveAsHttpRequest` binds a Request and runs no kernel, no middleware, no controller and no response, so nothing in
 * this repository has ever read `storefront_money` out of a response body.
 *
 * On the app side `storefront_money_block_test.dart` and `storefront_money_test.dart` parse maps written by hand in Dart -- what the author
 * believed this server sends. Two sides, each tested against its own idea of the other, is the arrangement that lets a contract drift
 * silently: the app reads a block that never arrives and falls back to its built-in table of three currency codes, which is the exact drift
 * its own documentation says it exists to prevent, and every test on both sides stays green while it happens.
 *
 * So the fixture is the bridge. This test drives the real route and asserts the committed file equals the block the route sent, which keeps
 * the file honest to the server: change the block's shape and this goes red until the file is regenerated. The app holds the same bytes at
 * `test/fixtures/storefront_money_kw_config.json` and parses THEM, which keeps the app honest to the file. The chain is then unbroken, and
 * each repository still fails on its own.
 */
class TheConfigRouteSendsTheMoneyBlockTheAppReadsTest extends ApiAddressTestCase
{
    use BuildsApiConfigWorld;

    private const ROUTE = '/api/v1/config';
    private const BLOCK = 'storefront_money';

    private const MARKET = 'KW';
    private const CURRENCY = 'KWD';
    private const SYMBOL = 'KD';

    /** KWD is written with three places, and the platform's setting says two, so a three in the block came from the currency and nowhere else. */
    private const CURRENCY_DECIMALS = 3;
    private const PLATFORM_DECIMALS = 2;

    /** The file both repositories read. A relative path, because the failure message is read by somebody who has to find it in either one. */
    private const FIXTURE = 'tests/Fixtures/contracts/storefront-money-kw.json';

    /** Exactly what the app's parser looks for. A key the server adds and the app never reads is invisible to it, which is worth knowing about. */
    private const KEYS_THE_APP_READS = ['currency', 'decimals', 'symbol', 'symbol_position'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildApiConfigWorld();
        $this->switchAGatewayOn();
        $this->theThreeWaysToPayTheAnswerReports();

        DB::table('currencies')->updateOrInsert(
            ['code' => self::CURRENCY],
            ['name' => 'Kuwaiti Dinar', 'symbol' => self::SYMBOL, 'exchange_rate' => 0.307, 'status' => 1],
        );
        $this->settingSays('decimal_point_settings', (string) self::PLATFORM_DECIMALS);
        $this->settingSays('currency_symbol_position', 'right');

        $this->openTheKuwaitiMarket();

        // A storefront is never resolved for a console process -- a queue worker and an artisan command serve no market, and
        // `StorefrontCatalog::narrows()` asks that first. The app the customer uses reaches this route over HTTP, so a run that left this true
        // would measure the console's answer and report that the block is missing, which is what it did before this line was here.
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
    }

    public function test_the_route_sends_the_block_for_the_market_the_app_named(): void
    {
        $block = $this->moneyBlockOf(self::MARKET);

        $this->assertNotNull($block, 'the answer the app starts from carries the money of the market it asked for');
        $this->assertSame(self::CURRENCY, $block['currency'] ?? null);
        $this->assertSame(self::CURRENCY_DECIMALS, $block['decimals'] ?? null, 'the decimals of the currency, not the platform\'s setting');
        $this->assertSame(self::SYMBOL, $block['symbol'] ?? null);
        $this->assertSame('right', $block['symbol_position'] ?? null);
    }

    /**
     * The route resolves a market from the header alone, and the instance that answers is taken out of the container while the request is
     * being served. A singleton built before the header was read would answer for the default market and this is the case that would say so.
     */
    public function test_the_block_names_the_market_of_this_request_and_not_the_one_before_it(): void
    {
        $this->assertSame(self::CURRENCY, $this->moneyBlockOf(self::MARKET)['currency'] ?? null);
        $this->assertNull($this->moneyBlockOf('SA'), 'the default market adds nothing to the answer');
        $this->assertSame(self::CURRENCY, $this->moneyBlockOf(self::MARKET)['currency'] ?? null, 'and the market after it is read afresh');
    }

    public function test_the_default_market_is_answered_exactly_as_it_is_answered_today(): void
    {
        $answer = $this->configAnswerFor('SA');

        $this->assertArrayNotHasKey(self::BLOCK, $answer, 'the Saudi answer gains no key');
        $this->assertSame(self::PLATFORM_DECIMALS, (int) ($answer['decimal_point_settings'] ?? -1), 'and keeps the platform\'s own decimals');
    }

    public function test_a_market_whose_money_is_switched_off_sends_no_block(): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);

        $this->assertNull($this->moneyBlockOf(self::MARKET), 'the block is absent entirely while the currency switch is shut');
    }

    /** The side of the mark is the shop's setting, and the block carries what the shop says rather than the right-hand default. */
    public function test_the_block_carries_the_side_the_shop_chose(): void
    {
        $this->settingSays('currency_symbol_position', 'left');

        $this->assertSame('left', $this->moneyBlockOf(self::MARKET)['symbol_position'] ?? null);
    }

    public function test_the_block_holds_the_keys_the_app_reads_and_no_others(): void
    {
        $keys = array_keys($this->moneyBlockOf(self::MARKET));
        sort($keys);

        $this->assertSame(
            self::KEYS_THE_APP_READS,
            $keys,
            'a key here that the app does not read is invisible to it, and a key the app reads that is not here is always null to it',
        );
    }

    /**
     * The committed file is the one the app parses, so it has to be the block this route really sends. Nothing regenerates it from the server
     * automatically: a test that rewrites its own expectation proves nothing.
     */
    public function test_the_committed_fixture_is_the_block_this_route_sends(): void
    {
        $path = base_path(self::FIXTURE);

        $this->assertFileExists($path, self::FIXTURE . ' is the contract the customer app parses');

        $committed = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($committed, self::FIXTURE . ' is not readable as JSON');
        $this->assertEqualsCanonicalizing(
            array_keys($this->moneyBlockOf(self::MARKET)),
            array_keys($committed[self::BLOCK] ?? []),
            self::FIXTURE . ' names different fields from the route. Regenerate it, and update the copy in the customer app.',
        );
        $this->assertEquals(
            $this->moneyBlockOf(self::MARKET),
            $committed[self::BLOCK] ?? null,
            self::FIXTURE . ' no longer matches what this route sends. Regenerate it, and update the copy in the customer app.',
        );

        // The side the app falls back to when the block names none is a field of the answer and not of the block, so the fixture carries it
        // too: an app that read the block alone would have nothing to fall back TO, and the Dart case for that fallback needs it present.
        $this->assertSame(
            $this->configAnswerFor(self::MARKET)['currency_symbol_position'] ?? null,
            $committed['currency_symbol_position'] ?? null,
            self::FIXTURE . ' states a different global symbol position from the answer.',
        );
    }

    /** @return array<string, mixed>|null the money block of one market's config answer, or null when that answer carries none */
    private function moneyBlockOf(string $market): ?array
    {
        return $this->configAnswerFor($market)[self::BLOCK] ?? null;
    }

    /** @return array<string, mixed> */
    private function configAnswerFor(string $market): array
    {
        $response = $this->withHeader('X-Storefront', $market)->getJson(self::ROUTE);

        $response->assertOk();

        return (array) $response->json();
    }

    private function settingSays(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        clearWebConfigCacheKeys();
    }

    private function openTheKuwaitiMarket(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.' . self::MARKET . '.active' => true,
        ]);

        clearWebConfigCacheKeys();
    }
}
