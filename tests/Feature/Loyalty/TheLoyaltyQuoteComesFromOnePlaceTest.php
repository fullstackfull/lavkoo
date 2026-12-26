<?php

namespace Tests\Feature\Loyalty;

use App\Http\Controllers\Web\UserLoyaltyController;
use App\Models\User;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Loyalty\WhatAPointIsWorth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\Loyalty\PointConversions;
use Tests\Support\Refund\RefundTables;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * The figure the loyalty screen quotes as a customer types, and where it comes from.
 *
 * `Web\UserLoyaltyController::getLoyaltyCurrencyAmount()` is the quote beside the conversion box. Beside it,
 * `getLoyaltyExchangeCurrency()` is the conversion itself: a form request, a balance check, a minimum, and
 * `PointsToWalletConversion`. The quote had none of those and its own inline copy of `loyaltyPointToLocalCurrency()`'s
 * MULTI-CURRENCY branch -- the session rate over the points rate -- applied whatever the currency model is.
 *
 * Measured, with SAR the default currency at 3.75 to the dollar and 100 points to the unit:
 *
 *   store            what the screen quoted     what the platform's own display helper says     what the wallet receives
 *   multi_currency   4 SAR                      4 SAR                                           1.00 stored unit
 *   single_currency  4 SAR                      1 SAR                                           0.267 stored units = 1 SAR
 *
 * So on a single-currency store the screen promised 3.75 times what the wallet was credited -- the same factor
 * `WhatAPointIsWorth` already records between the apps and the website, this time between a promise and a payment. Which
 * formula is right is the owner's (`docs/gcc/OPEN-FINANCIAL-DECISIONS.md` section 1), so the quote now asks
 * `WhatAPointIsWorth::quoteInTheCurrencyInForce()`, which under the default rule answers exactly what that screen has always
 * shown. The first test holds that: no figure a customer reads moves in this commit.
 *
 * Two 500s went with it, and neither is an owner's question. The box is a free-text field on a GET route with no validator, so
 * `float * 'abc'` was `TypeError: Unsupported operand types: float * string`. And every formula in this family divides by
 * `loyalty_point_exchange_rate`, whose admin field is `nullable|numeric|min:1` -- clearing it stores the empty string, and
 * `float / ''` is the same TypeError on the quote, on the website conversion and on the API conversion alike.
 */
final class TheLoyaltyQuoteComesFromOnePlaceTest extends TestCase
{
    use RestoresLanguageFiles;

    private const CUSTOMER_ID = 1;

    private const POINTS = 100;

    private const SAR_PER_USD = 3.75;

    /** What the screen has always quoted for 100 points, on either currency model. */
    private const QUOTE_TODAY = '3.75SAR';

    /** What the platform's own display helper says the same points are worth on a single-currency store. */
    private const HELPER_SAYS_SINGLE_CURRENCY = '1.00SAR';

    private const NOTHING = '0.00SAR';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        WalletTables::create();
        LoyaltyTables::create();
        RefundTables::create();
        WalletTables::setSetting('wallet_status', '1');
        WalletTables::setSetting('loyalty_point_minimum_point', '10');
        WalletTables::setSetting('system_default_currency', '2');
        WalletTables::setSetting('loyalty_point_exchange_rate', '100');
        LoyaltyTables::enableLoyaltyPoints();
        RefundTables::seedCurrency(id: 1, code: 'USD', exchangeRate: 1.0);
        RefundTables::seedCurrency(id: 2, code: 'SAR', exchangeRate: self::SAR_PER_USD);
        WalletTables::seedCustomer(self::CUSTOMER_ID, 0.0);
        DB::table('users')->where('id', self::CUSTOMER_ID)->update(['loyalty_point' => 1000]);
        session(['currency_code' => 'SAR', 'currency_exchange_rate' => self::SAR_PER_USD]);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function currencyModels(): array
    {
        return ['a store with many currencies' => ['multi_currency'], 'a store with one' => ['single_currency']];
    }

    /** @return array<string, array{mixed}> */
    public static function figuresThatAreNotPoints(): array
    {
        return [
            'a word' => ['abc'],
            'a word after digits' => ['12abc'],
            'a date' => ['2026-12-12'],
            'nothing at all' => [''],
            'no field' => [null],
            'a negative' => [-100],
            'a negative as text' => ['-100'],
        ];
    }

    /** The commit moves no figure a customer reads: the default rule answers what the inline formula answered. */
    #[DataProvider('currencyModels')]
    public function test_the_figure_the_screen_quotes_is_the_one_it_has_always_quoted(string $currencyModel): void
    {
        WalletTables::setSetting('currency_model', $currencyModel);

        $this->assertSame(self::QUOTE_TODAY, $this->quoteFor(self::POINTS));
    }

    /**
     * The finding, pinned rather than corrected: on a single-currency store the screen's figure and the platform's own display
     * helper disagree by the default currency's dollar rate, and it is the helper that matches the wallet.
     */
    public function test_on_a_single_currency_store_the_quote_and_the_platforms_own_helper_disagree(): void
    {
        WalletTables::setSetting('currency_model', 'single_currency');

        $this->assertSame(self::QUOTE_TODAY, $this->quoteFor(self::POINTS), 'what the customer is promised');
        $this->assertSame(self::HELPER_SAYS_SINGLE_CURRENCY, (string) loyaltyPointToLocalCurrency(amount: (float) self::POINTS, type: 'web'), 'what the helper says');
        $this->assertEqualsWithDelta(1.0 / self::SAR_PER_USD, WhatAPointIsWorth::creditFor((float) self::POINTS, WhatAPointIsWorth::WEB), 0.0005, 'what the wallet receives, in stored units');
    }

    /** On a store with many currencies the two already agree, which is why the divergence was never seen. */
    public function test_on_a_store_with_many_currencies_the_quote_and_the_helper_agree(): void
    {
        WalletTables::setSetting('currency_model', 'multi_currency');

        $this->assertSame(self::QUOTE_TODAY, $this->quoteFor(self::POINTS));
        $this->assertSame(self::QUOTE_TODAY, (string) loyaltyPointToLocalCurrency(amount: (float) self::POINTS, type: 'web'));
    }

    #[DataProvider('figuresThatAreNotPoints')]
    public function test_something_that_is_not_a_number_of_points_is_worth_nothing_rather_than_a_500(mixed $posted): void
    {
        WalletTables::setSetting('currency_model', 'multi_currency');

        $this->assertSame(self::NOTHING, $this->quoteFor($posted));
    }

    /** A shop that has not said what a point is worth: a quote of nothing, and a credit of nothing, on every path. */
    public function test_a_rate_the_admin_has_cleared_is_not_a_divisor(): void
    {
        WalletTables::setSetting('currency_model', 'multi_currency');
        WalletTables::setSetting('loyalty_point_exchange_rate', '');

        $this->assertNull(WhatAPointIsWorth::pointsPerUnit());
        $this->assertSame(self::NOTHING, $this->quoteFor(self::POINTS));
        $this->assertSame(0.0, WhatAPointIsWorth::creditFor((float) self::POINTS, WhatAPointIsWorth::WEB));
        $this->assertSame(0.0, WhatAPointIsWorth::creditFor((float) self::POINTS, WhatAPointIsWorth::API));
        $this->assertSame(self::NOTHING, (string) loyaltyPointToLocalCurrency(amount: (float) self::POINTS, type: 'web'));
    }

    /** @return array<string, array{string, bool}> */
    public static function ratesThatAreNotARate(): array
    {
        return [
            'cleared' => ['', false],
            'a word' => ['abc', false],
            'zero' => ['0', false],
            'negative' => ['-100', false],
            'a real rate' => ['100', true],
            'a fractional rate' => ['2.5', true],
        ];
    }

    #[DataProvider('ratesThatAreNotARate')]
    public function test_the_rate_is_read_in_one_place_and_judged_there(string $stored, bool $usable): void
    {
        WalletTables::setSetting('loyalty_point_exchange_rate', $stored);

        $this->assertSame($usable, WhatAPointIsWorth::pointsPerUnit() !== null, "stored rate {$stored}");
    }

    /**
     * The property the switch buys: the moment the owner names a rule, the promise and the payment are the same figure in the
     * same currency. These four pairs are what each option shows for 100 points, and what the website's conversion then stores.
     *
     * In a store of many currencies the two used to part by the rate: the quote took the credit from before the writer had divided it,
     * and showing it multiplied it again, so a dollar was quoted at 14 riyals and a riyal at 4.
     *
     * @return array<string, array{string, string, string, float}>
     */
    public static function namedRules(): array
    {
        $aRiyal = 1.0 / self::SAR_PER_USD;

        return [
            'the apps formula, many currencies' => [WhatAPointIsWorth::ONE_DOLLAR_PER_RATE, 'multi_currency', '3.75SAR', 1.0],
            'the apps formula, one currency' => [WhatAPointIsWorth::ONE_DOLLAR_PER_RATE, 'single_currency', '1.00SAR', 1.0],
            'the websites formula, many currencies' => [WhatAPointIsWorth::ONE_UNIT_IN_FORCE_PER_RATE, 'multi_currency', '1.00SAR', $aRiyal],
            'the websites formula, one currency' => [WhatAPointIsWorth::ONE_UNIT_IN_FORCE_PER_RATE, 'single_currency', '0.27SAR', $aRiyal],
        ];
    }

    #[DataProvider('namedRules')]
    public function test_under_a_named_rule_the_quote_is_what_the_conversion_then_stores(
        string $rule,
        string $currencyModel,
        string $quoted,
        float $stored,
    ): void {
        foreach ([HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED, HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED] as $reading) {
            WalletTables::setSetting('currency_model', $currencyModel);
            config(['gcc.loyalty.point_value' => $rule, HowAStoredFigureReachesTheWallet::SETTING => $reading]);

            $this->assertSame($quoted, $this->quoteFor(self::POINTS), $reading);

            PointConversions::onTheWebsite(customerId: self::CUSTOMER_ID, points: self::POINTS);
            $credited = (float) DB::table('wallet_transactions')->orderByDesc('id')->value('credit');

            $this->assertEqualsWithDelta($stored, $credited, 0.000000001, "{$reading}: what the wallet received");
            $this->assertSame($quoted, (string) webCurrencyConverter($credited), "{$reading}: the quote IS the credit, in the currency in force");
        }
    }

    /**
     * The legend printed beside the box, `{rate} point = {money}`, which is the only amount the page itself shows: under a named rule it
     * is what converting those points then pays, and under the rule that ships it is the figure the page has always printed -- the display
     * helper's, which on a store of one currency is not the quote's.
     *
     * @return array<string, array{string, string, string, bool}>
     */
    public static function legends(): array
    {
        return [
            'what ships, many currencies' => [WhatAPointIsWorth::AS_EACH_PATH_DOES_TODAY, 'multi_currency', '3.75SAR', false],
            'what ships, one currency' => [WhatAPointIsWorth::AS_EACH_PATH_DOES_TODAY, 'single_currency', '1.00SAR', false],
            'the apps formula, many currencies' => [WhatAPointIsWorth::ONE_DOLLAR_PER_RATE, 'multi_currency', '3.75SAR', true],
            'the apps formula, one currency' => [WhatAPointIsWorth::ONE_DOLLAR_PER_RATE, 'single_currency', '1.00SAR', true],
            'the websites formula, many currencies' => [WhatAPointIsWorth::ONE_UNIT_IN_FORCE_PER_RATE, 'multi_currency', '1.00SAR', true],
            'the websites formula, one currency' => [WhatAPointIsWorth::ONE_UNIT_IN_FORCE_PER_RATE, 'single_currency', '0.27SAR', true],
        ];
    }

    #[DataProvider('legends')]
    public function test_the_legend_the_page_prints_is_what_the_conversion_pays_under_a_named_rule(
        string $rule,
        string $currencyModel,
        string $printed,
        bool $isWhatIsPaid,
    ): void {
        WalletTables::setSetting('decimal_point_settings', '2');
        WalletTables::setSetting('currency_model', $currencyModel);
        config(['gcc.loyalty.point_value' => $rule]);

        $this->assertStringContainsString(self::POINTS . ' ' . translate('point') . " = {$printed}", $this->thePage());

        if ($isWhatIsPaid) {
            PointConversions::onTheWebsite(customerId: self::CUSTOMER_ID, points: self::POINTS);
            $credited = (float) DB::table('wallet_transactions')->orderByDesc('id')->value('credit');

            $this->assertSame($printed, (string) webCurrencyConverter($credited), 'the legend IS the credit, in the currency in force');
        }
    }

    /** One place reads the setting, and the screen holds no formula of its own. */
    public function test_the_conversion_is_written_once(): void
    {
        $owner = file_get_contents(base_path('app/Services/Loyalty/WhatAPointIsWorth.php'));
        $screen = file_get_contents(base_path('app/Http/Controllers/Web/UserLoyaltyController.php'));
        $helper = file_get_contents(base_path('app/Utils/currency.php'));

        $this->assertSame(1, substr_count($owner, "getWebConfig(name: 'loyalty_point_exchange_rate')"), 'the owner reads the setting once, in pointsPerUnit');
        $this->assertSame(0, substr_count($helper, "getWebConfig(name: 'loyalty_point_exchange_rate')"), 'the display helper asks the owner rather than reading it');
        $this->assertStringContainsString('WhatAPointIsWorth::quoteInTheCurrencyInForce', $screen);
        $this->assertStringNotContainsString("session('currency_exchange_rate') * 1", $screen, 'the screen no longer carries the formula');
        $this->assertSame(0, substr_count($screen, "getWebConfig(name: 'loyalty_point_exchange_rate')"), 'the page hands the view a number, not the raw setting');

        $legend = file_get_contents(resource_path('themes/default/web-views/users-profile/user-loyalty.blade.php'));
        $this->assertStringContainsString('@if($loyaltyPointExchangeRate)', $legend, 'the legend is filled only when there is a rate to put in it');
        $this->assertStringNotContainsString('loyaltyPointToLocalCurrency(', $legend, 'the view prints the figure it is handed and works none out');
    }

    /**
     * The same cleared rate reached the loyalty PAGE, and there it was a 500 no guard inside the helper could ever catch.
     *
     * The page's legend is `{rate} point = {money}`, and the controller handed the view the raw setting, which the view passed to
     * `loyaltyPointToLocalCurrency(float|null $amount)` -- so the stored empty string is a TypeError at the CALL BOUNDARY, before the
     * function body runs. That is what this test pins: the mechanism, and that the value the controller now hands over cannot reach it.
     *
     * The page itself is served too: with no rate to print it has no legend, and it is a page and not an error.
     */
    public function test_the_raw_setting_was_a_type_error_in_the_view_and_what_the_controller_hands_over_is_not(): void
    {
        WalletTables::setSetting('loyalty_point_exchange_rate', '');

        $this->assertNull(WhatAPointIsWorth::pointsPerUnit(), 'what the controller hands the view now');
        $this->assertStringNotContainsString(' ' . translate('point') . ' = ', $this->thePage(), 'a legend with nothing to put in it');

        try {
            loyaltyPointToLocalCurrency(amount: getWebConfig(name: 'loyalty_point_exchange_rate'), type: 'web');
            $this->fail('the raw setting used to reach the view, and this is what the view did with it');
        } catch (\TypeError $error) {
            $this->assertStringContainsString('must be of type ?float, string given', $error->getMessage());
        }
    }

    /** The loyalty page as its customer is served it, in one line: the real action and the real view, inside a layout that is only a shell. */
    private function thePage(): string
    {
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(resource_path('themes/default'));
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        auth('customer')->setUser(User::query()->findOrFail(self::CUSTOMER_ID));

        $page = app(UserLoyaltyController::class)->index(Request::create('/loyalty', 'GET'));

        return (string) preg_replace('/\s+/', ' ', $page->render());
    }

    private function quoteFor(mixed $posted): string
    {
        $parameters = $posted === null ? [] : ['amount' => $posted];
        $request = Request::create('/ajax-loyalty-currency-amount', 'GET', $parameters);
        $request->setUserResolver(fn () => User::query()->find(self::CUSTOMER_ID));

        return (string) json_decode(app(UserLoyaltyController::class)->getLoyaltyCurrencyAmount($request)->getContent());
    }
}
