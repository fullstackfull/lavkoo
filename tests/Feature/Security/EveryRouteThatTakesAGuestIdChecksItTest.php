<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Customer\PaymentController;
use App\Http\Controllers\RestAPI\v1\OrderController;
use App\Http\Controllers\Web\CartController as WebCartController;
use App\Http\Middleware\APIGuestMiddleware;
use App\Http\Middleware\GuestMiddleware;
use App\Utils\CartManager;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\Support\ReadsResolvedRouteMiddleware;
use Tests\TestCase;

/**
 * A route whose handler reads the `guest_id` the CALLER sent runs the check that says what a guest id is, and whose (A2-07).
 *
 * The value goes into `carts.customer_id`, `orders.customer_id` and `shipping_addresses.customer_id` and every guest read is scoped to
 * it and to nothing else, so a route that takes it without asking `GuestIdentifier` answers whoever names it. One middleware is the
 * check -- `APIGuestMiddleware` for the apps, `GuestMiddleware` for the website, which mints the id into the session rather than reading
 * one off the request -- and this test is the census that says every such route carries one of them, and that somebody on the way to each
 * of them asks the caller to PROVE that they are the guest they name. What each of those routes then answers a caller who cannot is
 * `AGuestIdOpensNothingWithoutItsSecretTest`, over the routes themselves.
 *
 * WHAT IS READ, and why it is the handler's own source: the route table says which class and method answers a path, and reflection says
 * which lines that method is. A method that names `$request->guest_id`, `$request['guest_id']`, `request('guest_id')` or
 * `cart_guest_id` takes an identifier from whoever called, and so does one that hands its request to the cart merge, which reads the name
 * for it. `session('guest_id')` on its own does not: the session is the shop's own record of an id it minted, and a caller cannot write it.
 *
 * NOT CLAIMED: that a handler which reads none of those names is safe. A shared helper can read the request for it -- `CartManager`
 * does -- which is why the middleware is on the route group rather than at each call site, and why this census is about routes. The helpers
 * have a census of their own below: every line of theirs that takes the name off the request asks whose it is on the same line.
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
        'cartListSessionToDatabase($request)',
    ];

    /**
     * The two middlewares that answer "is this an id the shop issued, and the caller's own?", by class so an alias, a group or a parameter all
     * count, each with the questions of `GuestIdentifier` it asks: the app's guest proves itself, a guest a signed-in customer names is
     * forgotten unless proven, and the website's guest is proven by its session, so it is minted holding a secret nobody is told.
     */
    private const THE_CHECKS = [
        APIGuestMiddleware::class => ['belongsToTheCaller(', 'forgetAGuestTheCallerCannotProve('],
        GuestMiddleware::class => ['createForASession('],
    ];

    /**
     * The routes a check does not ask for, as "METHOD path" => the method that asks instead, and its question. Every route without a check is
     * here, and so is the one whose guest travels under a name the check does not look at.
     */
    private const THE_PROOF_IS_ASKED_IN = [
        'GET api/v1/customer/order/place-by-wallet' => [OrderController::class, 'placeOrderByWallet', 'forgetAGuestTheCallerCannotProve('],
        'POST api/v1/auth/social-login' => [CartManager::class, 'moveGuestCartToCustomer', 'belongsToTheCaller('],
        'POST api/v1/cart/get-merge-guest-cart' => [CartManager::class, 'moveGuestCartToCustomer', 'belongsToTheCaller('],
        'POST customer/web-payment-request' => [PaymentController::class, 'payment', 'forgetAGuestTheCallerCannotProve('],
        'POST cart/updateQuantity-guest' => [WebCartController::class, 'updateQuantity_guest', 'idNamedByTheCaller('],
    ];

    /** Where code that is no route's own handler reads the request for one: the shared helpers, the services and the website's controllers. */
    private const WHERE_THE_HELPERS_ARE = ['app/Utils', 'app/Traits', 'app/Services', 'app/Http/Controllers/Web'];

    /** The two ways a helper may take the name off the request: one answers nobody for a guest who is not the caller's, the other asks inside. */
    private const A_HELPER_ASKS_WITH = ['idNamedByTheCaller(', 'moveGuestCartToCustomer('];

    /** A question about whether a guest was named at all. It takes nothing: the line that then reads the name is the one that has to ask. */
    private const WAS_ONE_NAMED = 'is_null($request->guest_id)';

    /** Routes that read the name and carry neither check on purpose, as "METHOD path" => why. */
    private const WITHOUT_A_CHECK_ON_PURPOSE = [
        'GET api/v1/customer/order/place-by-wallet' => <<<'WHY'
            Inside the `customer` group, which is `auth:api`, so there is no caller here who is not a signed-in customer, and gating it would
            make a guest id a way IN to a route that needs a token. A customer may still NAME a guest, whose saved address the placement
            reads, so the handler begins by forgetting one the caller cannot prove -- what the check does for a signed-in customer elsewhere.
            WHY,
        'POST api/v1/auth/social-login' => <<<'WHY'
            Signs a customer IN, so there is no guest to refuse: the guest it names is the one whose cart is merged into the account that has
            just been opened. The merge itself asks whose that guest is, for this door and for `cart/get-merge-guest-cart` alike, and moves
            nothing when the answer is not the caller.
            WHY,
        'POST customer/web-payment-request' => <<<'WHY'
            Checked INSIDE the handler, which a census of route middleware cannot see: `PaymentController::payment()` answers this route and
            `api/v1/digital-payment`, and which branch runs is decided by `payment_request_from` in the body, not by the route -- so the check
            belongs beside the merge that reads the id, where both doors reach it. `theGuestNamedIsNotTheCallers()` runs before anything is
            read on the named identity's behalf, and
            `TheGuestAPaymentStartsForIsTheOneTheGateCheckedTest::test_the_website_route_starts_no_payment_for_a_guest_id_of_a_shape_no_column_holds`
            is the measurement of it. On the website's own channel the payer is the session, and a guest the form names beside it is forgotten
            unless it is the caller's.
            WHY,
        'POST cart/updateQuantity-guest' => <<<'WHY'
            The website's own route, whose shopper is the SESSION `GuestMiddleware` minted -- but it is in the storefront group and not the
            `guestCheck` one, so a caller with no session reaches it and names an id. That fallback passes through
            `GuestIdentifier::idNamedByTheCaller()`, which answers 0 -- nobody, since the floor is 1 -- for anything the shop did not issue and
            for a guest the caller cannot prove, so the write is scoped to nobody rather than to whoever was named. `StorefrontCartEdgesTest`
            holds that boundary. Adding `guestCheck` here would MINT a guest id for such a caller instead of refusing one, which is the
            opposite of the check.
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
     * The second half of the question. A check says the id is one the shop issued; somebody still has to ask the caller to prove that the
     * guest is them, and it has to be the shop's one place that decides it. So each route names who asks: the check it carries, or the method
     * written down for it above, and that method really does.
     */
    public function test_somebody_asks_the_caller_of_every_such_route_to_prove_that_they_are_that_guest(): void
    {
        $unasked = [];

        foreach ($this->routesWhoseHandlerTakesTheCallersId() as $signature => $route) {
            foreach ($this->whoAsksForTheProofOf(signature: $signature, route: $route) as [$class, $method, $question]) {
                if (!str_contains((string) $this->sourceOf(class: $class, method: $method), $question)) {
                    $unasked[] = $signature . '  ->  ' . $class . '::' . $method . '() does not ask ' . $question . '...)';
                }
            }
        }

        $this->assertSame([], $unasked, "Nobody asks the callers of these routes to prove the guest they name:\n" . implode("\n", $unasked));
    }

    /**
     * A helper is on no route table, so the census above cannot name it: what holds it is that the line which takes the guest's name off the
     * request is the line that asks whose it is. A value read first and judged later is a value the next edit forgets to judge.
     */
    public function test_a_helper_that_takes_the_callers_id_asks_whose_it_is_on_the_same_line(): void
    {
        $asking = 0;
        $unasked = [];

        foreach (self::WHERE_THE_HELPERS_ARE as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                foreach (preg_split('/\R/', $file->getContents()) as $line => $code) {
                    $isAComment = preg_match('#^\s*(//|/?\*)#', $code) === 1;

                    if ($isAComment || !$this->takesTheCallersId(source: str_replace(self::WAS_ONE_NAMED, '', $code))) {
                        continue;
                    }

                    $this->containsOneOf(source: $code, names: self::A_HELPER_ASKS_WITH)
                        ? $asking++
                        : $unasked[] = $directory . '/' . $file->getRelativePathname() . ':' . ($line + 1);
                }
            }
        }

        $this->assertSame([], $unasked, "These lines take a guest off the request without asking whose it is:\n" . implode("\n", $unasked));
        $this->assertGreaterThan(0, $asking, 'a census that matches no line would pass whatever the helpers do');
    }

    /**
     * An exemption that no longer names a route is a reason nobody reads, and worse: the day a route is renamed its exemption keeps the
     * census quiet about the new name while explaining the old one. So each one has to still be found by the census, and each one has to say
     * who asks in the check's place.
     */
    public function test_every_exemption_still_names_a_route_that_reads_the_callers_id(): void
    {
        $this->assertSame(
            [],
            array_diff(
                array_keys(self::WITHOUT_A_CHECK_ON_PURPOSE + self::THE_PROOF_IS_ASKED_IN),
                array_keys($this->routesWhoseHandlerTakesTheCallersId()),
            ),
            'these exemptions name no route the census finds -- delete them, or correct the name they were written for',
        );
        $this->assertSame(
            [],
            array_diff(array_keys(self::WITHOUT_A_CHECK_ON_PURPOSE), array_keys(self::THE_PROOF_IS_ASKED_IN)),
            'these routes run no check, and nobody is written down as asking their callers for the proof',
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

            if ($this->takesTheCallersId(source: $source)) {
                $found[$this->signatureOf(route: $route)] = $route;
            }
        }

        return $found;
    }

    /**
     * Who asks the caller of this route for the proof: the method written down for it, or every check it carries. A route with neither has to
     * ask in its own handler, and so has one that reads the guest under a name the checks do not look at.
     *
     * @return list<array{0: class-string, 1: string, 2: string}> the class, its method and the question that method asks
     */
    private function whoAsksForTheProofOf(string $signature, RoutingRoute $route): array
    {
        if (array_key_exists($signature, self::THE_PROOF_IS_ASKED_IN)) {
            return [self::THE_PROOF_IS_ASKED_IN[$signature]];
        }

        $isReadUnderAnotherName = str_contains((string) $this->sourceOfTheHandler(route: $route), 'cart_guest_id');

        if ($isReadUnderAnotherName || !$this->carriesACheck(route: $route)) {
            return [[...explode('@', $route->getActionName(), 2), 'belongsToTheCaller(']];
        }

        $asking = [];
        foreach (array_intersect_key(self::THE_CHECKS, array_flip($this->middlewareClassesOf(route: $route))) as $check => $questions) {
            foreach ($questions as $question) {
                $asking[] = [$check, 'handle', $question];
            }
        }

        return $asking;
    }

    private function takesTheCallersId(string $source): bool
    {
        return $this->containsOneOf(source: $source, names: self::READS_THE_CALLERS_ID);
    }

    /** @param list<string> $names */
    private function containsOneOf(string $source, array $names): bool
    {
        foreach ($names as $name) {
            if (str_contains($source, $name)) {
                return true;
            }
        }

        return false;
    }

    /** The lines of the method that answers this route, or null for a closure, a view route or a controller that is not there. */
    private function sourceOfTheHandler(RoutingRoute $route): ?string
    {
        $action = $route->getActionName();

        return str_contains($action, '@') ? $this->sourceOf(...explode('@', $action, 2)) : null;
    }

    /** The lines of a method, or null when there is no such method. */
    private function sourceOf(string $class, string $method): ?string
    {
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
        return array_intersect(array_keys(self::THE_CHECKS), $this->middlewareClassesOf(route: $route)) !== [];
    }

    private function signatureOf(RoutingRoute $route): string
    {
        return implode('|', array_diff($route->methods(), ['HEAD'])) . ' ' . $route->uri();
    }
}
