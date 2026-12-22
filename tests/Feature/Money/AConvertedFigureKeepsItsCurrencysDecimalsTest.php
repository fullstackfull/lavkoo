<?php

namespace Tests\Feature\Money;

use App\Models\Currency;
use App\Services\Storefront\StorefrontCurrency;
use App\Utils\Convert;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A figure converted into the platform's default currency keeps that currency's decimals, never fewer than two.
 *
 * `axis-d:146`'s last clause, and the one function it names. `Convert::default()` ended in `round($value, 2)` in BOTH currency models,
 * and the figures it feeds are money a caller then writes -- the loyalty credit above all. On a riyal platform that round loses
 * nothing, because the riyal has two decimals; on a platform whose default currency is the Kuwaiti or Bahraini dinar or the Omani
 * rial, all three of which ISO 4217 gives THREE decimals, it was discarding the third -- a tenth of a fils on every unit converted.
 *
 * The owner's own rule is that each currency's minor unit and its decimals are respected, so this is the engineering half of that rule
 * applied to the one place that still cut a figure short. It is NOT the open question of what a loyalty point is WORTH
 * (`OPEN-FINANCIAL-DECISIONS.md` section 1), which stays the owner's: how many decimals a conversion keeps and what a point buys are
 * two questions, and only the first is arithmetic.
 *
 * Pinned here, with figures rather than words:
 *   1. **A riyal platform does not move**, in either currency model, including a figure with a third decimal in it.
 *   2. **A dinar platform keeps the third decimal** where it used to lose it.
 *   3. **The floor of two holds** for a currency the configuration names no decimals for, so an unconfigured market cannot quietly
 *      shorten a money figure.
 *   4. **The decimals come from the DEFAULT currency**, not from whatever currency a request happens to be browsing in.
 *   5. **A platform with no default currency row at all** answers the two decimals it always answered, rather than crashing.
 */
class AConvertedFigureKeepsItsCurrencysDecimalsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('currencies');
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 191)->nullable();
            $table->string('symbol', 191)->nullable();
            $table->string('code', 191)->nullable();
            $table->string('exchange_rate')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type', 191)->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        config(['gcc.storefronts.currency.decimals' => ['KWD' => 3, 'BHD' => 3, 'OMR' => 3]]);
    }

    /** A platform whose default currency is `$code` at `$rate`, in `$model`, with a dollar at 1 so the conversion is the rate itself. */
    private function platform(string $code, float $rate, string $model): void
    {
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => $rate, 'status' => 1],
            ['id' => 2, 'name' => 'US Dollar', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1],
        ]);
        DB::table('business_settings')->insert([
            ['type' => 'system_default_currency', 'value' => '1'],
            ['type' => 'currency_model', 'value' => $model],
        ]);
        Currency::query()->getConnection()->flushQueryLog();
    }

    public function test_a_riyal_platform_keeps_the_two_decimals_it_always_kept(): void
    {
        $this->platform(code: 'SAR', rate: 3.75, model: 'multi_currency');

        self::assertSame(375.0, (float) Convert::default(100));
        self::assertSame(
            round(100.004 * 3.75, 2),
            (float) Convert::default(100.004),
            'The riyal has two decimals, so max(2, 2) is 2 and the figure is what it was, to the byte.',
        );
    }

    public function test_a_riyal_platform_in_the_single_currency_model_does_not_move_either(): void
    {
        $this->platform(code: 'SAR', rate: 3.75, model: 'single_currency');

        self::assertSame(10.01, (float) Convert::default(10.0149));
    }

    public function test_a_dinar_platform_keeps_the_third_decimal_it_used_to_lose(): void
    {
        $this->platform(code: 'KWD', rate: 1.0, model: 'multi_currency');

        self::assertSame(12.345, (float) Convert::default(12.345), 'A tenth of a fils is money, and it used to be rounded away.');
        self::assertSame(0.001, (float) Convert::default(0.001), 'The smallest coin the dinar has must survive the conversion.');
    }

    public function test_the_dinar_platform_is_measured_against_what_two_decimals_would_have_answered(): void
    {
        $this->platform(code: 'KWD', rate: 1.0, model: 'multi_currency');

        self::assertSame(3, app(StorefrontCurrency::class)->decimalsOf(currencyCode: 'KWD'));
        self::assertNotSame(
            round(12.345, 2),
            (float) Convert::default(12.345),
            'If this ever matches again, the function has gone back to cutting the dinar to two decimals.',
        );
    }

    public function test_a_currency_the_configuration_names_no_decimals_for_keeps_the_floor_of_two(): void
    {
        $this->platform(code: 'AED', rate: 1.0, model: 'multi_currency');

        self::assertSame(12.35, (float) Convert::default(12.345), 'An unconfigured market keeps what the platform has always kept.');
    }

    public function test_a_configured_currency_with_fewer_decimals_than_two_is_still_given_two(): void
    {
        config(['gcc.storefronts.currency.decimals' => ['SAR' => 0]]);
        $this->platform(code: 'SAR', rate: 1.0, model: 'multi_currency');

        self::assertSame(12.35, (float) Convert::default(12.345), 'The floor is a floor: nothing shortens a figure below two decimals.');
    }

    public function test_the_decimals_come_from_the_default_currency_and_not_from_the_one_in_force(): void
    {
        $this->platform(code: 'SAR', rate: 1.0, model: 'multi_currency');
        config(['gcc.storefronts.currency.decimals' => ['KWD' => 3, 'SAR' => 2]]);

        self::assertSame(
            12.35,
            (float) Convert::default(12.345),
            'This function converts INTO the default currency, so the default currency decides, whatever a request is browsing in.',
        );
    }

    /**
     * THE REGRESSION CI RUN 51016242698 FOUND, pinned so it cannot come back. A first draft read the currency row at the TOP of
     * `default()`, outside the branch, and `WalletLedgerCharacterizationTest` answered on MariaDB 11.4.2 with
     * `Base table or view not found: pharmacy_testing.currencies` -- a world that builds no such table, and never needed one, because
     * the single-currency branch converts nothing. A local run had missed it: an earlier test in the same process had left the table
     * behind. The single-currency model must therefore answer WITHOUT the table existing at all, not merely without a row in it.
     */
    public function test_the_single_currency_model_answers_where_the_currencies_table_does_not_exist(): void
    {
        DB::table('business_settings')->insert([['type' => 'currency_model', 'value' => 'single_currency']]);
        Schema::dropIfExists('currencies');

        self::assertSame(12.35, (float) Convert::default(12.345), 'This model converts nothing, so it must need no currency table.');
        self::assertFalse(Schema::hasTable('currencies'), 'and it must not have created one on the way past.');
    }

    public function test_a_platform_with_no_default_currency_row_answers_the_two_it_always_answered(): void
    {
        DB::table('currencies')->insert([['id' => 2, 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1]]);
        DB::table('business_settings')->insert([
            ['type' => 'system_default_currency', 'value' => '99'],
            ['type' => 'currency_model', 'value' => 'single_currency'],
        ]);

        self::assertSame(12.35, (float) Convert::default(12.345));
    }
}
