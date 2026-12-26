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
 * A market is not ready to sell in a currency the platform would write with fewer decimals than it is counted in.
 *
 * Owner-register decision §3.18 made that the answer to a dinar shown with two decimals: the field read 50.50 for a stored 50.505, the list beside it
 * 50.51, and the next save lost the fils. Decision 1 of 2026-12-26 (F-045) removed the cause: every surface writes a currency by its definition, whatever
 * number is typed under `decimal_point_settings`. So the dinar is ready at any number, and the gate is left with the one currency whose decimals the
 * platform cannot know: one that no market, no register and no standard defines, which is still written with the number an operator typed.
 */
class AMarketIsNotOpenedWhileThePlatformHidesItsThirdDecimalTest extends TestCase
{
    /** A market whose currency ISO 4217 gives three decimals. */
    private const THREE_DECIMAL_MARKET = 'KW';

    private const THREE_DECIMAL_CURRENCY = 'KWD';

    /** A currency nothing defines: the number the platform was given is all there is. */
    private const UNDEFINED_CURRENCY = 'LVK';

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
            ['id' => 3, 'name' => 'A Currency Of Its Own', 'code' => self::UNDEFINED_CURRENCY, 'symbol' => 'LVK', 'exchange_rate' => 1, 'status' => 1],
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

    #[DataProvider('everyDecimalSettingWorthAsking')]
    public function test_a_market_of_a_defined_currency_is_ready_whatever_number_the_platform_was_given(int $decimals): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: $decimals);

        self::assertTrue(app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::THREE_DECIMAL_CURRENCY));
        self::assertSame('ready', $this->reportRowFor(self::THREE_DECIMAL_MARKET)['status']);
    }

    public function test_a_market_of_a_currency_nothing_defines_is_not_ready_while_the_platform_writes_it_too_short(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: 1);

        self::assertFalse(app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::UNDEFINED_CURRENCY));
        self::assertContains(
            StorefrontPreflight::CURRENCY,
            app(StorefrontPreflight::class)->unmet(country: self::THREE_DECIMAL_MARKET, currencyCode: self::UNDEFINED_CURRENCY),
            'and the preflight reports it under the prerequisite that already asks the currency question, not a tenth one',
        );

        $this->platformShows(decimals: 2);

        self::assertTrue(app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::UNDEFINED_CURRENCY));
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
        $this->platformShows(decimals: 1);
        config(['gcc.storefronts.sale_gate.needs_the_decimals_its_currency_uses' => false]);

        self::assertTrue(
            app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::UNDEFINED_CURRENCY),
            'the reversal the decision promises is one setting, and nothing else has to move with it',
        );
    }

    /** It ships off, as the four prerequisites beside it do. */
    public function test_the_gate_ships_off_like_the_four_prerequisites_beside_it(): void
    {
        self::assertFalse((bool) config('gcc.storefronts.sale_gate.needs_the_decimals_its_currency_uses'));

        $this->marketsTradeInTheirOwnCurrency();
        $this->platformShows(decimals: 1);

        self::assertTrue(app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::UNDEFINED_CURRENCY));
    }

    // ---- the gate reads the PLATFORM, which is the whole of its teeth ----------------------------------------------------------------

    /** `decimal_point_settings` is a setting a market overrides, so inside a Kuwaiti request it answers the dinar's: the gate reads the platform's own row. */
    public function test_the_gate_reads_the_number_the_platform_was_given_and_not_what_a_market_answers(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->theGateIsOn();
        $this->platformShows(decimals: 1);

        $fromInside = $this->inStorefront(self::THREE_DECIMAL_MARKET, static fn (): array => [
            'in force' => app(StorefrontCurrency::class)->decimalsInForce(),
            'ready' => app(StorefrontCurrency::class)->isReady(country: self::THREE_DECIMAL_MARKET, currencyCode: self::UNDEFINED_CURRENCY),
        ]);

        self::assertSame(['in force' => 3, 'ready' => false], $fromInside);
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
        config(['gcc.storefronts.countries.' . self::THREE_DECIMAL_MARKET . '.currency' => self::UNDEFINED_CURRENCY]);
        $this->platformShows(decimals: 1);

        $row = $this->reportRowFor(self::THREE_DECIMAL_MARKET);

        self::assertStringContainsString('decimal_point_settings to 2', $row['status'], 'a refusal an operator cannot act on is a dead end');
        self::assertStringContainsString('LVK needs 2', $row['status']);
    }

    /**
     * THE REPORT AND THE GATE ASK THE SAME SWITCH, which the first version of this change did not do -- and twenty-one readiness-command
     * cases went red on the contradiction, because `gcc:storefront:currency` exits 1 on any row that is not "ready" and the report was
     * printing the fourth refusal for markets the gate was calling ready. With the gate off the row must read "ready", at any setting.
     */
    public function test_with_the_gate_off_the_report_does_not_refuse_the_market_either(): void
    {
        $this->marketsTradeInTheirOwnCurrency();
        $this->platformShows(decimals: 1);
        config(['gcc.storefronts.countries.' . self::THREE_DECIMAL_MARKET . '.currency' => self::UNDEFINED_CURRENCY]);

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
