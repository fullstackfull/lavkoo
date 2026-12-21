<?php

namespace Tests\Feature\Money;

use App\Utils\BackEndHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\TestCase;
use Throwable;

/**
 * What the two halves of this platform's currency conversion do when the store has no usable rate, and why they answer differently.
 *
 * `BackEndHelper` holds one conversion in both directions. Under the multi-currency model each half works the factor out from two rows of
 * `currencies` -- the currency the operator chose, and the `USD` row every stored figure is denominated in -- and before this round
 * NEITHER half asked whether those rows were there. Driven on four worlds, both halves were a 500 in all four:
 *
 *   | the store                                  | currency_to_usd(100)                            | usd_to_currency(100)                            |
 *   |--------------------------------------------|-------------------------------------------------|-------------------------------------------------|
 *   | no `system_default_currency` row           | ErrorException: property "value" on null          | ErrorException: property "exchange_rate" on null |
 *   | the setting names a currency with no row    | ErrorException: array offset on null              | ErrorException: property "exchange_rate" on null |
 *   | no `USD` row                                | ErrorException: property "exchange_rate" on null | ErrorException: property "exchange_rate" on null |
 *   | the `USD` row holds a rate of 0             | DivisionByZeroError                               | DivisionByZeroError                              |
 *
 * **THE TWO HALVES ARE NOT GIVEN THE SAME ANSWER, AND THAT IS THE POINT OF THIS FILE.**
 *
 * `usd_to_currency()` is a DISPLAY. It is reached from two places in the whole application, both of them documents -- the admin earning
 * report and the refund summary -- so nothing it answers is stored. It is guarded, and the guards are not invented here:
 * `currencyConverter()`, the sibling every storefront price passes through, has read a missing USD rate as 1 and a zero rate as the
 * identity all along (`app/Utils/currency.php:62`) -- but NOT the default currency's rate, which it took as a bare property on a `find()`
 * until this round, so a store whose `system_default_currency` named a currency with no row was a 500 on every storefront price. That
 * read, and the two copies of it in `usdAmountInDefaultCurrency()` and `defaultCurrencyRate()`, now take the same display shape. A report that prints an unconverted figure is wrong; a report that is a 500 prints nothing.
 *
 * `currency_to_usd()` WRITES MONEY. Its eight callers put the answer straight into a column -- the two shipping-method costs of each
 * seller API version, a courier's collected cash, and a shop's minimum order and free-delivery thresholds -- and not one has a refusal to
 * take. The identity fallback there would store a figure `default_rate` times wrong in silence: 375 riyals typed, 375 base units stored,
 * where 100 was meant. That reading is already written out as the thing to avoid, by
 * {@see \App\Services\WithdrawRequestService::getWithdrawAmountInWalletCurrency()} -- "converting at a 1:1 USD rate because the store has
 * no usable USD row, or at a rate of zero, would move real money at a rate the store does not hold" -- and pinned by
 * {@see \Tests\Feature\Wallet\WithdrawBoundaryCharacterizationTest}. So it still fails, on purpose, and the cases below record that it
 * fails rather than leaving the next reader to find it a third time. Giving those eight callers a refusal of their own is the work this
 * wants; it is a batch with its own wording, not a guard.
 *
 * ONE DIVERGENCE DID CLOSE. `currency_to_usd()` was the one copy of five reading `system_default_currency` from the row rather than
 * through `getWebConfig()`. That exact difference -- "the guard through Convert::usd (the default currency as the settings cache has it)
 * and the debit through BackEndHelper::currency_to_usd (the default currency read straight from the row)" -- is what
 * `WithdrawRequestService` exists to remove, after a withdrawal passed a guard at one rate and was debited at another. The two now read it
 * the same way, which invents no rate and removes the drift.
 */
class TheCurrencyConversionHelperAnswersBeforeItDividesTest extends TestCase
{
    use BuildsFulfillmentSchema;

    /** The rate the store sells at: 3.75 riyals to the base unit. */
    private const THE_SHOPS_RATE = '3.75';

    private const THE_BASE_CURRENCY = 1;

    private const THE_SHOPS_CURRENCY = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCoreSchema();
        DB::table('business_settings')->insert(['type' => 'currency_model', 'value' => 'multi_currency']);
        Cache::flush();
    }

    /**
     * Each store whose rate cannot be worked out, by what is missing from it.
     *
     * @return array<string, array{0: string|null, 1: string|null}> the USD rate (null for no row), the setting's value (null for no row)
     */
    public static function theStoresWithNoUsableRate(): array
    {
        return [
            'no default currency setting at all' => ['1', null],
            'the setting names a currency that is not there' => ['1', '999'],
            'no USD row' => [null, (string) self::THE_SHOPS_CURRENCY],
            'the USD row holds a rate of 0' => ['0', (string) self::THE_SHOPS_CURRENCY],
        ];
    }

    /**
     * The store MySQL 8 found and SQLite did not: a USD row that is THERE and holds a rate of zero.
     *
     * `exchangeRate()` coalesces a row that is NOT THERE to 1 and leaves a row holding 0 as 0, and all three helpers then divided by
     * it -- `currencyConverter()` at the quotient its own guard reads afterwards, `usdAmountInDefaultCurrency()` and
     * `defaultCurrencyRate()` in their return expressions. Run 50701401548's `Fulfillment + security tests, MySQL 8` raised
     * `DivisionByZeroError` on the first of the three while every SQLite job stayed green, and the reason is a trap this repository
     * already records (`App\Services\Money\TheStoresExchangeRate`): **`const USD = 'usd'` is lowercase**
     * (`app/Utils/constant.php:38`), and the row every installation holds is coded `USD`. MySQL's default collation is
     * case-insensitive, so `where('code', 'usd')` finds it and reads the zero; SQLite compares case-sensitively, finds nothing, and
     * falls back to 1. So the data-provided case above is **vacuous on SQLite** -- which is exactly how this reached CI.
     *
     * This case therefore seeds the code the helper actually asks for, so the zero is read on EVERY engine, and asserts that before
     * asserting the three answers. Without that first assertion the case proves nothing wherever the lookup misses.
     */
    public function test_a_usd_row_that_is_there_and_holds_a_rate_of_zero_is_answered_rather_than_divided_by(): void
    {
        $this->aStoreWhose(usdRate: '1', setting: (string) self::THE_SHOPS_CURRENCY);
        DB::table('currencies')->where('id', self::THE_BASE_CURRENCY)->update(['code' => USD, 'exchange_rate' => 0]);
        Cache::flush();
        session()->forget(['default', 'usd']);

        self::assertSame(0.0, floatval(exchangeRate(USD)), 'the rate the helpers read is not zero, so the case below proves nothing');

        self::assertSame(100.0, floatval(currencyConverter(100)), 'a price is shown unconverted where no rate can be worked out, not as a 500');
        session()->forget(['default', 'usd']);
        self::assertSame(100.0, floatval(usdAmountInDefaultCurrency(100)), 'a stored amount is shown as itself where no rate can be worked out');
        session()->forget(['default', 'usd']);
        self::assertSame(1.0, defaultCurrencyRate(), 'the rate reads as 1, which is this function s own answer where there is nothing to convert');
    }

    /** A document prints a figure rather than nothing, in every store whose rate cannot be worked out. */
    #[DataProvider('theStoresWithNoUsableRate')]
    public function test_a_document_still_prints_a_figure_where_the_rate_cannot_be_worked_out(?string $usdRate, ?string $setting): void
    {
        $this->aStoreWhose(usdRate: $usdRate, setting: $setting);

        $printed = BackEndHelper::usd_to_currency(100);

        self::assertIsFloat($printed, 'the document printed no figure at all');
        self::assertGreaterThan(0.0, $printed, 'a hundred base units printed as nothing');
    }

    /**
     * The money half still refuses to answer in those same stores, which is the recorded decision and not a gap.
     *
     * Asserted as "it raises" rather than by message, because WHICH exception it raises is the shape of the unguarded read and not the
     * behaviour: what is pinned is that this half does not invent a rate where the display half may.
     */
    #[DataProvider('theStoresWithNoUsableRate')]
    public function test_the_money_half_does_not_invent_a_rate_in_those_same_stores(?string $usdRate, ?string $setting): void
    {
        $this->aStoreWhose(usdRate: $usdRate, setting: $setting);

        $raised = null;

        try {
            BackEndHelper::currency_to_usd(100);
        } catch (Throwable $e) {
            $raised = $e;
        }

        self::assertInstanceOf(
            Throwable::class,
            $raised,
            'currency_to_usd answered where the store has no usable rate. Its eight callers write the answer into a money column with no '
            . 'refusal to take, so an answer here is a figure default_rate times wrong, stored in silence. Give those callers a refusal '
            . 'before this starts answering.',
        );
    }

    /**
     * The three display helpers of `app/Utils/currency.php` answer in those same stores, as `usd_to_currency()` does.
     *
     * They are the storefront's own conversions -- every price a customer sees passes through `currencyConverter()` -- and each read the
     * default currency's rate as a bare property on a `find()` until this round, so the SECOND store below (a setting naming a currency
     * with no row) was an `ErrorException` and then a division by a rate of zero, on a page rather than in a money column. The session
     * keys are cleared first because two of the three cache the rate under `default`, and a value left by a previous case would hide the
     * read this is about.
     */
    #[DataProvider('theStoresWithNoUsableRate')]
    public function test_the_storefronts_own_conversions_answer_in_those_same_stores(?string $usdRate, ?string $setting): void
    {
        $this->aStoreWhose(usdRate: $usdRate, setting: $setting);
        session()->forget(['default', 'usd']);

        self::assertIsNumeric(currencyConverter(100), 'a storefront price was not converted at all');

        session()->forget(['default', 'usd']);
        self::assertIsNumeric(usdAmountInDefaultCurrency(100), 'a stored amount could not be shown in the money in force');

        session()->forget(['default', 'usd']);
        self::assertIsNumeric(defaultCurrencyRate(), 'the default currency rate could not be read');
    }

    /** The baseline: with both rows in place the two halves are exact inverses, which is what makes the stores above the exception. */
    public function test_with_both_rows_in_place_the_two_halves_are_inverses(): void
    {
        $this->aStoreWhose(usdRate: '1', setting: (string) self::THE_SHOPS_CURRENCY);

        self::assertSame(375.0, BackEndHelper::usd_to_currency(100), 'a hundred base units is 375 riyals');

        session()->forget(['default', 'usd']);
        self::assertEqualsWithDelta(
            100.0,
            BackEndHelper::currency_to_usd(375),
            0.000001,
            'and 375 riyals is a hundred base units again',
        );
    }

    /** Under one currency neither half converts anything, which is the behaviour every store that has not opted in relies on. */
    public function test_under_a_single_currency_neither_half_converts(): void
    {
        DB::table('business_settings')->where('type', 'currency_model')->update(['value' => 'single_currency']);
        Cache::flush();

        self::assertSame(100.0, BackEndHelper::usd_to_currency(100));
        self::assertSame(100.0, BackEndHelper::currency_to_usd(100));
    }

    /**
     * The one reading of `system_default_currency` this file now takes, so the divergence `WithdrawRequestService` removed cannot return.
     *
     * A source check rather than a driven one: what it guards is that no copy reads the row directly again, and a direct read answers the
     * same value as the accessor whenever both are reachable, so no behaviour can show the difference.
     */
    public function test_no_copy_of_this_conversion_reads_the_default_currency_off_the_row(): void
    {
        $found = [];

        foreach (['app/Utils/BackEndHelper.php', 'app/Utils/Convert.php', 'app/Utils/currency.php'] as $file) {
            foreach (explode("\n", (string) file_get_contents(base_path($file))) as $index => $line) {
                if (preg_match("/BusinessSetting::[^;]*'system_default_currency'/", $line) === 1) {
                    $found[] = $file . ':' . ($index + 1) . ' ' . trim($line);
                }
            }
        }

        self::assertSame([], $found, "A currency conversion reads system_default_currency off the business_settings row while its siblings read it through getWebConfig(). That is the divergence WithdrawRequestService was built to remove, after a withdrawal passed its guard at one rate and was debited at another:\n" . implode("\n", $found));
    }

    private function aStoreWhose(?string $usdRate, ?string $setting): void
    {
        if ($usdRate !== null) {
            DB::table('currencies')->insert([
                'id' => self::THE_BASE_CURRENCY, 'name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$',
                'exchange_rate' => $usdRate, 'status' => 1,
            ]);
        }

        DB::table('currencies')->insert([
            'id' => self::THE_SHOPS_CURRENCY, 'name' => 'Saudi Riyal', 'code' => 'SAR', 'symbol' => 'SAR',
            'exchange_rate' => self::THE_SHOPS_RATE, 'status' => 1,
        ]);

        if ($setting !== null) {
            DB::table('business_settings')->insert(['type' => 'system_default_currency', 'value' => $setting]);
        }

        session()->forget(['default', 'usd']);
        Cache::flush();
    }
}
