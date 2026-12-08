<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\APIGuestMiddleware;
use App\Http\Middleware\GuestMiddleware;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\Support\ReadsResolvedRouteMiddleware;
use Tests\TestCase;

/**
 * A route whose handler reads the `guest_id` the CALLER sent runs the check that says what a guest id is (A2-07).
 *
 * The value goes into `carts.customer_id`, `orders.customer_id` and `shipping_addresses.customer_id` and every guest read is scoped to
 * it and to nothing else, so a route that takes it without asking `GuestIdentifier` whether the shop issued it answers a guess. One
 * middleware is the check -- `APIGuestMiddleware` for the apps, `GuestMiddleware` for the website, which mints the id into the session
 * rather than reading one off the request -- and this test is the census that says every such route carries one of them.
 *
 * WHAT IS READ, and why it is the handler's own source: the route table says which class and method answers a path, and reflection says
 * which lines that method is. A method that names `$request->guest_id`, `$request['guest_id']`, `request('guest_id')` or
 * `cart_guest_id` takes an identifier from whoever called. `session('guest_id')` on its own does not: the session is the shop's own
 * record of an id it minted, and a caller cannot write it.
 *
 * NOT CLAIMED: that a handler which reads none of those names is safe. A shared helper can read the request for it -- `CartManager`
 * does -- which is why the middleware is on the route group rather than at each call site, and why this census is about routes.
 */
class EveryRouteThatTakesAGuestIdChecksItTest extends TestCase
{
    use ReadsResolvedRouteMiddleware;

    /** The ways a handler can take the identifier from the caller rather than from the session. */
    private const READS_THE_CALLERS_ID = [
        '$request->guest_id',
        "\$request['guest_id']",
        '$request["guest_id"]',
        "request('guest_id')",
        'cart_guest_id',
    ];

    /** The two middlewares that answer "is this an id the shop issued?", by class so an alias, a group or a parameter all count. */
    private const THE_CHECKS = [APIGuestMiddleware::class, GuestMiddleware::class];

    /** Routes that read the name and carry neither check on purpose, as "METHOD path" => why. */
    private const WITHOUT_A_CHECK_ON_PURPOSE = [
        'GET api/v1/customer/order/place-by-wallet' => <<<'WHY'
            Inside the `customer` group, which is `auth:api`, so there is no caller here who is not a signed-in customer. The method has a
            guest branch because it shares its body with the guest placement, and that branch cannot run: `$request->guest_id` is read only
            where `$request->user()` is absent, which the group refuses before the handler. Gating it would make a guest id a way IN to a
            route that today needs a token.
            WHY,
        'POST customer/web-payment-request' => <<<'WHY'
            Checked INSIDE the handler, which a census of route middleware cannot see: `PaymentController::payment()` answers this route and
            `api/v1/digital-payment`, and which branch runs is decided by `payment_request_from` in the body, not by the route -- so the check
            belongs beside the merge that reads the id, where both doors reach it. `theGuestNamedIsNotOneTheShopIssued()` runs before anything
            is read on the named identity's behalf, and
            `TheGuestAPaymentStartsForIsTheOneTheGateCheckedTest::test_the_website_route_starts_no_payment_for_a_guest_id_of_a_shape_no_column_holds`
            is the measurement of it.
            WHY,
        'POST cart/updateQuantity-guest' => <<<'WHY'
            The website's own route, whose shopper is the SESSION `GuestMiddleware` minted -- but it is in the storefront group and not the
            `guestCheck` one, so a caller with no session reaches it and names an id. That fallback now passes through
            `GuestIdentifier::idNamedByTheCaller()`, which answers 0 -- nobody, since the floor is 1 -- for anything the shop did not issue,
            so the write is scoped to nobody rather than to whoever was named. `StorefrontCartEdgesTest` holds that boundary. Adding
            `guestCheck` here would MINT a guest id for such a caller instead of refusing one, which is the opposite of the check.
            WHY,
    ];

    public function test_every_route_whose_handler_takes_a_caller_supplied_guest_id_runs_the_check(): void
    {
        $unchecked = [];

        foreach ($this->routesWhoseHandlerTakesTheCallersId() as $signature => $route) {
            if (array_key_exists($signature, self::WITHOUT_A_CHECK_ON_PURPOSE)) {
                continue;
            }

            if ($this->carriesACheck(route: $route)) {
                continue;
            }

            $unchecked[] = $signature . '  ->  ' . $route->getActionName();
        }

        $this->assertSame([], $unchecked, "These routes read the guest id the caller sent and run neither check:\n" . implode("\n", $unchecked));
    }

    /**
     * An exemption that no longer names a route is a reason nobody reads, and worse: the day a route is renamed its exemption keeps the
     * census quiet about the new name while explaining the old one. So each one has to still be found by the census.
     */
    public function test_every_exemption_still_names_a_route_that_reads_the_callers_id(): void
    {
        $this->assertSame(
            [],
            array_diff(array_keys(self::WITHOUT_A_CHECK_ON_PURPOSE), array_keys($this->routesWhoseHandlerTakesTheCallersId())),
            'these exemptions name no route the census finds -- delete them, or correct the name they were written for',
        );
    }

    public function test_the_census_finds_what_it_looks_for(): void
    {
        $this->assertNotEmpty(
            $this->routesWhoseHandlerTakesTheCallersId(),
            'a census that matches no route would pass whatever the routes do',
        );
    }

    /** @return array<string, RoutingRoute> "METHOD path" => the route, for every route whose handler names the caller's id */
    private function routesWhoseHandlerTakesTheCallersId(): array
    {
        $found = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $source = $this->sourceOfTheHandler(route: $route);

            if ($source === null) {
                continue;
            }

            foreach (self::READS_THE_CALLERS_ID as $name) {
                if (str_contains($source, $name)) {
                    $found[$this->signatureOf(route: $route)] = $route;

                    break;
                }
            }
        }

        return $found;
    }

    /** The lines of the method that answers this route, or null for a closure, a view route or a controller that is not there. */
    private function sourceOfTheHandler(RoutingRoute $route): ?string
    {
        $action = $route->getActionName();

        if (!str_contains($action, '@')) {
            return null;
        }

        [$class, $method] = explode('@', $action, 2);

        if (!class_exists($class) || !method_exists($class, $method)) {
            return null;
        }

        $reflected = new ReflectionMethod($class, $method);
        $file = $reflected->getFileName();

        if ($file === false || !is_file($file)) {
            return null;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES);

        if ($lines === false) {
            return null;
        }

        return implode("\n", array_slice($lines, $reflected->getStartLine() - 1, $reflected->getEndLine() - $reflected->getStartLine() + 1));
    }

    private function carriesACheck(RoutingRoute $route): bool
    {
        return array_intersect(self::THE_CHECKS, $this->middlewareClassesOf(route: $route)) !== [];
    }

    private function signatureOf(RoutingRoute $route): string
    {
        return implode('|', array_diff($route->methods(), ['HEAD'])) . ' ' . $route->uri();
    }
}
