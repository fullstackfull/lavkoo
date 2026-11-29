<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Services\Payments\PaymentMethodsOnTheRoute;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use ReflectionMethod;
use Tests\Support\BuildsWalletCheckoutWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * D2-06 and D2-18: which ways of paying an order's ROUTE allows, and whether a courier on that route can bank the cash.
 *
 * **What had no guard at all.** `PaymentRoutingRule` judges the DESTINATION, the amount and the shop -- three facts an operator types
 * into a form. A ROUTE is the pair: which market the goods leave and which country they arrive in. Nothing in this application compared
 * a way of paying with that pair, and one half of the question has an answer nobody may type, because it lives in a courier contract:
 * whether cash can be collected at the far end. `CheckoutCodGuard` refuses cash on delivery for a basket whose cash would be split
 * between two collectors, and that was the only thing standing between cash on delivery and a cross-border order. So a Saudi shop
 * selling into Kuwait could take a cash-on-delivery order whose courier carries parcels across that border and banks cash in neither
 * country: the parcel delivered, the money handed to nobody, the seller owed it by a carrier with no arrangement to pay it.
 *
 * `ProviderRouteSupport::collectsCashOn()` has held that fact since H1-02 -- declared per provider, refused by default on any route that
 * is not the provider's own domestic one -- and NOTHING ASKED IT. {@see PaymentMethodsOnTheRoute} asks it.
 *
 * **The dormancy is the first test and the one that matters most.** The switch ships off, so every checkout places the order it places
 * today and the Saudi platform is untouched. A LOCAL order is never judged against the route list even with the switch on, because every
 * order this platform has ever taken is local and the list ships empty: a deny-by-default list applied to local orders would refuse
 * every payment there is.
 *
 * **It only ever refuses.** The list fails closed and the carrier fact fails closed, so turning the switch on cannot open a way of
 * paying that was closed.
 *
 * Engines: SQLite (PHP 8.3) and MariaDB 10.11.14 (`phpunit.mysql.xml`, database `pharmacy_testing_id`).
 */
class ARouteDecidesHowAnOrderMayBePaidForTest extends TestCase
{
    use BuildsWalletCheckoutWorld;
    use RestoresLanguageFiles;

    private const HOME = 'SA';

    private const ABROAD = 'Kuwait';

    /** Every checkout that makes an order, and the helper of its own controller that asks the route. */
    private const CHECKOUTS_THAT_MAKE_AN_ORDER = [
        'App\Http\Controllers\Web\WebController' => [
            'methods' => ['getCashOnDeliveryCheckoutComplete', 'getOfflinePaymentCheckoutComplete', 'checkout_complete_wallet'],
            'asks' => 'routeRefusalFor(',
        ],
        'App\Http\Controllers\RestAPI\v1\OrderController' => [
            'methods' => ['place_order', 'placeOrderByOfflinePayment', 'placeOrderByWallet'],
            'asks' => 'routeRefusal(',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();

        $this->buildWalletCheckoutWorld();
        $this->buildTheGatewayTable();
        StorefrontCatalog::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- dormancy ---------------------------------------------------------------------------------------------------------------------

    public function test_the_switch_ships_off(): void
    {
        self::assertFalse(PaymentMethodsOnTheRoute::isAsked());
        self::assertSame([], (array) config('gcc.payments.route_methods.routes'), 'which methods a route allows is the owner\'s to write');
    }

    public function test_with_it_off_a_cash_on_delivery_order_to_another_country_is_placed_exactly_as_it_always_was(): void
    {
        $customer = $this->aShopperWithACart();

        $this->completeWebCashOnDeliveryCheckout($customer, country: self::ABROAD);

        self::assertSame(1, DB::table('orders')->count(), 'the checkout places the order it places today');
        self::assertSame('cash_on_delivery', DB::table('orders')->value('payment_method'));
    }

    public function test_with_it_off_the_service_answers_before_it_reads_anything(): void
    {
        $queries = $this->queriesOf(static function (): void {
            app(PaymentMethodsOnTheRoute::class)->refusalForCheckout(
                cartGroupIds: ['group-1c'],
                destination: 'Kuwait',
                method: 'cash_on_delivery',
            );
        });

        self::assertSame([], $queries, 'off, it costs one config read and nothing else');
    }

    // ---- the refusal, through the real routes -----------------------------------------------------------------------------------------

    public function test_a_cross_border_cash_on_delivery_order_is_refused_and_nothing_is_written(): void
    {
        $this->askTheRoute(routes: []);
        $customer = $this->aShopperWithACart();

        $this->completeWebCashOnDeliveryCheckout($customer, country: self::ABROAD);

        self::assertSame(0, DB::table('orders')->count(), 'an undeclared route allows no way of paying');
        self::assertSame(0, DB::table('order_details')->count());
    }

    public function test_the_api_refuses_the_same_basket_with_the_payment_method_code_the_app_reads(): void
    {
        $this->askTheRoute(routes: []);
        $customer = $this->aShopperWithACart();
        $address = $this->makeLegacyAddress(customerId: $customer->id, overrides: ['country' => self::ABROAD]);

        $this->actingAs($customer, 'api');
        $response = $this->withHeader('Authorization', 'Bearer test-token')->getJson(
            '/api/v1/customer/order/place?address_id=' . $address->id . '&billing_address_id=' . $address->id,
        );

        $response->assertStatus(403);
        self::assertSame('payment-method', $response->json('errors.0.code'));
        self::assertSame(0, DB::table('orders')->count());
    }

    public function test_a_domestic_cash_on_delivery_order_is_placed_with_the_switch_on(): void
    {
        $this->askTheRoute(routes: []);
        $customer = $this->aShopperWithACart();

        $this->completeWebCashOnDeliveryCheckout($customer, country: 'Saudi Arabia');

        self::assertSame(1, DB::table('orders')->count(), 'a local order is never judged against the route list');
    }

    public function test_a_route_that_declares_a_method_lets_that_method_through_while_cash_stays_refused(): void
    {
        $this->askTheRoute(routes: ['SA:KW' => ['pay_by_wallet']]);
        $customer = $this->aShopperWithACart(walletBalance: 500);

        $this->completeWebWalletCheckoutTo($customer, country: self::ABROAD);
        self::assertSame(1, DB::table('orders')->count(), 'the route declares the wallet, so the wallet may pay for it');

        $second = $this->aShopperWithACart();
        $this->completeWebCashOnDeliveryCheckout($second, country: self::ABROAD);
        self::assertSame(1, DB::table('orders')->count(), 'cash is refused on the same route: no courier of this basket banks it abroad');
    }

    // ---- the OFFERED half: the customer is told before they choose ---------------------------------------------------------------------

    /**
     * The website's payment page decides whether to SHOW the cash-on-delivery button, and that decision asks the route.
     *
     * **Proved STRUCTURALLY and labelled as such**, because rendering that page needs the theme loader's `VIEW_FILE_NAMES` constant,
     * which `AppServiceProvider` builds from the installed theme rows at boot -- a world this file does not have and which has nothing
     * to do with what is being tested. What the call DOES is proved behaviourally by the refusal tests above, through the real routes;
     * this says the page asks it at all, which is the half a refusal at the submit cannot cover: the customer has to be told before
     * they choose, not after they press pay.
     */
    public function test_the_payment_page_decides_whether_to_show_cash_on_delivery_by_asking_the_route(): void
    {
        $source = $this->sourceOf('App\Http\Controllers\Web\WebController', 'checkout_payment');

        self::assertMatchesRegularExpression(
            '/\$cashOnDeliveryBtnShow\s*=(?:.|\n)*?routeRefusalFor\((?:.|\n)*?===\s*null;/',
            $source,
            'the button is shown without asking whether any courier on this route banks the cash',
        );
    }

    // ---- the decision itself ----------------------------------------------------------------------------------------------------------

    public function test_a_declared_cash_route_is_what_lets_cash_cross_a_border(): void
    {
        $this->askTheRoute(routes: ['SA:KW' => ['cash_on_delivery']]);
        config([
            'fulfillment.providers.torod.routes' => ['SA:SA', 'SA:KW'],
            'fulfillment.providers.torod.cash_on_delivery_routes' => ['SA:KW'],
        ]);

        $service = app(PaymentMethodsOnTheRoute::class);

        self::assertNull(
            $service->refusalForRoute(method: 'cash_on_delivery', source: 'SA', destination: 'KW', providers: ['torod']),
            'the carrier declares it banks cash on that route, which is the only thing that can say so',
        );
        self::assertSame(
            PaymentMethodsOnTheRoute::COURIER_CANNOT_COLLECT_CASH,
            $service->refusalForRoute(method: 'cash_on_delivery', source: 'SA', destination: 'KW', providers: [null]),
            'the shop\'s own driver collects cash inside its own country and does not cross a border',
        );
        self::assertSame(
            PaymentMethodsOnTheRoute::COURIER_CANNOT_COLLECT_CASH,
            $service->refusalForRoute(method: 'cash_on_delivery', source: 'SA', destination: 'KW', providers: ['torod', null]),
            'every carrier of the basket has to be able to bank it, or half the money is left with nobody',
        );
    }

    public function test_a_basket_whose_route_is_unknown_is_not_refused(): void
    {
        $this->askTheRoute(routes: []);
        $service = app(PaymentMethodsOnTheRoute::class);

        self::assertNull($service->refusalForRoute(method: 'cash_on_delivery', source: null, destination: 'KW', providers: [null]));
        self::assertNull($service->refusalForRoute(method: 'cash_on_delivery', source: 'SA', destination: null, providers: [null]));
        self::assertNull(
            $service->refusalForRoute(method: 'cash_on_delivery', source: 'SA', destination: 'not a country', providers: [null]),
            'where the parcel is going is the shipping engine\'s refusal, which has its own reason for it',
        );
    }

    public function test_a_wildcard_route_and_a_wildcard_method_are_read_as_they_are_written(): void
    {
        $this->askTheRoute(routes: ['*:*' => ['*']]);
        $service = app(PaymentMethodsOnTheRoute::class);

        self::assertNull($service->refusalForRoute(method: 'paymob', source: 'SA', destination: 'KW', providers: []));
        self::assertNull($service->refusalForRoute(method: 'PAYMOB', source: 'AE', destination: 'OM', providers: []), 'a method is matched whatever its case');
    }

    public function test_a_method_a_route_does_not_name_is_refused_while_a_named_one_is_not(): void
    {
        $this->askTheRoute(routes: ['SA:KW' => ['paymob']]);
        $service = app(PaymentMethodsOnTheRoute::class);

        self::assertNull($service->refusalForRoute(method: 'paymob', source: 'SA', destination: 'KW', providers: []));
        self::assertSame(
            PaymentMethodsOnTheRoute::METHOD_NOT_ON_THIS_ROUTE,
            $service->refusalForRoute(method: 'myfatoorah', source: 'SA', destination: 'KW', providers: []),
        );
        self::assertSame(
            PaymentMethodsOnTheRoute::METHOD_NOT_ON_THIS_ROUTE,
            $service->refusalForRoute(method: 'paymob', source: 'AE', destination: 'KW', providers: []),
            'a declaration is about ONE pair: another market\'s route is not covered by it',
        );
    }

    public function test_an_order_that_already_exists_is_judged_from_its_own_lines_and_its_own_address_copy(): void
    {
        $this->askTheRoute(routes: []);
        $this->putOneProductInTheCart(callerId: 1);
        $this->insertOrder(id: 500, overrides: [
            'shipping_address_data' => json_encode(['country' => self::ABROAD]),
        ]);
        DB::table('order_details')->insert([
            'order_id' => 500, 'product_id' => 1, 'seller_id' => 1, 'qty' => 1, 'price' => 100,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        self::assertSame(
            PaymentMethodsOnTheRoute::METHOD_NOT_ON_THIS_ROUTE,
            app(PaymentMethodsOnTheRoute::class)->refusalForOrder(orderId: 500, method: 'paymob'),
            'D2-18: a payment started after the order exists is judged on the route the order itself records',
        );
        self::assertNull(app(PaymentMethodsOnTheRoute::class)->refusalForOrder(orderId: null, method: 'paymob'));
    }

    // ---- every checkout asks it -------------------------------------------------------------------------------------------------------

    /**
     * Read from each METHOD's own source rather than from the file, because that is the shape of the defect this programme has already
     * paid for once: `crossBorderRefusal()` existed in `WebController` and was called from one of its three checkouts, so a test reading
     * the file would have passed while two paths were open.
     *
     * Labelled as proving STRUCTURE and not behaviour: it says the call is there, and the tests above say what the call does.
     */
    public function test_every_checkout_that_makes_an_order_asks_the_route(): void
    {
        $open = [];

        foreach (self::CHECKOUTS_THAT_MAKE_AN_ORDER as $controller => $paths) {
            foreach ($paths['methods'] as $method) {
                if (!str_contains($this->sourceOf($controller, $method), $paths['asks'])) {
                    $open[] = "{$controller}::{$method}";
                }
            }
        }

        self::assertSame([], $open, "a checkout that makes an order and does not ask the route:\n - " . implode("\n - ", $open));
    }

    public function test_the_helper_each_controller_asks_through_reaches_the_one_service(): void
    {
        foreach (self::CHECKOUTS_THAT_MAKE_AN_ORDER as $controller => $paths) {
            self::assertStringContainsString(
                'PaymentMethodsOnTheRoute',
                $this->sourceOf($controller, rtrim($paths['asks'], '(')),
                "{$controller} asks a helper that does not reach the service",
            );
        }
    }

    public function test_the_digital_payment_start_asks_it_too(): void
    {
        $source = $this->sourceOf('App\Http\Controllers\Customer\PaymentController', 'getCustomerPaymentRequest');

        self::assertStringContainsString('routeRefusesTheChosenMethod(', $source, 'a gateway payment is started here, so the route is judged here');
        self::assertStringContainsString(
            'PaymentMethodsOnTheRoute',
            $this->sourceOf('App\Http\Controllers\Customer\PaymentController', 'routeRefusesTheChosenMethod'),
        );
    }

    // ---- the world --------------------------------------------------------------------------------------------------------------------

    /** The gateway list the payment page reads; `addon_settings` comes from the installation dump, so a test that renders that page builds it. */
    private function buildTheGatewayTable(): void
    {
        if (Schema::hasTable('addon_settings')) {
            return;
        }

        Schema::create('addon_settings', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
    }

    /** @param array<string, list<string>> $routes */
    private function askTheRoute(array $routes): void
    {
        config([
            'gcc.payments.route_methods.enabled' => true,
            'gcc.payments.route_methods.routes' => $routes,
        ]);
    }

    private function aShopperWithACart(float|string $walletBalance = 0): User
    {
        $customer = $this->makeCustomer(overrides: ['wallet_balance' => $walletBalance]);
        $this->putOneProductInTheCart(callerId: $customer->id);

        return $customer;
    }

    private function completeWebCashOnDeliveryCheckout(User $customer, string $country): TestResponse
    {
        $address = $this->makeLegacyAddress(customerId: $customer->id, overrides: ['country' => $country]);

        return $this->actingAs($customer, 'customer')
            ->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->from(route('checkout-payment'))
            ->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery']);
    }

    private function completeWebWalletCheckoutTo(User $customer, string $country): TestResponse
    {
        $address = $this->makeLegacyAddress(customerId: $customer->id, overrides: ['country' => $country]);

        return $this->actingAs($customer, 'customer')
            ->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->from(route('checkout-payment'))
            ->post(route('checkout-complete-wallet'));
    }

    private function sourceOf(string $class, string $method): string
    {
        $reflection = new ReflectionMethod($class, $method);
        $lines = (array) file((string) $reflection->getFileName());

        return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
    }

    /** @return list<string> */
    private function queriesOf(callable $work): array
    {
        $statements = [];
        DB::listen(static function (\Illuminate\Database\Events\QueryExecuted $query) use (&$statements): void {
            $statements[] = $query->sql;
        });

        $work();

        return $statements;
    }
}
