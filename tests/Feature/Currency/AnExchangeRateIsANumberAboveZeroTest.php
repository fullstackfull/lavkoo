<?php

namespace Tests\Feature\Currency;

use App\Http\Controllers\Admin\Settings\CurrencyController;
use App\Http\Requests\Admin\CurrencyAddRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The figure every price on the storefront is multiplied by, asked for as a figure.
 *
 * `currencies.exchange_rate` is what `setCurrencySymbol()` and `usdToCurrency()` multiply by, and the session carries it for the whole of a
 * visit (`session('currency_exchange_rate')`). Two admin screens write it, and neither asked what it was:
 *
 *   add      `CurrencyAddRequest::rules()` -> `$result['exchange_rate'] = 'required'` in multi-currency mode, and nothing at all in
 *            single-currency mode: `required` says the field must BE there and nothing about what it may hold.
 *   update   `CurrencyController::update()` -> `if ($request['exchange_rate'] <= 0)`, which refuses zero and a negative figure and lets a
 *            word straight through: PHP 8 compares a non-numeric string with an integer by casting the INTEGER to a string, so
 *            `'abc' <= 0` is `'abc' <= '0'`, which is false because `'a'` sorts after `'0'`.
 *
 * So `abc` was a valid exchange rate on both screens, and the storefront then multiplied by it: `session('currency_exchange_rate') * 1` is
 * `TypeError: Unsupported operand types: string * int` in PHP 8 -- every price on every page of the market that currency serves.
 *
 * The update screen keeps its own guard and its own message, widened to what the guard was always trying to say: not a positive number.
 * `exchange_rate_cannot_be_zero` already covered a negative figure, which is not zero either, so no new wording is needed in seven
 * locales. The add screen's rule set says `numeric` and `gt:0` beside the `required` it already had.
 *
 * This pair is also why `docs/gcc/tools/which_posted_figures_no_rule_set_names.php` exists: the rule-set census cannot see either screen.
 * `update()` has no rule set at all, and the add screen's rule is an ASSIGNMENT (`$result['exchange_rate'] = ...`) rather than a pair in an
 * array literal, which is the only form that census reads. Two blind spots, one figure.
 */
class AnExchangeRateIsANumberAboveZeroTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        DB::table('currencies')->insert([
            'id' => 1, 'name' => 'Saudi Riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => '1', 'status' => 1,
        ]);
        DB::table('business_settings')->updateOrInsert(['type' => 'currency_model'], ['value' => 'multi_currency']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function ratesThatAreNotAPositiveNumber(): array
    {
        return [
            'a word'             => ['abc'],
            'a word with digits' => ['3abc'],
            'zero'               => ['0'],
            'a negative figure'  => ['-1.5'],
            'nothing at all'     => [''],
        ];
    }

    #[DataProvider('ratesThatAreNotAPositiveNumber')]
    public function test_the_update_screen_writes_no_rate_that_is_not_a_positive_number(string $rate): void
    {
        $this->updateTheCurrency(['id' => 1, 'name' => 'Saudi Riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => $rate]);

        $this->assertSame(
            '1',
            (string) DB::table('currencies')->where('id', 1)->value('exchange_rate'),
            "`{$rate}` was written as the figure every price on the storefront is multiplied by",
        );
    }

    public function test_the_update_screen_still_writes_a_rate_that_is_a_positive_number(): void
    {
        $this->updateTheCurrency(['id' => 1, 'name' => 'Saudi Riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => '3.75']);

        $this->assertEquals(3.75, DB::table('currencies')->where('id', 1)->value('exchange_rate'));
    }

    #[DataProvider('ratesThatAreNotAPositiveNumber')]
    public function test_the_add_screens_own_rules_refuse_a_rate_that_is_not_a_positive_number(string $rate): void
    {
        $refused = $this->whatTheAddScreenRefuses(['name' => 'Riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => $rate]);

        $this->assertContains('exchange_rate', $refused, "the add screen accepted `{$rate}` as an exchange rate");
    }

    public function test_the_add_screens_own_rules_accept_a_rate_that_is_a_positive_number(): void
    {
        $refused = $this->whatTheAddScreenRefuses(['name' => 'Riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => '3.75']);

        $this->assertNotContains('exchange_rate', $refused);
    }

    /** @param array<string, mixed> $input */
    private function updateTheCurrency(array $input): void
    {
        $request = Request::create('/admin/currency/update', 'POST', $input);
        $this->app->instance('request', $request);

        app(CurrencyController::class)->update($request);
    }

    /**
     * @param array<string, mixed> $input
     * @return list<string>
     */
    private function whatTheAddScreenRefuses(array $input): array
    {
        $request = CurrencyAddRequest::create('/admin/currency/add', 'POST', $input);
        $route = (new Route(methods: 'POST', uri: 'admin/currency/add', action: ['uses' => static fn (): null => null]))->bind($request);
        $request->setRouteResolver(static fn (): Route => $route);

        return Validator::make($request->all(), $request->rules(), $request->messages())->errors()->keys();
    }
}
