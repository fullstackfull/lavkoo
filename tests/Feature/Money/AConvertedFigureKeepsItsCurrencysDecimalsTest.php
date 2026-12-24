<?php

namespace Tests\Feature\Money;

use App\Services\Loyalty\WhatAPointIsWorth;
use App\Services\Money\HowManyDecimalsAConversionKeeps;
use App\Utils\Convert;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * How many decimals `Convert::default()` keeps of a figure it converts into the platform's default currency, under each reading of
 * `gcc.storefronts.currency.how_many_decimals_a_conversion_keeps` (`axis-d:146`).
 *
 * It ships as `two_as_today`, and the first half of this file holds that promise: the figures are the ones the platform has always
 * answered, in both currency models, the dinar's lost third decimal among them. They are asserted as they are and not as they ought to
 * be, because the other reading moves money. What a loyalty point credits is multiplied by `Convert::default(1)`, and what a point is
 * worth is financial decision 1: decided as option A in docs/gcc/DECISIONS.md, and shipped off. These decimals are part of that
 * question, so they ship off as well.
 *
 * The second half is `the_currencys_own`: the Kuwaiti dinar, the Bahraini dinar and the Omani rial keep the three decimals ISO 4217 gives
 * them, the riyal does not move, and nothing is cut below two.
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
            // A string, because production declares the rate as one.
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
    }

    /** Dropped, so that no later test of the same process is answered by a currency table it never built. */
    protected function tearDown(): void
    {
        Schema::dropIfExists('currencies');
        Schema::dropIfExists('business_settings');

        parent::tearDown();
    }

    /** @return array<string, array{code: string, rate: string, figure: float}> what 10.01 dollars convert to today */
    public static function figuresAsTheyShip(): array
    {
        return [
            'the riyal' => ['code' => 'SAR', 'rate' => '3.75', 'figure' => 37.54],
            'the dollar' => ['code' => 'USD', 'rate' => '1', 'figure' => 10.01],
            'the Kuwaiti dinar, 3.07307' => ['code' => 'KWD', 'rate' => '0.307', 'figure' => 3.07],
            'the Bahraini dinar, 3.76376' => ['code' => 'BHD', 'rate' => '0.376', 'figure' => 3.76],
            'the Omani rial, 3.848845' => ['code' => 'OMR', 'rate' => '0.3845', 'figure' => 3.85],
        ];
    }

    #[DataProvider('figuresAsTheyShip')]
    public function test_as_it_ships_a_converted_figure_keeps_two_decimals_whatever_the_currency(string $code, string $rate, float $figure): void
    {
        $this->platform(code: $code, rate: $rate, model: 'multi_currency');

        self::assertSame(HowManyDecimalsAConversionKeeps::TWO_AS_TODAY, config(HowManyDecimalsAConversionKeeps::SETTING));
        self::assertSame($figure, Convert::default(10.01));
    }

    public function test_as_it_ships_the_single_currency_model_keeps_two_decimals_of_a_dinar_too(): void
    {
        $this->platform(code: 'KWD', rate: '0.307', model: 'single_currency');

        self::assertSame(12.35, Convert::default(12.345), 'This model converts nothing, and it has always rounded what it was handed.');
    }

    /**
     * CI run 51016242698 failed on this world: a first version read the default currency's row in both models, and the single-currency
     * one, which converts nothing, may have no `currencies` table to read.
     */
    public function test_as_it_ships_a_single_currency_store_answers_where_there_is_no_currencies_table(): void
    {
        DB::table('business_settings')->insert(['type' => 'currency_model', 'value' => 'single_currency']);
        Schema::dropIfExists('currencies');

        self::assertSame(12.35, Convert::default(12.345));
        self::assertFalse(Schema::hasTable('currencies'), 'The case means nothing if something built the table on the way.');
    }

    /** @return array<string, array{mixed}> */
    public static function valuesThatReadAsTheDefault(): array
    {
        return [
            'the default itself' => [HowManyDecimalsAConversionKeeps::TWO_AS_TODAY],
            'no value' => [null],
            'an empty one' => [''],
            'a boolean somebody took it for' => [true],
            'a number of decimals' => ['3'],
            'a typo' => ['the_currency_own'],
            'the right words in the wrong case' => ['THE_CURRENCYS_OWN'],
        ];
    }

    /** A typo must not move money, and the default must need no table: neither reading of the world below could be answered. */
    #[DataProvider('valuesThatReadAsTheDefault')]
    public function test_the_default_and_any_value_it_does_not_know_answer_two_and_ask_the_database_nothing(mixed $value): void
    {
        $this->platform(code: 'KWD', rate: '0.307', model: 'multi_currency');
        config([HowManyDecimalsAConversionKeeps::SETTING => $value]);

        self::assertSame(HowManyDecimalsAConversionKeeps::TWO_AS_TODAY, HowManyDecimalsAConversionKeeps::reading());
        self::assertSame(3.07, Convert::default(10.01));

        Schema::dropIfExists('currencies');
        Schema::dropIfExists('business_settings');
        DB::enableQueryLog();

        self::assertSame(2, HowManyDecimalsAConversionKeeps::forTheDefaultCurrency());
        self::assertSame([], DB::getQueryLog(), 'Two decimals is the answer for every store, so there is nothing to look up.');
    }

    /** @return array<string, array{code: string, rate: string, figure: float}> what 10.01 dollars convert to once it is on */
    public static function figuresOnceItIsOn(): array
    {
        return [
            'the riyal does not move' => ['code' => 'SAR', 'rate' => '3.75', 'figure' => 37.54],
            'nor does the dollar' => ['code' => 'USD', 'rate' => '1', 'figure' => 10.01],
            'the Kuwaiti dinar, 3.07307' => ['code' => 'KWD', 'rate' => '0.307', 'figure' => 3.073],
            'the Bahraini dinar, 3.76376' => ['code' => 'BHD', 'rate' => '0.376', 'figure' => 3.764],
            'the Omani rial, 3.848845' => ['code' => 'OMR', 'rate' => '0.3845', 'figure' => 3.849],
        ];
    }

    #[DataProvider('figuresOnceItIsOn')]
    public function test_turned_on_a_converted_figure_keeps_the_default_currencys_own_decimals(string $code, string $rate, float $figure): void
    {
        $this->platform(code: $code, rate: $rate, model: 'multi_currency');
        $this->turnItOn();

        self::assertSame($figure, Convert::default(10.01));
    }

    public function test_turned_on_the_single_currency_model_keeps_the_dinars_third_decimal_too(): void
    {
        $this->platform(code: 'KWD', rate: '0.307', model: 'single_currency');
        $this->turnItOn();

        self::assertSame(12.345, Convert::default(12.345));
        self::assertSame(0.001, Convert::default(0.001), 'The dinar\'s smallest coin survives.');
    }

    /** @return array<string, array{currency: array<string, string|null>, decimals: array<string, int>}> */
    public static function currenciesOfFewerThanThreeDecimals(): array
    {
        return [
            'the riyal, which is named nowhere and has two' => ['currency' => ['code' => 'SAR'], 'decimals' => ['KWD' => 3]],
            'a currency configured with none' => ['currency' => ['code' => 'SAR'], 'decimals' => ['SAR' => 0]],
            'a currency row that names no code' => ['currency' => ['code' => null], 'decimals' => ['KWD' => 3]],
            'a default currency that has no row' => ['currency' => [], 'decimals' => ['KWD' => 3]],
        ];
    }

    /** The floor: turning it on can only ever add a decimal, so no store's figure gets coarser than it is today. */
    #[DataProvider('currenciesOfFewerThanThreeDecimals')]
    public function test_turned_on_nothing_is_cut_below_two_decimals(array $currency, array $decimals): void
    {
        config(['gcc.storefronts.currency.decimals' => $decimals]);
        if ($currency !== []) {
            DB::table('currencies')->insert(['id' => 1, 'exchange_rate' => '1'] + $currency);
        }
        DB::table('business_settings')->insert([
            ['type' => 'system_default_currency', 'value' => '1'],
            ['type' => 'currency_model', 'value' => 'single_currency'],
        ]);
        $this->turnItOn();

        self::assertSame(2, HowManyDecimalsAConversionKeeps::forTheDefaultCurrency());
        self::assertSame(12.35, Convert::default(12.345));
    }

    public function test_turned_on_the_default_currency_decides_and_not_the_one_a_visitor_picked(): void
    {
        $this->platform(code: 'SAR', rate: '3.75', model: 'multi_currency');
        DB::table('currencies')->insert(['id' => 3, 'name' => 'Kuwaiti Dinar', 'symbol' => 'KD', 'code' => 'KWD', 'exchange_rate' => '0.307']);
        session(['currency_code' => 'KWD', 'currency_symbol' => 'KD', 'currency_exchange_rate' => '0.307']);
        $this->turnItOn();

        self::assertSame(37.54, Convert::default(10.01), 'The figure is converted INTO the default currency, so that currency\'s decimals are the ones it needs.');
    }

    /** Why it is a setting: the apps' path credits points / rate * Convert::default(1), so the decimals are part of what a point is worth. */
    public function test_a_points_credit_moves_only_when_the_setting_is_on(): void
    {
        $this->platform(code: 'KWD', rate: '0.307', model: 'multi_currency');
        DB::table('business_settings')->insert(['type' => 'loyalty_point_exchange_rate', 'value' => '100']);

        self::assertSame(0.31, WhatAPointIsWorth::creditFor(points: 100, path: WhatAPointIsWorth::API), 'A dollar\'s worth of points, as it ships.');

        $this->turnItOn();

        self::assertSame(0.307, WhatAPointIsWorth::creditFor(points: 100, path: WhatAPointIsWorth::API), 'And with the setting on.');
    }

    public function test_a_points_credit_on_a_riyal_store_does_not_move_with_the_setting(): void
    {
        $this->platform(code: 'SAR', rate: '3.75', model: 'multi_currency');
        DB::table('business_settings')->insert(['type' => 'loyalty_point_exchange_rate', 'value' => '100']);
        $asItShips = WhatAPointIsWorth::creditFor(points: 100, path: WhatAPointIsWorth::API);

        $this->turnItOn();

        self::assertSame(3.75, $asItShips);
        self::assertSame($asItShips, WhatAPointIsWorth::creditFor(points: 100, path: WhatAPointIsWorth::API));
    }

    private function turnItOn(): void
    {
        config([HowManyDecimalsAConversionKeeps::SETTING => HowManyDecimalsAConversionKeeps::THE_CURRENCYS_OWN]);
    }

    /** A platform whose default currency is `$code` at `$rate` to the dollar. */
    private function platform(string $code, string $rate, string $model): void
    {
        DB::table('currencies')->insert(['id' => 1, 'name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => $rate]);
        if ($code !== 'USD') {
            DB::table('currencies')->insert(['id' => 2, 'name' => 'US Dollar', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => '1']);
        }
        DB::table('business_settings')->insert([
            ['type' => 'system_default_currency', 'value' => '1'],
            ['type' => 'currency_model', 'value' => $model],
        ]);
    }
}
