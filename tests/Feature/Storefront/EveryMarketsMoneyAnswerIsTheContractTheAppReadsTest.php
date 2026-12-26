<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsApiConfigWorld;

/**
 * What GET /api/v1/config says of money, market by market, taken off the real route and committed as the files the customer app's own tests parse
 * ({@see TheConfigRouteSendsTheMoneyBlockTheAppReadsTest} holds the Kuwaiti one and says why there is a file).
 *
 * A market that trades in its own currency answers `storefront_money`. The default one keeps the platform's money, where a customer may read prices in any currency of the
 * list, so it answers `currency_decimals`, the decimals of each currency by its code, and only while `gcc.storefronts.currency.app_writes_decimals` is on (B-03, J-109).
 */
class EveryMarketsMoneyAnswerIsTheContractTheAppReadsTest extends ApiAddressTestCase
{
    use BuildsApiConfigWorld;

    private const ROUTE = '/api/v1/config';

    private const SWITCH = 'gcc.storefronts.currency.app_writes_decimals';

    private const FIXTURES = 'tests/Fixtures/contracts/storefront-money-';

    /** The parts of the answer the app writes a price from. */
    private const WHAT_THE_APP_READS = ['currency_symbol_position', 'decimal_point_settings', 'storefront_money', 'currency_decimals'];

    private const CURRENCIES = [
        'SAR' => 'SR', 'AED' => 'AED', 'KWD' => 'KD', 'QAR' => 'QR', 'BHD' => 'BD', 'OMR' => 'RO',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildApiConfigWorld();
        $this->switchAGatewayOn();
        $this->theThreeWaysToPayTheAnswerReports();

        foreach (self::CURRENCIES as $code => $symbol) {
            DB::table('currencies')->updateOrInsert(['code' => $code], ['name' => $code, 'symbol' => $symbol, 'exchange_rate' => 1, 'status' => 1]);
        }
        foreach (['decimal_point_settings' => '2', 'currency_symbol_position' => 'right'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => true]);
        foreach (['AE', 'KW', 'QA', 'BH', 'OM'] as $market) {
            config(["gcc.storefronts.countries.{$market}.active" => true]);
        }
        clearWebConfigCacheKeys();

        // A console process serves no storefront, and the app asks over HTTP.
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
    }

    /** @return array<string, array{string, string, int}> */
    public static function marketsWithMoneyOfTheirOwn(): array
    {
        return ['the Emirates' => ['AE', 'AED', 2], 'Qatar' => ['QA', 'QAR', 2], 'Bahrain' => ['BH', 'BHD', 3], 'Oman' => ['OM', 'OMR', 3]];
    }

    #[DataProvider('marketsWithMoneyOfTheirOwn')]
    public function test_a_market_answers_its_own_currency_with_the_decimals_of_that_currency(string $market, string $currency, int $decimals): void
    {
        config([self::SWITCH => true]);
        $answer = $this->answerFor($market);

        $this->assertSame(
            ['currency' => $currency, 'symbol' => self::CURRENCIES[$currency], 'decimals' => $decimals, 'symbol_position' => 'right'],
            $answer['storefront_money'] ?? null,
        );
        $this->assertArrayNotHasKey('currency_decimals', $answer, 'one market has one currency, and it is told once');
        $this->assertIsTheCommittedAnswer(market: $market, answer: $answer);
    }

    public function test_the_default_market_answers_the_decimals_of_every_currency_it_can_show(): void
    {
        config([self::SWITCH => true]);
        DB::table('currencies')->insert(['name' => 'Yen', 'code' => 'JPY', 'symbol' => 'Y', 'exchange_rate' => 1, 'status' => 0]);
        $answer = $this->answerFor('SA');

        $this->assertEquals(['SAR' => 2, 'AED' => 2, 'KWD' => 3, 'QAR' => 2, 'BHD' => 3, 'OMR' => 3], $answer['currency_decimals'] ?? null);
        $this->assertArrayNotHasKey('storefront_money', $answer);
        $this->assertIsTheCommittedAnswer(market: 'SA', answer: $answer);
    }

    /** @return array<string, array{bool, bool}> storefronts on or off, their own currency on or off */
    public static function platforms(): array
    {
        return ['storefronts off' => [false, false], 'storefronts on' => [true, false], 'storefronts with their own currencies' => [true, true]];
    }

    /** The answer is compared as text, so a key moved, renamed or added is a difference. */
    #[DataProvider('platforms')]
    public function test_the_default_market_names_its_decimals_and_changes_nothing_else_an_older_app_reads(bool $storefronts, bool $currencies): void
    {
        config(['gcc.storefronts.enabled' => $storefronts, 'gcc.storefronts.currency.enabled' => $currencies]);
        $this->assertTrue((require config_path('gcc.php'))['storefronts']['currency']['app_writes_decimals'], 'the switch ships on');

        config([self::SWITCH => false]);
        $before = $this->textFor('SA');
        config([self::SWITCH => true]);
        $after = $this->textFor('SA');

        $this->assertStringNotContainsString('currency_decimals', $before);
        $this->assertSame(1, preg_match('/,"currency_decimals":\{[^}]*\}/', $after, $added));
        $this->assertSame($before, str_replace($added[0], '', $after), 'the switch changed something besides the field it adds');
    }

    /** A market whose own currency is switched off shows the platform's money, as the default one does, so its app is told the same. */
    public function test_a_market_that_shows_the_platforms_money_is_told_the_decimals_too(): void
    {
        config([self::SWITCH => true, 'gcc.storefronts.currency.enabled' => false]);

        $this->assertSame($this->answerFor('SA')['currency_decimals'] ?? null, $this->answerFor('KW')['currency_decimals'] ?? 'nothing');
    }

    /** @param array<string, mixed> $answer */
    private function assertIsTheCommittedAnswer(string $market, array $answer): void
    {
        $file = self::FIXTURES . strtolower($market) . '.json';

        $this->assertEquals(
            array_intersect_key($answer, array_flip(self::WHAT_THE_APP_READS)),
            json_decode((string) file_get_contents(base_path($file)), associative: true),
            "{$file} is not what the route sends. Write it anew from the answer, and copy it to the customer app.",
        );
    }

    /** @return array<string, mixed> */
    private function answerFor(string $market): array
    {
        return (array) json_decode($this->textFor($market), associative: true, flags: JSON_THROW_ON_ERROR);
    }

    private function textFor(string $market): string
    {
        return (string) $this->withHeader('X-Storefront', $market)->getJson(self::ROUTE)->assertOk()->getContent();
    }
}
