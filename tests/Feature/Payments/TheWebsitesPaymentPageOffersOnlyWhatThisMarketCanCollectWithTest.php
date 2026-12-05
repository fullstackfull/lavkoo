<?php

namespace Tests\Feature\Payments;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\MethodsThisMarketCanCollectWith;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\DrivesTheWebsitesPaymentPage;

/**
 * The WEBSITE's payment page offers only the methods this market can actually collect its money with (D:500's remaining half, D2-05).
 *
 * D:500 asks that "a gateway not confirmed for Kuwait is absent from the Kuwait storefront's method list (web and /api/v1/config) while
 * Saudi still lists it". The config answer was built in round 11 and its own evidence note said what was left in one clause: "the WEB
 * method list, which the criterion also names and which still reads the global list". It did: `WebController::resolvePaymentGateways`
 * applied the routing RULES and then handed the view whatever `payment_gateways()` returned, so on the page a customer actually chooses a
 * method on, a Kuwaiti customer was offered
 *
 *   - a gateway whose own currency list has no Kuwaiti dinar in it, and
 *   - a gateway whose merchant account nobody had confirmed live for Kuwait,
 *
 * and met the refusal AFTER choosing one. Both questions were already being asked at the START of a payment (`Payment::generate_link`
 * asks `GatewayCurrencyPolicy::assertAcceptable` and, since D2-05, `ConfirmedGatewayPolicy`), which is the worst place to ask them: a
 * refusal at the submit is a customer who picked a method, waited, and was sent back.
 *
 * The fix is not a second copy of the rule. `App\Services\Payments\MethodsThisMarketCanCollectWith` is the one service both lists ask --
 * the app's `storefront_payment_methods` and this page -- so the two cannot drift, which is the shape this programme has already paid for
 * twice (a cross-border refusal in one of three checkouts; a capability register that only a report consulted).
 *
 * **The market of a web request.** This page binds no storefront context, so `StorefrontCatalog` resolves the market from the REQUEST, and
 * it refuses to do that while the application thinks it is running in the console -- which a PHPUnit process does. `serveAsHttpRequest`
 * turns that flag off, and the market is then named the way the website names it: `?storefront=KW`, the explicit choice
 * `StorefrontResolver::contextForRequest` reads first. Without the flag every case here would pass for the wrong reason, as the default
 * market.
 *
 * The gateways are four of the platform's own, chosen for what their currency lists hold (`App\Traits\PaymentGatewayTrait`): `paytabs`
 * holds the Kuwaiti dinar and the dirham, `stripe` and `paymob_accept` hold the dirham and not the dinar, and `ssl_commerz` holds no Gulf
 * currency at all.
 */
class TheWebsitesPaymentPageOffersOnlyWhatThisMarketCanCollectWithTest extends PaymentCurrencyTestCase
{
    use BuildsStorefrontCatalog;
    use DrivesTheWebsitesPaymentPage;

    /** Holds KWD and AED. */
    private const TAKES_THE_DINAR = 'paytabs';

    /** Holds AED and not KWD. */
    private const TAKES_NO_DINAR = 'stripe';

    /** Holds AED and not KWD, so a market is offered neither of the two without a verified gateway. */
    private const TAKES_NO_DINAR_EITHER = 'paymob_accept';

    /** Holds no Gulf currency at all. */
    private const TAKES_NEITHER = 'ssl_commerz';

    protected function setUp(): void
    {
        parent::setUp();

        $this->aMultiCurrencyStore(activeCodes: ['SAR', 'KWD']);
        // The harness's currency table holds no dirham, and a market whose currency has no ACTIVE row trades in the platform's money
        // instead -- so without this row the Emirati cases would have passed for the wrong reason, refusing nothing at all.
        DB::table('currencies')->insert([
            'name' => 'UAE Dirham', 'code' => 'AED', 'symbol' => 'AED', 'exchange_rate' => 3.6725, 'status' => 1,
        ]);
        $this->buildTheWebPaymentPageWorld(gateways: [
            self::TAKES_THE_DINAR, self::TAKES_NO_DINAR, self::TAKES_NO_DINAR_EITHER, self::TAKES_NEITHER,
        ]);

        // The real migration, because a non-default storefront whose column is absent is narrowed to NOTHING (`StorefrontCatalog`), and a
        // page with an empty cart redirects to the details step instead of answering -- which would have been read here as "no methods".
        $this->runStorefrontCountryMigration();

        config([
            'gcc.storefronts.enabled' => true,
            // The money switch as well as the market switch: a storefront trades in its own currency only once BOTH are on
            // (`StorefrontCurrency::inForce`), and with the money switch off there is no currency for the policy to refuse against.
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.countries.AE.active' => true,
            'gcc.storefronts.currency.verified_three_decimal_gateways' => [],
        ]);
        clearWebConfigCacheKeys();

        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
    }

    /**
     * The gateways the page offered a customer shopping the storefront of $country.
     *
     * @return list<string>
     */
    private function offeredOnTheStorefrontOf(?string $country): array
    {
        $this->serveAsHttpRequest(self::PAYMENT_PAGE);
        $this->theCartBelongsToTheMarketBeingShopped($country);

        return $this->theGatewaysOfferedOnThePage(storefront: $country);
    }

    /**
     * A cart belongs to the market of the PRODUCTS in it (`StorefrontCatalog::countryOfCartGroup`), so the one product the harness puts in
     * the cart has to be this market's or the page would answer the empty-cart redirect rather than a list of methods. Null leaves the
     * column at what the migration gave it, which is the default market.
     */
    private function theCartBelongsToTheMarketBeingShopped(?string $country): void
    {
        if ($country === null) {
            return;
        }

        // The product has to exist BEFORE the harness builds the cart, or the harness inserts it itself with no country and the column's
        // default (the platform's own market) decides which storefront the cart belongs to. Same guard as the harness's own.
        if (!DB::table('products')->where('id', 1)->exists()) {
            DB::table('products')->insert([
                'id' => 1, 'name' => 'Paracetamol', 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => 100, 'current_stock' => 10,
            ]);
        }

        DB::table('products')->where('id', 1)->update(['storefront_country' => $country]);
    }

    /**
     * Several cells at once: every gateway of each market confirmed in that market's own currency.
     *
     * @param array<string, list<string>> $marketsAndGateways
     */
    private function confirmAll(array $marketsAndGateways): void
    {
        $currencyOfMarket = ['SA' => 'SAR', 'AE' => 'AED', 'KW' => 'KWD'];
        $cells = [];
        foreach ($marketsAndGateways as $country => $gateways) {
            foreach ($gateways as $gateway) {
                $cells[$gateway][$country] = [
                    'confirmed' => true,
                    'provider' => 'The provider\'s account manager',
                    'confirmed_on' => '2026-11-01',
                    'currencies' => [$currencyOfMarket[$country]],
                ];
            }
        }

        config([
            'gcc.payments.capabilities.mode' => GatewayCapabilityRegistry::ENFORCE,
            'gcc.payments.capabilities.gateways' => $cells,
        ]);
    }

    /** A cell of the capability register, in the register's own shape: this shop's account with $gateway is confirmed live in $country, in $currency. */
    private function confirm(string $gateway, string $country, string $currency): void
    {
        config([
            'gcc.payments.capabilities.mode' => GatewayCapabilityRegistry::ENFORCE,
            'gcc.payments.capabilities.gateways' => [
                $gateway => [$country => [
                    'confirmed' => true,
                    'provider' => 'The provider\'s account manager',
                    'confirmed_on' => '2026-11-01',
                    'currencies' => [$currency],
                ]],
            ],
        ]);
    }

    /**
     * The gateways offered, compared as a SET.
     *
     * `payment_gateways()` carries no `order by`, so the order the page offers them in is the engine's natural order -- `paytabs` first on
     * SQLite and `stripe` first on MariaDB, which is recorded in coverage-gaps and is not what this file is about. Order is asserted only
     * where one gateway is expected and the set has one member anyway.
     *
     * @param list<string> $expected
     * @param list<string> $actual
     */
    private function assertOffers(array $expected, array $actual, string $message = ''): void
    {
        sort($expected);
        sort($actual);

        $this->assertSame($expected, $actual, $message);
    }

    // ---------------------------------------------------------------- the dormancy claim

    public function test_with_storefront_currencies_off_and_the_register_off_the_page_offers_every_switched_on_gateway(): void
    {
        config(['gcc.storefronts.enabled' => false]);

        $offered = $this->offeredOnTheStorefrontOf(null);

        $this->assertOffers(
            [self::TAKES_THE_DINAR, self::TAKES_NO_DINAR, self::TAKES_NO_DINAR_EITHER, self::TAKES_NEITHER],
            $offered,
            'the page of an installation with no storefronts must be the page it is today',
        );
    }

    public function test_the_default_storefront_is_offered_every_gateway_while_it_keeps_the_platforms_own_money(): void
    {
        $this->assertOffers(
            [self::TAKES_THE_DINAR, self::TAKES_NO_DINAR, self::TAKES_NO_DINAR_EITHER, self::TAKES_NEITHER],
            $this->offeredOnTheStorefrontOf('SA'),
            'the default storefront trades in the platform\'s own currency, so nothing may be taken off its page',
        );
    }

    // ---------------------------------------------------------------- the currency half

    public function test_a_dinar_market_is_offered_no_gateway_that_cannot_take_its_money(): void
    {
        $offered = $this->offeredOnTheStorefrontOf('KW');

        $this->assertNotContains(self::TAKES_NO_DINAR, $offered, 'a gateway whose currency list has no dinar was offered to a Kuwaiti customer');
        $this->assertNotContains(self::TAKES_NO_DINAR_EITHER, $offered);
        $this->assertNotContains(self::TAKES_NEITHER, $offered);
    }

    /**
     * The three-decimal rule: a dinar is written with three decimals and most gateways multiply an amount by one hundred, so a gateway
     * nobody has verified for such a currency would be asked for a tenth of the price. Unverified, the dinar market is offered NOTHING --
     * which is a market that cannot open rather than a market that silently undercharges.
     */
    public function test_an_unverified_three_decimal_market_is_offered_nothing_at_all(): void
    {
        $this->assertSame([], $this->offeredOnTheStorefrontOf('KW'));
    }

    public function test_the_verified_gateway_is_what_a_three_decimal_market_is_offered(): void
    {
        config(['gcc.storefronts.currency.verified_three_decimal_gateways' => [self::TAKES_THE_DINAR], CurrencyMinorUnit::SWITCH => true]);

        $this->assertSame([self::TAKES_THE_DINAR], $this->offeredOnTheStorefrontOf('KW'));
    }

    public function test_a_two_decimal_market_is_offered_every_gateway_whose_list_holds_its_money(): void
    {
        $offered = $this->offeredOnTheStorefrontOf('AE');

        $this->assertOffers([self::TAKES_THE_DINAR, self::TAKES_NO_DINAR, self::TAKES_NO_DINAR_EITHER], $offered);
        $this->assertNotContains(self::TAKES_NEITHER, $offered, 'a gateway that holds no Gulf currency was offered to a dirham customer');
    }

    // ---------------------------------------------------------------- the merchant half, which is the criterion's own words

    public function test_a_gateway_the_shop_has_not_confirmed_for_this_market_is_absent_from_its_page(): void
    {
        $this->confirm(gateway: self::TAKES_THE_DINAR, country: 'AE', currency: 'AED');

        $this->assertSame(
            [self::TAKES_THE_DINAR],
            $this->offeredOnTheStorefrontOf('AE'),
            'the register names one confirmed account for this market and the page offered the unconfirmed ones too',
        );
    }

    /**
     * The other half of the criterion's sentence -- "while Saudi still lists it" -- in its own test, for the reason the class docblock
     * gives, and with Saudi's own cells written down. THAT is what "Saudi still lists it" means under a register that is default deny:
     * not that the default market is exempt, but that its accounts are confirmed and the other market's are not.
     */
    public function test_a_market_whose_accounts_are_confirmed_still_lists_them_all(): void
    {
        $this->confirmAll([
            'SA' => [self::TAKES_THE_DINAR, self::TAKES_NO_DINAR, self::TAKES_NO_DINAR_EITHER, self::TAKES_NEITHER],
            'AE' => [self::TAKES_THE_DINAR],
        ]);

        $this->assertOffers(
            [self::TAKES_THE_DINAR, self::TAKES_NO_DINAR, self::TAKES_NO_DINAR_EITHER, self::TAKES_NEITHER],
            $this->offeredOnTheStorefrontOf('SA'),
            'the default market\'s own confirmed accounts were taken off its page by another market\'s register cell',
        );
    }

    /**
     * Recorded because it is the register's whole point and a reader could mistake it for a defect: `enforce` is DEFAULT DENY for every
     * market, the platform's own included. A register with one market's cell in it and nothing for Saudi offers the Saudi page nothing at
     * all -- which is why the mode ships `off` and why turning it on is described in `config/gcc.php` as a deliberate act taken once the
     * cells are written down. A platform that turned it on with an empty table could take a payment nowhere, and that is the intended
     * reading of an empty table rather than an accident of this page.
     */
    public function test_the_register_is_default_deny_for_every_market_including_the_platforms_own(): void
    {
        $this->confirm(gateway: self::TAKES_THE_DINAR, country: 'AE', currency: 'AED');

        $this->assertSame([], $this->offeredOnTheStorefrontOf('SA'));
    }

    public function test_a_cell_confirmed_in_another_currency_does_not_confirm_this_market(): void
    {
        $this->confirm(gateway: self::TAKES_THE_DINAR, country: 'AE', currency: 'SAR');

        $this->assertSame(
            [],
            $this->offeredOnTheStorefrontOf('AE'),
            'an account confirmed for this country in ANOTHER currency was read as confirmed for this one',
        );
    }

    // ---------------------------------------------------------------- the page and the app answer the same thing

    /**
     * The point of the shared service, asserted rather than trusted: the website's page and the customer app's own list ask ONE service
     * for this, so they cannot come to disagree about what a market may be paid with.
     *
     * This is read off the two call sites rather than by comparing two answers, because the app's answer is built by a route with a world
     * of its own (`BuildsApiConfigWorld`) and a test that built both worlds would be measuring its own two worlds as much as the two
     * screens. What each screen then does with the service's answer is its own suite's: this file for the page,
     * `StorefrontPaymentMethodsOnTheConfigAnswerTest` for the app.
     */
    public function test_the_page_and_the_apps_own_list_ask_one_service_for_this(): void
    {
        $callers = [
            'the website\'s payment page' => 'app/Http/Controllers/Web/WebController.php',
            'the customer app\'s config answer' => 'app/Http/Controllers/RestAPI/v1/ConfigController.php',
        ];

        foreach ($callers as $who => $file) {
            $source = (string) file_get_contents(base_path($file));

            $this->assertStringContainsString(
                MethodsThisMarketCanCollectWith::class,
                $source,
                $who . ' answers this question with its own copy of the rule instead of the one service',
            );
        }

        // And the files that ask BOTH guards are the three that are meant to, each for a different moment. A fourth is a fourth answer to
        // one question, and the drift between them is a method offered on one screen and refused on another.
        $askBoth = [];
        foreach ((array) glob(base_path('app/{Http,Services,Traits,Utils}/*/*.php'), GLOB_BRACE) as $file) {
            $source = (string) file_get_contents($file);
            if (str_contains($source, 'GatewayCurrencyPolicy') && str_contains($source, 'GatewayCapabilityRegistry')) {
                $askBoth[] = str_replace(base_path() . '/', '', $file);
            }
        }
        sort($askBoth);

        $this->assertSame(
            [
                // the moment a payment STARTS, as an exception (D2-05)
                'app/Services/Payments/ConfirmedGatewayPolicy.php',
                // the moment a LIST is drawn, as a filter: this file's subject
                'app/Services/Payments/MethodsThisMarketCanCollectWith.php',
                // the readiness report, which asks before a market is allowed to open at all
                'app/Services/Payments/StorefrontPaymentReadiness.php',
            ],
            $askBoth,
            'a fourth file asks the currency policy and the capability register together, which is a fourth answer to one question',
        );
    }

    // ---------------------------------------------------------------- what the gateway table itself still holds

    /**
     * Recorded rather than changed: this narrows what a market is OFFERED and not what the platform HOLDS. `payment_gateways()` is still
     * one global list, and the admin's own gateway screens still show every row -- which is right, because an operator configures the
     * accounts of six markets from one panel.
     */
    public function test_the_platforms_own_gateway_list_is_untouched_by_any_of_this(): void
    {
        config(['gcc.storefronts.currency.verified_three_decimal_gateways' => []]);
        $this->offeredOnTheStorefrontOf('KW');

        $this->assertSame(
            4,
            DB::table('addon_settings')->where('settings_type', 'payment_config')->where('is_active', 1)->count(),
            'the rows the platform holds changed when a market was narrowed',
        );
    }
}
