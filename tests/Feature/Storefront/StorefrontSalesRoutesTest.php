<?php

namespace Tests\Feature\Storefront;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\TestCase;

/**
 * The routes that start a new order or payment carry the storefront sale gate (GCC-11). Refunds, cancellations, callbacks, status
 * checks and payments on orders already placed do not, so they stay open for a storefront that may not sell. Both lists are pinned here.
 */
class StorefrontSalesRoutesTest extends TestCase
{
    /** A NUMBER, because `APIGuestMiddleware` now asks `GuestIdentifier::isIssued()` and a guest id is `guest_users.id`: a word was accepted before this and went on to be written into `carts.customer_id`, a `bigInteger` (A2-07). What is being measured here is the storefront's refusal, which happens after the gate. */
    private const GUEST_ID = 1;

    use BuildsStorefrontLegalDocuments;

    private const SALE_GATE = 'storefront.sellable';

    private const MAINTENANCE_GATE = 'storefront.available';

    /** The only routes that browse a storefront, and so the only ones a maintenance of it refuses (I2-14). */
    private const BROWSE_URIS = ['api/v1/cart/add', 'api/v1/products/latest', 'api/v1/products/details/{slug}', 'api/v1/theme/sections', 'api/v1/theme/home', 'api/v1/theme/version'];

    private const BROWSE_PREFIXES = ['api/v1/cart', 'api/v1/products', 'api/v1/theme', 'api/v1/profiles', 'api/v1/pay-plans', 'pay-plans', ...self::BROWSING_PAGES, 'cart', 'ajax-filter-products', ...self::PEOPLE_OF_THE_SHOP, 'product-questions'];

    /** The pages of the website that show the shop or its basket. The rest serve what a customer already has, or say how to reach the shop. */
    private const BROWSING_PAGES = [
        '/', 'quick-view', 'searched-products', 'searched-products-for-compare', 'product-compare', 'product', 'products', 'categories', 'category-ajax', 'category', 'brands', 'brand', 'vendors',
        'search-shop', 'seller-profile', 'vendor-shop', 'p', 'flash-deals', 'featured-products', 'featured-deal-products', 'latest-products', 'best-selling-products', 'top-rated-products',
        'most-favorite-products', 'discounted-products', 'clearance-sale-products', 'shop-cart', 'checkout-details', 'checkout-payment',
    ];

    /** The pages of the people of the shop, their lists and their small shops, by the addresses the route table spells them with, and what is asked on them. */
    private const PEOPLE_OF_THE_SHOP = ['{kind}', 'creators/apply', 'leave-the-small-shop'];

    /** The other pages a visitor can open, each with what it serves while its storefront is stopped. */
    private const PAGES_THAT_STAY_OPEN = [
        'orders, refunds and the account' => ['order-placed', 'order-placed-success', 'track-order', 'user-profile', 'my-account', 'user-account', 'account-address-add', 'account-address', 'account-address-delete',
            'account-address-edit', 'account-payment', 'account-oder', 'account-order-details', 'account-order-details-vendor-info', 'account-order-details-delivery-man-info',
            'account-order-details-reviews', 'generate-invoice', 'account-wishlist', 'refund-request', 'refund-details', 'order-cancel', 'account-delete', 'refer-earn', 'user-coupons',
            'user-restock-requests', 'user-restock-request-delete', 'wallet-account', 'wallet', 'loyalty', 'ajax-loyalty-currency-amount', 'digital-product-download', 'digital-product-download-file',
            'digital-product-download-pos', 'wishlists', 'delete-wishlist-all', 'customer', 'authentication-failed', 'guest-order', 'account-data-copy', 'user-wholesale', 'payment-waiting', 'payment-waiting/state'],
        'a payment under way' => ['pay-offline-method-list', 'web-payment', 'payment', 'payment-success', 'payment-fail'],
        'help and the texts of the shop' => ['support-ticket', 'account-tickets', 'chat', 'message', 'contacts', 'helpTopic', 'business-page', 'maintenance-mode'],
        'links, pictures and answers that are no page' => ['image-proxy', 'go', 'address', 'ajax-shop-vacation-check', 'coupon', 'marketing', 'cart/recover/{reminder}'],
        'files a machine fetches, which are written without a market that is stopped' => ['product-feed', 'sitemap{market}.xml'],
    ];

    private const NEW_SALE_ACTIONS = [
        '\\OrderController@place_order',
        '\\OrderController@placeOrderByOfflinePayment',
        '\\OrderController@placeOrderByWallet',
        '\\OrderController@order_again',
        '\\Customer\\PaymentController@payment',
        '\\Customer\\PaymentController@customer_add_to_fund_request',
        '\\WebController@getCashOnDeliveryCheckoutComplete',
        '\\WebController@getOfflinePaymentCheckoutComplete',
        '\\WebController@checkout_complete_wallet',
        '\\Web\\CartController@orderAgain',
    ];

    private const OPEN_ACTIONS = [
        '\\OrderController@order_cancel',
        '\\OrderController@refund_request',
        '\\OrderController@store_refund',
        '\\OrderEditController@duePaymentByDigitalPayment',
        '\\OrderEditController@duePaymentByWallet',
        '\\OrderEditController@duePaymentByCod',
        '\\OrderEditController@duePaymentByOfflinePayment',
        '\\Customer\\PaymentController@customerOrderEditPayDueAmount',
        '\\MyFatoorahStatusController@status',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontLegalDocumentsTable();
        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', function ($table) {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::dropIfExists('guest_users');
        Schema::create('guest_users', function ($table) {
            $table->id();
            $table->string('ip_address')->nullable();
            $table->string('fcm_token')->nullable();
            $table->timestamps();
        });
    }

    /** @return list<RoutingRoute> every route that runs the action: the web and the API often share a controller method. */
    private function routesRunning(string $action): array
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $candidate) => str_ends_with((string) $candidate->getActionName(), $action))
            ->values()
            ->all();

        $this->assertNotEmpty($routes, "No route runs [{$action}].");

        return $routes;
    }

    private function routeRunning(string $action): RoutingRoute
    {
        return $this->routesRunning($action)[0];
    }

    public function test_every_route_that_starts_a_new_sale_carries_the_sale_gate(): void
    {
        foreach (self::NEW_SALE_ACTIONS as $action) {
            foreach ($this->routesRunning($action) as $route) {
                $this->assertContains(self::SALE_GATE, $route->gatherMiddleware(), "{$route->methods()[0]} {$route->uri()} ({$action}) must carry the sale gate.");
            }
        }
    }

    public function test_refunds_cancellations_callbacks_and_obligations_on_placed_orders_stay_open(): void
    {
        foreach (self::OPEN_ACTIONS as $action) {
            foreach ($this->routesRunning($action) as $route) {
                $this->assertNotContains(self::SALE_GATE, $route->gatherMiddleware(), "{$route->methods()[0]} {$route->uri()} ({$action}) must stay open.");
                $this->assertNotContains(self::MAINTENANCE_GATE, $route->gatherMiddleware(), "{$route->methods()[0]} {$route->uri()} ({$action}) must stay open in a maintenance.");
            }
        }
    }

    public function test_the_routes_that_browse_a_storefront_carry_the_maintenance_gate(): void
    {
        foreach (self::BROWSE_URIS as $uri) {
            $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $candidate) => $candidate->uri() === $uri);

            $this->assertNotEmpty($routes, "No route has the address [{$uri}].");

            foreach ($routes as $route) {
                $this->assertContains(self::MAINTENANCE_GATE, $route->gatherMiddleware(), "{$route->methods()[0]} {$uri} browses a storefront and must carry the maintenance gate.");
            }
        }
    }

    public function test_nothing_but_the_cart_the_catalogue_and_the_theme_carries_the_maintenance_gate(): void
    {
        // The middleware a route is declared with, not gatherMiddleware(): that builds the controller of every route, and some controllers need a service this test has no credentials for.
        $carriers = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route) => in_array(self::MAINTENANCE_GATE, $route->middleware(), true));

        $this->assertNotEmpty($carriers);

        foreach ($carriers as $route) {
            $this->assertTrue(
                collect(self::BROWSE_PREFIXES)->contains(fn (string $prefix) => $route->uri() === $prefix || str_starts_with($route->uri(), $prefix . '/')),
                "{$route->methods()[0]} {$route->uri()} carries the maintenance gate, so a maintenance would refuse what a customer already has.",
            );
        }
    }

    /** A page added to the website is given to one of the two lists: open while its storefront is in maintenance, or not. */
    public function test_every_page_of_the_website_is_closed_by_a_maintenance_or_named_among_those_that_stay_open(): void
    {
        $open = array_merge(...array_values(self::PAGES_THAT_STAY_OPEN));
        $unnamed = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $middleware = $route->middleware();
            if (!in_array('GET', $route->methods(), true) || !in_array('web', $middleware, true) || !in_array('storefront', $middleware, true)) {
                continue;
            }

            $isNamedOpen = in_array($route->uri(), $open, true) || in_array(explode('/', $route->uri())[0], $open, true);
            if (in_array(self::MAINTENANCE_GATE, $middleware, true) === $isNamedOpen) {
                $unnamed[] = $route->uri();
            }
        }

        $this->assertSame([], $unnamed);
    }

    /**
     * The criterion names the gateway CALLBACK among the routes that must stay open, and the open list below cannot hold it: a callback
     * is not an action a customer runs, it is whatever route each of the eighteen gateways declares for its own return and its own
     * server-to-server trigger. Listing them would date the moment a gateway is added. So the set is closed from the other side --
     * the routes carrying the sale gate are EXACTLY the ones that start a new sale -- which proves no callback carries it, and proves
     * it for a gateway added next month as well.
     *
     * This is why it matters and not tidiness: a payment is taken while a market sells and reported back after it has been stopped. A
     * sale gate on the callback would refuse the report, and the money would be taken with no order against it.
     */
    public function test_nothing_but_the_routes_that_start_a_new_sale_carries_the_sale_gate(): void
    {
        // The middleware a route is declared with, not gatherMiddleware(): see the note on the maintenance-gate twin above.
        $carriers = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route) => in_array(self::SALE_GATE, $route->middleware(), true));
        $startsASale = static fn (RoutingRoute $route): bool => collect(self::NEW_SALE_ACTIONS)
            ->contains(fn (string $action) => str_ends_with((string) $route->getActionName(), $action));

        $this->assertNotEmpty($carriers);

        foreach ($carriers as $route) {
            $this->assertTrue(
                $startsASale($route),
                "{$route->methods()[0]} {$route->uri()} carries the sale gate without starting a new sale, so a stopped market would refuse an obligation it has already incurred.",
            );
        }
    }

    public function test_no_route_that_starts_a_sale_is_refused_by_the_maintenance_gate_alone(): void
    {
        foreach (self::NEW_SALE_ACTIONS as $action) {
            foreach ($this->routesRunning($action) as $route) {
                $this->assertContains(self::SALE_GATE, $route->gatherMiddleware(), "{$route->methods()[0]} {$route->uri()} ({$action}) is refused by the sale gate in every stop mode.");
            }
        }
    }

    public function test_a_new_digital_payment_is_refused_for_a_storefront_without_approved_legal_texts(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $route = $this->routeRunning('\\Customer\\PaymentController@payment');

        $this->postJson('/' . $route->uri(), ['guest_id' => self::GUEST_ID], ['X-Storefront' => 'AE'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'storefront_not_sellable');
    }

    public function test_a_web_checkout_post_is_refused_for_a_storefront_without_approved_legal_texts(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);

        $this->postJson('/checkout-complete?storefront=AE')
            ->assertStatus(422)
            ->assertJsonPath('code', 'storefront_not_sellable');
    }

    /**
     * I2-08: the refusal exists in both languages and the one a customer is shown follows the language they asked for.
     *
     * The keys were in `resources/lang/en` and `resources/lang/sa` and nothing read them under a locale: a refusal a customer cannot
     * read is a support ticket, and an Arabic-speaking shopper being told in English that a shop is not open yet is the whole point of
     * having the key twice. The app names its language in the `lang` header, which `APILocalizationMiddleware` folds and resolves
     * against the store's own codes -- this installation files its Arabic under `sa`, so the asserted pair is `sa` and `en` and the
     * resolution is part of what is under test, not something stepped around.
     *
     * @param string $header the language the app asks for
     * @param string $locale  the store's own code for it
     */
    #[DataProvider('theTwoLanguagesTheRefusalExistsIn')]
    public function test_the_refusal_is_answered_in_the_language_the_request_asks_for(string $header, string $locale): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([
            ['id' => 1, 'name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'default' => true],
            ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'direction' => 'rtl', 'default' => false],
        ])]);
        Cache::flush();
        $route = $this->routeRunning('\\Customer\\PaymentController@payment');
        $wording = require base_path("resources/lang/{$locale}/messages.php");

        $refused = $this->postJson('/' . $route->uri(), ['guest_id' => self::GUEST_ID], ['X-Storefront' => 'AE', 'lang' => $header])
            ->assertStatus(422)
            ->assertJsonPath('code', 'storefront_not_sellable');

        $this->assertSame($wording['storefront_not_open_for_checkout_yet'], $refused->json('message'));
    }

    /** @return array<string, array{0: string, 1: string}> the header the app sends and the store's own code for that language */
    public static function theTwoLanguagesTheRefusalExistsIn(): array
    {
        return [
            'an app asking for English' => ['en', 'en'],
            'an app asking for Arabic' => ['sa', 'sa'],
            'an app asking for Arabic by its language code' => ['ar', 'sa'],
        ];
    }

    /** The two wordings are different text, so a test that reads them from the files cannot pass on one file answering for both. */
    public function test_the_refusal_is_written_in_both_languages_and_they_are_not_the_same_text(): void
    {
        $wordings = array_map(
            static fn (string $locale): string => (require base_path("resources/lang/{$locale}/messages.php"))['storefront_not_open_for_checkout_yet'],
            ['en' => 'en', 'sa' => 'sa'],
        );

        $this->assertNotSame($wordings['en'], $wordings['sa']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $wordings['sa'], 'the Arabic wording is in Arabic script');
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $wordings['en']);
    }

    public function test_a_web_checkout_post_in_a_browser_goes_back_with_a_message(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);

        $this->from('/shop-cart')->post('/checkout-complete?storefront=AE')
            ->assertRedirect('/shop-cart')
            ->assertSessionHas('error', translate('storefront_not_open_for_checkout_yet'));
    }
}
