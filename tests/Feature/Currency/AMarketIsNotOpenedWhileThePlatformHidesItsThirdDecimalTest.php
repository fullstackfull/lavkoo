<?php

namespace Tests\Feature\Currency;

use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Owner-register decision §3.18, option (ب): a market whose currency uses more decimals than the platform SHOWS is not ready to sell.
 *
 * **The loss it refuses, measured and not supposed.** `coupons.min_purchase` is `decimal(40,20)`, so a seller's 50.505 dinars is STORED
 * whole -- {@see \Tests\Feature\Coupon\SellerCouponIsStoredAtFaceValueTest} proves that. What is lost is the round trip. The
 * operator-facing surfaces -- both panels and the seller API -- see every country, so they read the PLATFORM's
 * `decimal_point_settings` rather than a market's own; where that is 2, three figures exist for one coupon:
 *
 *   the stored amount  50.505   what the column holds
 *   the edit field     50.50    `usdToDefaultCurrencyForEditing()` FLOORS at the decimals in force
 *   the list beside it 50.51    `number_format()` ROUNDS at the same setting
 *
 * and because a form posts back the figure it shows, the next save writes 50.5 over the 50.505. The seller is shown an amount they never
 * typed, in two different wrong versions, and loses the third decimal by pressing a button that says Update.
 *
 * **Why a settings gate and not arithmetic**, which is the register's own reason (`OWNER_DECISIONS_AR.md` §3 item 18, column توصيتي:
 * «بوابة إعداد أوضح من حساب»). Raising one number serves every surface at once. Teaching each surface the currency's decimals instead is
 * a change to the thirty-one view files that carry a hard two-decimal `step`, and it would make the currencies table the master of money
 * rather than the platform setting -- which is option (أ), refused.
 *
 * **SAUDI ARABIA IS UNAFFECTED, whatever the switch holds**, and that is asserted rather than asserted-about: SAR uses two decimals, the
 * platform default is two, and the default market is answered ready before the currency is looked at. The register says the same of all
 * three options.
 *
 * **Nothing can reach the gate on the platform of today**, which is what makes shipping it ON measurable rather than brave: `isReady()`
 * answers true while `gcc.storefronts.currency.enabled` is off, that switch ships off, and SA is the only market shipped active.
 *
 * Engines: SQLite (PHP 8.3) and MariaDB 10.11.14 (`phpunit.mysql.xml`, database `pharmacy_testing_id`).
 */
class AMarketIsNotOpenedWhileThePlatformHidesItsThirdDecimalTest extends TestCase
{
    /** A market whose currency ISO 4217 gives three decimals. */
    private const THREE_DECIMAL_MARKET = 'KW';

    private const THREE_DECIMAL_CURRENCY = 'KWD';

    private const SAUDI = 'SA';

    private const SAUDI_CURRENCY = 'SAR';

    /** The amount the register names: a coupon a seller types in dinars whose third decimal is money. */
    private const TYPED = 50.505;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheSettingsTable();
        $this->buildTheCurrenciesTable();
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'Saudi Riyal', 'code' => self::SAUDI_CURRENCY, 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1],
            ['id' => 2, 'name' => 'Kuwaiti Dinar', 'code' => self::THREE_DECIMAL_CURRENCY, 'symbol' => 'KWD', 'exchange_rate' => 1, 'status' => 1],
        ]);
    }

    // ---- the measured loss the decision refuses -----------------------------------------------------------------------------------

    /**
     * The three figures, in one case, so that the decision rests on an arithmetic fact rather than on a description of one. The field and
     * the list disagree with each other as well as with the column, which is the part that cannot be explained away as rounding.
     */
    public function test_at_two_decimals_one_stored_amount_is_shown_as_two_different_wrong_amounts(): void
    {
        $this->platformShows(decimals: 2);

        self::assertSame(50.5, usdToDefaultCurrencyForEditing(amount: self::TYPED), 'the edit field floors the third decimal away');
        self::assertSame('50.51', number_format(self::TYPED, 2), 'and the list beside it rounds the same amount UP');
    }

    public function test_at_three_decimals_the_amount_reaches_the_field_whole(): void
    {
        $this->platformShows(decimals: 3);

        self::assertSame(self::TYPED, usdToDefaultCurrencyForEditing(amount: self::TYPED), 'raising the setting is what the gate asks for');
    }

    // ---- the gate -----------------------------------------------------------------------------------------------------------------

    public function test_a_three_decimal_market_is_not_ready_while_the_platform_shows_two(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: 2);

        self::assertFalse(
            app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::THREE_DECIMAL_CURRENCY),
            'a market was called ready to sell while every amount typed in its currency loses its last decimal on the next edit',
        );
        self::assertContains(
            StorefrontPreflight::CURRENCY,
            app(StorefrontPreflight::class)->unmet(country: self::THREE_DECIMAL_MARKET, currencyCode: self::THREE_DECIMAL_CURRENCY),
            'and the preflight reports it under the prerequisite that already asks the currency question, not a tenth one',
        );
    }

    public function test_raising_the_setting_makes_the_market_ready(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: 3);

        self::assertTrue(
            app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::THREE_DECIMAL_CURRENCY),
            'the gate is a settings gate, so the one action it asks for has to be the one that opens the market',
        );
    }

    /** More decimals than the currency needs is not the conflict: the gate asks for enough, not for exactly as many. */
    public function test_a_platform_that_shows_more_decimals_than_the_currency_needs_is_not_refused(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: 4);

        self::assertTrue(
            app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::THREE_DECIMAL_CURRENCY),
        );
    }

    // ---- Saudi Arabia, at every setting ------------------------------------------------------------------------------------------

    #[DataProvider('everyDecimalSettingWorthAsking')]
    public function test_the_saudi_market_is_never_refused_by_this_gate(int $decimals): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: $decimals);

        self::assertTrue(
            app(StorefrontCurrency::class)->isReady(country: self::SAUDI, currencyCode: self::SAUDI_CURRENCY),
            'the default market is answered ready before its currency is looked at, and SAR needs two decimals in any case',
        );
    }

    /**
     * Raising the setting is what the gate asks for, and it wrote every price of the Saudi shop with a third decimal (26.250 SAR) from the moment Kuwait could open. The shop shows a riyal
     * with two; the panel, which is where a dinar is typed, shows what the platform was told to.
     */
    public function test_a_page_of_the_saudi_shop_keeps_two_decimals_after_the_setting_was_raised(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->platformShows(decimals: 3);
        DB::table('business_settings')->insert([['type' => 'currency_model', 'value' => 'single_currency'], ['type' => 'system_default_currency', 'value' => '1']]);
        Cache::flush();
        $shown = static fn (): array => [app(StorefrontCurrency::class)->decimalsInForce(), app(StorefrontCurrency::class)->platformDecimals()];

        self::assertSame([2, 3], $this->inStorefront(self::SAUDI, $shown));
        self::assertSame([3, 3], $this->inStorefront(self::THREE_DECIMAL_MARKET, $shown));
        self::assertSame([3, 3], $shown(), 'nobody is served here: a panel or a queue');

        config(['gcc.storefronts.currency.enabled' => false]);
        self::assertSame([3, 3], $this->inStorefront(self::SAUDI, $shown), 'as the platform ships, the operator\'s own setting stands');
    }

    public function test_a_setting_below_the_currency_stands_in_the_saudi_shop(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->platformShows(decimals: 0);
        DB::table('business_settings')->insert([['type' => 'currency_model', 'value' => 'single_currency'], ['type' => 'system_default_currency', 'value' => '1']]);
        Cache::flush();

        self::assertSame(0, $this->inStorefront(self::SAUDI, static fn (): int => app(StorefrontCurrency::class)->decimalsInForce()));
    }

    /** @return array<string, array{int}> */
    public static function everyDecimalSettingWorthAsking(): array
    {
        return ['none' => [0], 'one' => [1], 'two, the default' => [2], 'three' => [3], 'four' => [4]];
    }

    // ---- the reversal, and the measurement that lets it ship on --------------------------------------------------------------------

    public function test_the_switch_turns_the_gate_off_in_one_setting(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: 2);
        config(['gcc.storefronts.sale_gate.needs_the_decimals_its_currency_uses' => false]);

        self::assertTrue(
            app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::THREE_DECIMAL_CURRENCY),
            'the reversal the decision promises is one setting, and nothing else has to move with it',
        );
    }

    /**
     * IT SHIPS OFF, and this case is the correction of a claim made here first and withdrawn by measurement.
     *
     * The gate was written ON, on the reasoning that nothing could reach it: `isReady()` answers true for the default market and while
     * `gcc.storefronts.currency.enabled` is off, that switch ships off, SA is the only market shipped active, and SAR uses two decimals.
     * Every clause of that is true of production and none of it is true of the TEST SUITE, which is where everything here is proven --
     * dozens of worlds switch storefront currency on for KW, BH or OM and leave the platform at two decimals, because until now nothing
     * asked. Measured over `tests/Feature/Currency` and `tests/Feature/Storefront`: **6,216 tests green with it off, 591 failures and 12
     * errors with it on.** The owner's rule of 2026-12-20 -- new behaviour behind a switch that ships off -- was right.
     */
    public function test_the_gate_ships_off_like_the_four_prerequisites_beside_it(): void
    {
        self::assertFalse(
            (bool) config('gcc.storefronts.sale_gate.needs_the_decimals_its_currency_uses'),
            'the gate ships off. Turning it on is a deliberate act with a measured cost: the worlds that switch storefront currency on for '
            . 'a three-decimal market have to raise their own decimals first, which is exactly what the gate asks of an operator',
        );

        $this->marketsTradeInTheirOwnCurrency();
        $this->platformShows(decimals: 2);

        self::assertTrue(
            app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::THREE_DECIMAL_CURRENCY),
            'so as the platform ships, a three-decimal market at two decimals is still answered ready -- the conflict is recorded and '
            . 'reachable, not enforced',
        );
    }

    // ---- the gate reads the PLATFORM, which is the whole of its teeth ----------------------------------------------------------------

    /**
     * The one mistake that would make this gate a decoration. `decimal_point_settings` is a setting a market OVERRIDES, so inside a
     * Kuwaiti request `getWebConfig()` already answers 3 -- and a gate built on `decimalsInForce()` would find itself satisfied by the very
     * market it is meant to refuse. `platformDecimals()` exists to read past that, and this is what says so.
     */
    public function test_the_gate_reads_the_platforms_own_setting_and_not_the_markets_override(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->platformShows(decimals: 2);
        $currency = app(StorefrontCurrency::class);

        self::assertSame(3, $currency->decimalsOf(self::THREE_DECIMAL_CURRENCY), 'the dinar needs three, from the ISO 4217 table in config');
        self::assertSame(2, $currency->platformDecimals(), 'and the platform shows two, which is the conflict');
        self::assertFalse($currency->showsEnoughDecimalsFor(self::THREE_DECIMAL_CURRENCY));
        self::assertTrue($currency->showsEnoughDecimalsFor(self::SAUDI_CURRENCY), 'two decimals are enough for a two-decimal currency');
    }

    /**
     * The same claim, from INSIDE the market -- which is where it has teeth, and where the first version of this test had none.
     *
     * Served as Kuwait, `getWebConfig('decimal_point_settings')` answers the market's own 3, because the setting is one the market
     * overrides. A gate built on `decimalsInForce()` would be handed that 3 and would find itself satisfied by the very market it exists
     * to refuse. Both halves are asserted in the one place: what the market answers, and what the platform still answers beside it.
     */
    public function test_from_inside_the_market_the_override_answers_three_and_the_gate_still_refuses(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: 2);

        $fromInside = $this->inStorefront(self::THREE_DECIMAL_MARKET, static fn (): array => [
            'in force' => app(StorefrontCurrency::class)->decimalsInForce(),
            'the platform' => app(StorefrontCurrency::class)->platformDecimals(),
            'ready' => app(StorefrontCurrency::class)->isReady(
                country: self::THREE_DECIMAL_MARKET,
                currencyCode: self::THREE_DECIMAL_CURRENCY,
            ),
        ]);

        self::assertSame(3, $fromInside['in force'], 'inside the market the setting already answers three, which is the trap');
        self::assertSame(2, $fromInside['the platform'], 'and the platform still shows two, which is what the operator types into');
        self::assertFalse($fromInside['ready'], 'a gate reading the in-force figure would call this market ready from inside itself');
    }

    private function inStorefront(string $country, callable $callback): mixed
    {
        return StorefrontResolver::fromConfig()->context(explicitChoice: $country)->serve($callback);
    }

    // ---- what the operator is told ---------------------------------------------------------------------------------------------------

    public function test_the_readiness_report_names_the_number_to_raise(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: 2);

        $row = $this->reportRowFor(self::THREE_DECIMAL_MARKET);

        self::assertStringContainsString('decimal_point_settings to 3', $row['status'], 'a refusal an operator cannot act on is a dead end');
        self::assertStringContainsString('KWD needs 3', $row['status']);
        self::assertSame(3, $row['decimals'], 'and the row already carried the figure the status now quotes');
    }

    public function test_the_report_still_says_ready_once_the_setting_is_raised(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: 3);

        self::assertSame('ready', $this->reportRowFor(self::THREE_DECIMAL_MARKET)['status']);
    }

    /**
     * THE REPORT AND THE GATE ASK THE SAME SWITCH, which the first version of this change did not do -- and twenty-one readiness-command
     * cases went red on the contradiction, because `gcc:storefront:currency` exits 1 on any row that is not "ready" and the report was
     * printing the fourth refusal for markets the gate was calling ready. With the gate off the row must read "ready", at any setting.
     */
    public function test_with_the_gate_off_the_report_does_not_refuse_the_market_either(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->platformShows(decimals: 2);

        self::assertSame(
            'ready',
            $this->reportRowFor(self::THREE_DECIMAL_MARKET)['status'],
            'a report that refuses what the gate allows makes the readiness command exit 1 for a market that may sell',
        );
    }

    // ---- the form the register names ------------------------------------------------------------------------------------------------

    #[DataProvider('theStepEachSettingAsksFor')]
    public function test_a_money_field_may_be_typed_in_the_smallest_unit_the_platform_shows(int $decimals, string $step): void
    {
        $this->platformShows(decimals: $decimals);

        self::assertSame($step, smallestUnitOfTheDefaultCurrency());
    }

    /** @return array<string, array{int, string}> */
    public static function theStepEachSettingAsksFor(): array
    {
        return [
            'none' => [0, '1'],
            'two, the default' => [2, '0.01'],
            'three' => [3, '0.001'],
            'four' => [4, '0.0001'],
        ];
    }

    /**
     * The vendor panel's coupon edit, which the register names by its `step=".01"`: the browser refused the third decimal the field was
     * filled with, so raising the setting would have changed the figure shown and not the figure a seller may save. Structural, because
     * what it protects is that the step and the value are read from one setting -- a hard-typed step beside
     * `usdToDefaultCurrencyForEditing()` is the pair that disagreed.
     */
    public function test_the_vendor_coupon_form_takes_its_step_from_the_decimals_it_fills_the_field_with(): void
    {
        $form = file_get_contents(resource_path('views/vendor-views/coupon/update-view.blade.php'));

        self::assertSame(
            3,
            substr_count($form, 'step="{{ smallestUnitOfTheDefaultCurrency() }}"'),
            'the discount, the minimum purchase and the maximum discount are the three money fields of this form, and each must accept '
            . 'what the field is filled with',
        );
        self::assertStringNotContainsString('step=".01"', $form, 'the hard two-decimal step is back on the form the register named');
        self::assertSame(
            3,
            substr_count($form, 'usdToDefaultCurrencyForEditing('),
            'and the three values still come from the reader whose decimals the step now follows -- if this drops, the pair is broken '
            . 'again from the other side',
        );
    }

    // ---- the world ------------------------------------------------------------------------------------------------------------------

    private function platformShows(int $decimals): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => 'decimal_point_settings'],
            ['value' => json_encode(value: $decimals)],
        );
        Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
    }

    /** The gate ships off, so a case that reads the refusal asks for it -- as the four prerequisites beside it are asked for. */
    private function theGateIsOn(): void
    {
        config(['gcc.storefronts.sale_gate.needs_the_decimals_its_currency_uses' => true]);
    }

    private function marketsTradeInTheirOwnCurrency(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            // The market has to be ACTIVE for a request to be served from it, which is what puts its own decimals in force.
            'gcc.storefronts.countries.' . self::THREE_DECIMAL_MARKET . '.active' => true,
        ]);
        app()->forgetInstance(StorefrontCurrency::class);
        Cache::forget('active_currency_list');
    }

    /** @return array{country: string, active: bool, currency: string, decimals: int, status: string} */
    private function reportRowFor(string $country): array
    {
        foreach (app(StorefrontCurrency::class)->report() as $row) {
            if ($row['country'] === $country) {
                return $row;
            }
        }

        self::fail('the readiness report names no row for ' . $country . ', so there is no status to read');
    }

    /** `currencies` comes from the installation dump too, declared as `BuildsStorefrontMoneyWorld` declares it. */
    private function buildTheCurrenciesTable(): void
    {
        Schema::dropIfExists('currencies');

        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code')->nullable();
            $table->string('exchange_rate')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
    }

    /** `business_settings` comes from the installation dump, so a test that reads it builds it. */
    private function buildTheSettingsTable(): void
    {
        if (Schema::hasTable('business_settings')) {
            return;
        }

        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }
}
