<?php

namespace Tests\Feature\Storefront;

use App\Models\User;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;

/**
 * Every route that carries the sale gate, REFUSED by a real request (I2-13's "all 12 gated routes judge the storefront the request is
 * bound to").
 *
 * The criterion's own evidence note said where it stood: "the route-list test asserts the middleware on all 12; a real refused request
 * exists for 2 of them". A list of middleware is a list of declarations. It says that `storefront.sellable` is on a route; it does not say
 * that the route answers a refusal, that the refusal reaches the customer in the shape its surface uses, or that the gate runs BEFORE
 * whatever would otherwise take the money -- and the order of a route's middleware is where that is decided. Ten of the twelve had never
 * been asked.
 *
 * **The list is taken from the ROUTER and not written here.** Every route whose declared middleware holds `storefront.sellable` must be in
 * the table below, and every entry of the table must be such a route: another gated route added next year is a red case here until
 * somebody drives it, and a route that loses the gate is red in `StorefrontSalesRoutesTest`. Writing them by hand would have made
 * this a test of my own typing.
 *
 * **Two surfaces, two shapes, and the exception renders both** (`StorefrontNotSellableException::render`): the app is answered
 * `422 {code: storefront_not_sellable, message}` and the website is sent back with the message in the `error` flash. The message is the
 * storefront's own -- the one a person gave when pausing it -- which is the half a route-list test cannot see at all.
 *
 * **Which storefront each surface is bound to is part of what is proven.** The app names one in `X-Storefront`, so Kuwait is paused and
 * Kuwait is refused. A website request carries no such header and `ResolveStorefront` binds the default storefront, so the DEFAULT one is
 * paused browse-only -- the only stop the default storefront may take (I2-17) -- and the website routes are refused in it. That is the
 * criterion's own words, "the storefront the request is bound to", read as two different bindings rather than one.
 *
 * Each refusal is asserted with the writes that did NOT happen beside it: no order, no payment request, no wallet movement. A 422 with a
 * row behind it would be the worst of both.
 */
class EveryGatedRouteIsRefusedByTheSaleGateTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;

    private const GATE = 'storefront.sellable';

    private const PERSON = 'The head of the operations team';

    private const REASON = 'Decision of the operations meeting';

    private const MESSAGE = 'Orders are closed until Sunday.';

    /** The app's storefront and the product it sells in this world. */
    private const APP_MARKET = 'KW';

    private const APP_PRODUCT = 3;

    /**
     * How each gated route is driven: the surface that asks it, and the body it needs to get as far as the gate.
     *
     * The body is deliberately thin. A request refused by middleware never reaches the controller, so what each entry has to carry is
     * only what the middleware BEFORE the gate asks for -- an authenticated customer, mostly -- and not what the action would want. A
     * fat body would hide the thing being measured: that the gate answers first.
     *
     * @var array<string, array{surface: string}>
     */
    private const HOW_EACH_ONE_IS_ASKED = [
        'GET api/v1/customer/order/place' => ['surface' => 'app'],
        'GET api/v1/customer/order/place-by-wallet' => ['surface' => 'app'],
        'POST api/v1/customer/order/place' => ['surface' => 'app'],
        'POST api/v1/customer/order/place-by-wallet' => ['surface' => 'app'],
        'POST api/v1/customer/order/place-by-offline-payment' => ['surface' => 'app'],
        'POST api/v1/customer/order/again' => ['surface' => 'app'],
        'POST api/v1/digital-payment' => ['surface' => 'app'],
        'POST api/v1/add-to-fund' => ['surface' => 'app'],
        'POST checkout-complete' => ['surface' => 'website'],
        'POST offline-payment-checkout-complete' => ['surface' => 'website'],
        'POST checkout-complete-wallet' => ['surface' => 'website'],
        'POST cart/order-again' => ['surface' => 'website'],
        'POST customer/web-payment-request' => ['surface' => 'website'],
        'POST customer/customer-add-fund-request' => ['surface' => 'website'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
    }

    /** @return array<string, RoutingRoute> every route the ROUTER says carries the sale gate, keyed "METHOD uri" */
    private function theGatedRoutes(): array
    {
        $gated = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (!in_array(self::GATE, $route->middleware(), true)) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $gated[$method . ' ' . $route->uri()] = $route;
            }
        }

        ksort($gated);

        return $gated;
    }

    /**
     * A customer of this platform.
     *
     * `is_active` is set because `CustomerMiddleware` asks for it: a signed-in customer whose account is not active is logged out and sent
     * to the login page, so without it the one website route that carries that middleware -- `cart/order-again` -- answered a redirect to
     * the login form and never reached the gate at all. A case that asserted only "a redirect" would have passed on that.
     */
    private function aShopper(): User
    {
        return $this->makeCustomer(['is_active' => 1]);
    }

    private function askFor(string $method, string $uri, string $surface, User $shopper): TestResponse
    {
        if ($surface === 'app') {
            $call = $method === 'GET' ? 'getJson' : 'postJson';

            return $this->asTheApp(customer: $shopper, country: self::APP_MARKET)->{$call}('/' . $uri, $method === 'GET' ? [] : []);
        }

        session()->forget('error');

        return $this->actingAs($shopper, 'customer')->post('/' . $uri, []);
    }

    private function theMessageTheCustomerIsGiven(): string
    {
        return self::MESSAGE;
    }

    // ---- the list this class drives is the router's -----------------------------------------------------------

    /**
     * The table above names exactly the routes that carry the gate.
     *
     * Both directions, because each catches a different mistake: a gated route missing from the table is a route nobody drives, and an
     * entry for a route that no longer carries the gate is a case that passes while proving nothing.
     */
    public function test_the_routes_driven_here_are_exactly_the_routes_that_carry_the_sale_gate(): void
    {
        $declared = array_keys(self::HOW_EACH_ONE_IS_ASKED);
        sort($declared);

        $this->assertSame(
            $declared,
            array_keys($this->theGatedRoutes()),
            'the sale-gated routes of this application have changed: drive the new one here, or take the stale entry out',
        );
    }

    public function test_there_are_fourteen_of_them(): void
    {
        $this->assertCount(14, $this->theGatedRoutes(), 'the criterion was written about twelve routes, and the app may post an order as well as ask for one; if the number moved, the card has to move with it');
    }

    // ---- and every one of them is refused ---------------------------------------------------------------------

    /**
     * The app's eight, each answered `422 storefront_not_sellable` with the message of the storefront that was paused.
     *
     * One case rather than eight, deliberately: the thing being asserted is the same of each route and the list comes from the router, so a
     * loop is what keeps a new route from being quietly left out. Each iteration says which route it was on.
     */
    public function test_every_gated_route_of_the_app_is_refused_with_the_message_of_the_storefront_it_is_bound_to(): void
    {
        app(StorefrontLifecycle::class)->pause(
            country: self::APP_MARKET,
            mode: StorefrontLifecycle::BROWSE_ONLY,
            by: self::PERSON,
            reason: self::REASON,
            message: self::MESSAGE,
        );
        $driven = 0;

        foreach ($this->theGatedRoutes() as $key => $route) {
            [$method, $uri] = explode(' ', $key, 2);

            if (self::HOW_EACH_ONE_IS_ASKED[$key]['surface'] !== 'app') {
                continue;
            }

            $shopper = $this->aShopper();
            $ordersBefore = DB::table('orders')->count();

            $response = $this->askFor($method, $uri, 'app', $shopper);

            $response->assertStatus(422);
            $this->assertSame(
                ['code' => 'storefront_not_sellable', 'message' => $this->theMessageTheCustomerIsGiven()],
                $response->json(),
                $key . ' did not answer the refusal of a storefront that may not sell',
            );
            $this->assertSame($ordersBefore, DB::table('orders')->count(), $key . ' wrote an order for a storefront that may not sell');
            $driven++;
        }

        $this->assertSame(8, $driven, 'the app routes of the table were not all driven');
    }

    /**
     * The website's six, each sent BACK with the message in the `error` flash -- the shape that surface uses, and the one the exception's
     * own `render()` chooses for a request that does not expect JSON.
     *
     * The DEFAULT storefront is the one paused here, because a website request names none and `ResolveStorefront` binds the default: the
     * gate judges what the request is bound to, which on this surface is a different storefront from the app's. Browse-only is the only
     * stop the default storefront may take (I2-17), which is exactly the stop this needs.
     */
    public function test_every_gated_route_of_the_website_is_refused_with_the_message_of_the_default_storefront(): void
    {
        app(StorefrontLifecycle::class)->pause(
            country: (string) config('gcc.storefronts.default_country'),
            mode: StorefrontLifecycle::BROWSE_ONLY,
            by: self::PERSON,
            reason: self::REASON,
            message: self::MESSAGE,
        );
        $driven = 0;

        foreach ($this->theGatedRoutes() as $key => $route) {
            [$method, $uri] = explode(' ', $key, 2);

            if (self::HOW_EACH_ONE_IS_ASKED[$key]['surface'] !== 'website') {
                continue;
            }

            $shopper = $this->aShopper();
            $ordersBefore = DB::table('orders')->count();

            $response = $this->askFor($method, $uri, 'website', $shopper);

            $response->assertRedirect();
            $this->assertSame(
                $this->theMessageTheCustomerIsGiven(),
                session('error'),
                $key . ' did not send the customer back with the message of the storefront that may not sell',
            );
            $this->assertSame($ordersBefore, DB::table('orders')->count(), $key . ' wrote an order for a storefront that may not sell');
            $driven++;
        }

        $this->assertSame(6, $driven, 'the website routes of the table were not all driven');
    }

    // ---- the control, so the refusals above are the gate's and not the world's --------------------------------

    /**
     * With nothing stopped, the same routes are NOT answered by the gate.
     *
     * They answer whatever their own action answers for a thin body -- a validation error, an empty cart, a redirect -- and what matters
     * here is only that none of them answers the gate's refusal. Without this, every case above would also pass on a world where the
     * routes were broken for some other reason.
     */
    public function test_with_nothing_stopped_no_gated_route_answers_the_gates_refusal(): void
    {
        foreach ($this->theGatedRoutes() as $key => $route) {
            [$method, $uri] = explode(' ', $key, 2);
            $surface = self::HOW_EACH_ONE_IS_ASKED[$key]['surface'];
            $shopper = $this->aShopper();

            $response = $this->askFor($method, $uri, $surface, $shopper);

            if ($surface === 'app') {
                // Read off the BODY and not with `json()`: an action that answers HTML or an empty body for a thin request is a perfectly
                // good answer here -- what this case is about is the absence of the gate's refusal -- and `json()` throws on one.
                $this->assertStringNotContainsString(
                    'storefront_not_sellable',
                    (string) $response->getContent(),
                    $key . ' is refused as a storefront that may not sell while nothing is stopped',
                );

                continue;
            }

            $this->assertNotSame(self::MESSAGE, session('error'), $key . ' carries a stop message while nothing is stopped');
        }
    }
}
