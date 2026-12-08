<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\SellerApiAuthMiddleware;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\Support\ReadsResolvedRouteMiddleware;
use Tests\TestCase;

/**
 * Every route of the seller apps' API decides whose data it answers for, and this is the census that says so.
 *
 * THE TWO VERSIONS ANSWER THE QUESTION IN DIFFERENT PLACES, which is why no single reading of the route table can tell whether a route is
 * gated. v3 declares `seller_api_auth` on its groups, so the gate is route-level and visible. v2 declares nothing: each of its handlers
 * opens with `Helpers::get_seller_by_token($request)` and answers 401 itself when that is nobody. Both are real gates; what neither gives
 * is a list, so a v2 route added without that opening line looks exactly like one that has it, and the seller it would answer for is then
 * whichever id the request names.
 *
 * So this test accepts EITHER: a route-level gate (an authentication middleware, the seller guards, or `signed`, which names the seller
 * inside the signature) or the handler's own source asking who the caller is. It names everything else, and everything else is either a
 * defect or an entry in the map below with the reason it is not one.
 *
 * NOT CLAIMED: that asking is the same as scoping. A handler can ask who the seller is and then read a row by id without comparing the
 * two -- that is the A2-10 family, which `SellerApiOrderScopingTest`, `SellerWithdrawScopingTest` and
 * `NonApprovedSellerCannotDecideRefundsThroughApiV2Test` hold for the routes they cover. This census is the weaker, complete statement:
 * no route of either version answers without asking at all.
 *
 * ALSO NOT CLAIMED: what the answer does with a seller whose account is suspended. Whether `get_seller_by_token` should check the account's
 * status is open owner decision D20, recorded in `docs/gcc/tracker/owner-decisions.md`, and this test is deliberately silent about it.
 */
class EverySellerApiRouteAsksWhoTheSellerIsTest extends TestCase
{
    use ReadsResolvedRouteMiddleware;

    /** The two prefixes this census covers. v1 is the customer API and has its own gate (`APIGuestMiddleware`) and its own census. */
    private const THE_SELLER_API = ['api/v2/seller', 'api/v3/seller'];

    /** A gate the ROUTE declares: the token middleware, the seller guards it goes with, and a signature that names the seller itself. */
    private const GATES_ON_THE_ROUTE = [
        SellerApiAuthMiddleware::class,
        ValidateSignature::class,
        \App\Http\Middleware\EnsureSellerIsOwner::class,
        \App\Http\Middleware\EnsureSellerPermission::class,
        \Illuminate\Auth\Middleware\Authenticate::class,
    ];

    /** The ways a HANDLER asks who the caller is, which is how every v2 route does it. */
    private const ASKS_IN_THE_HANDLER = [
        'get_seller_by_token',
        'getSellerByToken',
        "auth('api')",
        "auth('seller')",
        '$this->principal(',
    ];

    /**
     * Routes that ask nobody on purpose, as "METHOD uri" => why.
     *
     * Every one of them is a door you have to be able to knock on without a token. They are listed one by one rather than matched by a
     * path pattern, because `api/v2/seller/auth/*` and `api/v3/seller/auth/*` also hold routes that DO need one (`seller_api_auth` sits on
     * a second `auth` group in v3), and a pattern would exempt those too the day one is added.
     */
    private const ASKS_NOBODY_ON_PURPOSE = [
        'POST api/v2/seller/auth/login' => 'the door itself: it is handed the credentials and answers with the token every other route asks for',
        'POST api/v2/seller/auth/forgot-password' => 'a person who cannot sign in asks for a reset, so requiring a token would make the route useless',
        'POST api/v2/seller/auth/verify-otp' => 'the second step of that reset, held together by the one-time code rather than by a token',
        'PUT api/v2/seller/auth/reset-password' => 'the third step, which the verified code authorises',
        'POST api/v2/seller/registration' => 'there is no seller yet to ask about',
        'POST api/v3/seller/auth/login' => 'the v3 door, as above',
        'POST api/v3/seller/auth/forgot-password' => 'as v2',
        'POST api/v3/seller/auth/verify-otp' => 'as v2',
        'PUT api/v3/seller/auth/reset-password' => 'as v2',
        'POST api/v3/seller/auth/firebase-auth-token-store' => 'a Firebase sign-in hands over the provider token that is about to BECOME the identity',
        'POST api/v3/seller/auth/firebase-auth-verify' => 'the verification of that provider token, which is what the session is then issued against',
        'POST api/v3/seller/auth/check-vendor-exist-info' => 'asked before a sign-up to say whether this telephone number or e-mail already has an account',
        'POST api/v3/seller/registration' => 'there is no seller yet to ask about',
        'GET api/v2/seller/brands' => 'the platform\'s brand list, which is one list for the whole catalogue and belongs to no seller: the v1 customer API answers the same rows without a token',
    ];

    public function test_every_route_of_the_seller_api_asks_who_the_caller_is(): void
    {
        $unchecked = [];

        foreach ($this->routesOfTheSellerApi() as $signature => $route) {
            if (array_key_exists($signature, self::ASKS_NOBODY_ON_PURPOSE)) {
                continue;
            }

            if ($this->carriesAGateOnTheRoute(route: $route) || $this->asksInTheHandler(route: $route)) {
                continue;
            }

            $unchecked[] = $signature . '  ->  ' . $route->getActionName();
        }

        $this->assertSame([], $unchecked, "These routes of the seller API ask nobody who the caller is:\n" . implode("\n", $unchecked));
    }

    /**
     * An exemption that names no route of the census is a reason nobody reads, and worse: the day a route is renamed its exemption keeps
     * the census quiet about the new name while explaining the old one.
     */
    public function test_every_exemption_still_names_a_route_of_the_seller_api(): void
    {
        $this->assertSame(
            [],
            array_diff(array_keys(self::ASKS_NOBODY_ON_PURPOSE), array_keys($this->routesOfTheSellerApi())),
            'these exemptions name no route the census finds -- delete them, or correct the name they were written for',
        );
    }

    /** A census that matched nothing would pass whatever the routes did, and the seller API is not a handful of routes. */
    public function test_the_census_reads_the_whole_seller_api(): void
    {
        $this->assertGreaterThan(100, count($this->routesOfTheSellerApi()), 'the census reads both versions of the seller API, not a corner of one');
    }

    /** @return array<string, RoutingRoute> "METHOD uri" => the route, for every route of either seller API */
    private function routesOfTheSellerApi(): array
    {
        $found = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            foreach (self::THE_SELLER_API as $prefix) {
                if (str_starts_with($route->uri(), $prefix)) {
                    $found[$this->signatureOf(route: $route)] = $route;

                    break;
                }
            }
        }

        return $found;
    }

    private function carriesAGateOnTheRoute(RoutingRoute $route): bool
    {
        return array_intersect(self::GATES_ON_THE_ROUTE, $this->middlewareClassesOf(route: $route)) !== [];
    }

    /** Whether the method that answers this route names one of the ways a handler asks who the caller is. */
    private function asksInTheHandler(RoutingRoute $route): bool
    {
        $source = $this->sourceOfTheHandler(route: $route);

        if ($source === null) {
            return false;
        }

        foreach (self::ASKS_IN_THE_HANDLER as $asks) {
            if (str_contains($source, $asks)) {
                return true;
            }
        }

        return false;
    }

    /** The lines of the method that answers this route, or null for a closure, an invokable without one or a controller that is not there. */
    private function sourceOfTheHandler(RoutingRoute $route): ?string
    {
        $action = $route->getActionName();
        [$class, $method] = str_contains($action, '@') ? explode('@', $action, 2) : [$action, '__invoke'];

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

    private function signatureOf(RoutingRoute $route): string
    {
        return implode('|', array_diff($route->methods(), ['HEAD'])) . ' ' . $route->uri();
    }
}
