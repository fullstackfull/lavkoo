<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * K-09's market gate holds the seller API v3 and NOT the seller API v2, which the backend still serves.
 *
 * `SellerMarketGateCoversTheWholeSellerApiTest` is named for the whole seller API and reads one prefix: its census filters
 * `str_starts_with($route->uri(), 'api/v3/seller')`. The fifty-eight routes of `api/v2/seller` are outside what it looks at, and they are
 * outside the gate: not one carries `seller_market`, and not one could use it if it did, because `EnforceSellerMarketScope` acts only on a
 * `SellerPrincipal` that `SellerApiAuthMiddleware` put on the request -- and v2 authenticates INSIDE each controller with
 * `Helpers::get_seller_by_token()`, setting no principal. The gate would pass straight through even if it were declared there.
 *
 * **This is not a claim about middleware; it is measured on the answers.** With the market scope on and a grant of Saudi Arabia only, the
 * same token that v3 refuses an Emirates order to is answered that order in full by v2 -- and is allowed to mark a Kuwaiti order PAID,
 * which is the write the v3 lane called the sharpest of the ones it closed ("the payment-status write moved two ungranted markets' orders
 * from unpaid to PAID"). The identical write exists on v2, on an order whose status is set so that nothing but the market stands in its
 * way, and it goes through.
 *
 * **Dormant today, and that is the whole reason this is a test and not a hotfix.** While `SellerMarketScope::SWITCH` is off, or while a
 * seller holds no grant row, v3 is unrestricted too, so v2 answers exactly what it always answered and nothing regresses. The exposure
 * begins the moment the gate is switched on for the six markets, which is what this file is here to make impossible to do unknowingly.
 *
 * **What it does NOT do.** It changes no production code. Binding v2 is not one middleware: the gate refuses a request that NAMES a market
 * outside the grant, while narrowing what a request ANSWERS is each v3 controller reading the bound market, and v2's queries read none --
 * `OrderController::list` keys on `seller_id` alone. That is per-endpoint work across the surface counted below, and it is a separate
 * increment, financial in reach and owner-reviewed before it merges.
 */
class TheLegacySellerApiIsOutsideTheMarketGateTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    private const MARKET_GATE = 'seller_market';

    private const CURRENT = 'api/v3/seller';

    private const LEGACY = 'api/v2/seller';

    private const OLDEST = 'api/v1/seller';

    /**
     * The oldest prefix is exempted here as "not a seller surface", and the fact that earns the exemption is checked on every run rather
     * than asserted in prose: not one of its routes carries ANY seller credential gate. They are the pages a shopper browses on a shop.
     */
    private const OLDEST_ROUTES = 7;

    private const SELLER_CREDENTIAL_GATES = ['seller_api_auth', 'legacy_seller_approved'];

    /**
     * The legacy surface, counted rather than listed, so a route added to it cannot appear unnoticed and so the day it is gated this
     * breaks and says why.
     *
     * Fifty-eight routes, measured on this head. The seven under `api/v1/seller` are NOT here: they are the public shop pages a shopper
     * browses, they carry no seller credential, and they already pass through `VaryByStorefront`.
     */
    private const LEGACY_ROUTES = 58;

    /** Where the legacy surface's handlers live, read whole so that a controller added beside them cannot arrive unexamined. */
    private const LEGACY_HANDLERS = 'app/Http/Controllers/RestAPI/v2/seller';

    private const LEGACY_HANDLER_FILES = 11;

    /** Any mention of a market at all, in any of the spellings the current lane uses. Not one of them appears on the legacy surface. */
    private const NAMES_A_MARKET = ['storefront_country', 'storefront', 'SellerMarketScope', 'SellerPrincipal', 'marketsGrantedTo'];

    /** The legacy order lookups, each `Order::where(['seller_id' => ..., 'seller_is' => 'seller'])` and no third term. */
    private const ORDER_LOOKUPS_KEYED_ON_SELLER_ALONE = 5;

    /** The order of the ungranted market the writes below aim at, and the one the granted token may read. */
    private const ORDER_OUTSIDE = 103;

    private const ORDER_INSIDE = 101;

    /**
     * Delivered, so that the only thing between the request and the write is the market bound. A status that refuses the write anyway
     * would let the v2 case pass while proving nothing about the gate.
     */
    private const DELIVERED_SO_THE_WRITE_IS_OTHERWISE_ALLOWED = 'delivered';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
    }

    protected function tearDown(): void
    {
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /** The grant under test: Saudi Arabia and nothing else, with the scope switched on. */
    private function grantSaudiAlone(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
    }

    /** @return list<RoutingRoute> */
    private function routesUnder(string $prefix): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(static fn (RoutingRoute $route): bool => str_starts_with($route->uri(), $prefix))
            ->values()
            ->all();
    }

    /**
     * Both spellings of every entry: the alias as the route file wrote it, and the class the container resolves it to. A reader that
     * takes only one of the two answers "no gate here" for a surface that declares it under the other spelling.
     *
     * @return list<string>
     */
    private function middlewareOf(RoutingRoute $route): array
    {
        $declared = array_map(
            static fn (mixed $one): string => is_string($one) ? (string) strtok($one, ':') : 'a closure',
            $route->middleware(),
        );
        $resolved = array_map(
            static fn (mixed $one): string => is_string($one) ? (string) strtok($one, ':') : 'a closure',
            Route::resolveMiddleware(middleware: $route->middleware(), excluded: $route->excludedMiddleware()),
        );

        return array_values(array_unique([...$declared, ...$resolved]));
    }

    private function carriesTheMarketGate(RoutingRoute $route): bool
    {
        return in_array(self::MARKET_GATE, $this->middlewareOf($route), true);
    }

    /** The markets of the orders an answer listed, read off the orders themselves and not off the answer's own labels. */
    private function marketsOf(array $orderIds): array
    {
        $countries = DB::table('orders')->whereIn('id', $orderIds)->pluck('storefront_country')->all();

        return array_values(array_unique(array_map(static fn (mixed $country): string => (string) ($country ?? 'none'), $countries)));
    }

    // ---- the surface --------------------------------------------------------------------------------------------------------------

    public function test_the_whole_legacy_seller_api_carries_no_market_gate(): void
    {
        $legacy = $this->routesUnder(self::LEGACY);

        $this->assertCount(
            self::LEGACY_ROUTES,
            $legacy,
            'the legacy seller API has grown or shrunk. Every route of it is outside the market gate, so read the new ones and decide '
            . 'whether the surface this file describes is still the surface that exists.',
        );

        $gated = array_map(
            static fn (RoutingRoute $route): string => implode('|', $route->methods()) . ' ' . $route->uri(),
            array_filter($legacy, fn (RoutingRoute $route): bool => $this->carriesTheMarketGate($route)),
        );

        $this->assertSame(
            [],
            array_values($gated),
            'a legacy seller route now carries the market gate. That is better than this file describes -- but the gate acts only on a '
            . 'SellerPrincipal that SellerApiAuthMiddleware set, and v2 authenticates inside its controllers, so prove it DOES something '
            . 'before trusting it, then rewrite this file.',
        );
    }

    /**
     * Why `api/v1/seller` is not counted as a hole, asserted instead of asserted-by-docblock.
     *
     * Its seven routes are a shop's public pages -- the shop itself, its lists, and a slug's products, best sellers, featured and
     * recommended items -- and a shopper reaches them with no credential at all. A market gate on a route that authenticates nobody
     * would have no principal to read and no grant to read it against. If one of them ever starts taking a seller's token, this case
     * fails and the exemption has to be argued again on the new facts.
     */
    public function test_the_oldest_seller_prefix_takes_no_seller_credential_at_all(): void
    {
        $oldest = $this->routesUnder(self::OLDEST);

        $this->assertCount(self::OLDEST_ROUTES, $oldest, 'the oldest seller prefix has changed size; read what was added before trusting the exemption below');

        $authenticated = [];

        foreach ($oldest as $route) {
            $declared = $this->middlewareOf($route);

            foreach (self::SELLER_CREDENTIAL_GATES as $gate) {
                if (in_array($gate, $declared, true)) {
                    $authenticated[] = implode('|', $route->methods()) . ' ' . $route->uri() . ' carries ' . $gate;
                }
            }
        }

        $this->assertSame(
            [],
            $authenticated,
            'a route under the oldest seller prefix now takes a seller credential. It is no longer a public page, so it is no longer '
            . 'exempt from the market question: decide whether it is scoped and record the answer, do not leave it in this list.',
        );
    }

    /** The comparison this file rests on: the gate is real and declared in bulk one version along. */
    public function test_the_gate_is_declared_across_the_current_seller_api(): void
    {
        $gated = array_filter($this->routesUnder(self::CURRENT), fn (RoutingRoute $route): bool => $this->carriesTheMarketGate($route));

        $this->assertGreaterThan(
            200,
            count($gated),
            'the market gate has come off the current seller API, which is a larger problem than the legacy surface this file is about',
        );
    }

    // ---- the answers --------------------------------------------------------------------------------------------------------------

    public function test_the_current_api_answers_only_the_granted_markets_orders(): void
    {
        $this->grantSaudiAlone();

        $listed = array_column((array) $this->sellerApi('post', 'orders/list', ['limit' => 50, 'offset' => 1])->json('orders'), 'id');

        $this->assertContains(
            self::ORDER_INSIDE,
            $listed,
            'the current API withheld the granted market\'s own order, so the contrast below would prove nothing',
        );
        $this->assertNotContains(102, $listed, 'the current API listed an Emirates order to a Saudi-only grant');
        $this->assertNotContains(self::ORDER_OUTSIDE, $listed, 'the current API listed a Kuwaiti order to a Saudi-only grant');
    }

    public function test_the_legacy_api_answers_every_market_to_the_same_token(): void
    {
        $this->grantSaudiAlone();

        $answer = $this->legacySellerApi('get', 'orders/list');

        $this->assertSame(200, $answer->status(), 'the legacy order list did not answer, so nothing can be read off it');

        $listed = array_column((array) $answer->json(), 'id');

        $this->assertContains(102, $listed, 'the legacy API withheld the Emirates order; re-read this file against the application');
        $this->assertContains(self::ORDER_OUTSIDE, $listed, 'the legacy API withheld the Kuwaiti order; re-read this file');
        $this->assertGreaterThan(
            1,
            count($this->marketsOf($listed)),
            'the legacy order list answered one market only. If something now narrows it, find out WHAT: it may be the gate, or it may '
            . 'be an unrelated filter that would not survive a configuration change.',
        );
    }

    /**
     * Why declaring the gate on these routes would not be the fix, stated as a fact about the handlers rather than as an argument: the
     * whole legacy surface is market-blind. Eleven files, and not one of them so much as names a market in any spelling the current lane
     * uses -- so there is nothing for a bound market to narrow even once one is bound.
     */
    public function test_no_legacy_seller_handler_names_a_market_at_all(): void
    {
        $files = glob(base_path(self::LEGACY_HANDLERS) . '/{,*/}*.php', GLOB_BRACE);
        sort($files);

        $this->assertCount(
            self::LEGACY_HANDLER_FILES,
            $files,
            'a handler has been added to or removed from the legacy seller API. Read it: this file says of the whole directory that it '
            . 'is market-blind, and that is a claim about every file in it.',
        );

        $aware = [];

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);

            foreach (self::NAMES_A_MARKET as $spelling) {
                if (str_contains($source, $spelling)) {
                    $aware[] = basename($file) . ' names ' . $spelling;
                }
            }
        }

        $this->assertSame(
            [],
            $aware,
            'a legacy seller handler now reads a market. That is the beginning of the fix this file defers -- finish it for the whole '
            . 'surface, then replace this characterization with the narrowing the current lane has.',
        );
    }

    /**
     * The shape of the exposure, read on the whole statement: every order this surface finds is found by its seller and by nothing else.
     *
     * **Counting the opening is not enough, and a mutation proved it.** `Order::where([...'seller_is' => 'seller'])` still appears five
     * times when a `->where('storefront_country', ...)` is inserted between that call and the `->find()`, so a count of the opening stays
     * green while the lookup it describes has been narrowed. Each statement is therefore read from the lookup to its semicolon, and a
     * second term anywhere in it fails this case.
     */
    public function test_every_order_the_legacy_api_finds_is_found_by_seller_and_nothing_else(): void
    {
        $source = (string) file_get_contents(base_path(self::LEGACY_HANDLERS . '/OrderController.php'));
        $lookup = "Order::where(['seller_id' => \$seller['id'], 'seller_is' => 'seller'])";

        $statements = [];
        $offset = 0;

        while (($found = strpos($source, $lookup, $offset)) !== false) {
            $end = strpos($source, ';', $found);
            $statements[] = substr($source, $found, ($end === false ? strlen($source) : $end) - $found);
            $offset = $found + 1;
        }

        $this->assertCount(
            self::ORDER_LOOKUPS_KEYED_ON_SELLER_ALONE,
            $statements,
            'the legacy order lookups have changed in number. Each one reads an order by its seller and no market, which is what lets '
            . 'the writes on this surface reach every market, so read the new shape before trusting any count here.',
        );

        $narrowed = [];

        foreach ($statements as $statement) {
            $beyondTheLookup = substr($statement, strlen($lookup));

            foreach ([...self::NAMES_A_MARKET, '->where(', '->whereIn('] as $term) {
                if (str_contains($beyondTheLookup, $term)) {
                    $narrowed[] = trim($beyondTheLookup) . ' adds ' . $term;
                }
            }
        }

        $this->assertSame(
            [],
            $narrowed,
            'a legacy order lookup now carries a second term. If it is a market bound that is the fix this file defers -- do it for all '
            . 'five and for the list, then replace this characterization; if it is anything else, say what it is here.',
        );
    }

    public function test_the_legacy_api_lets_the_same_token_mark_an_ungranted_markets_order_paid(): void
    {
        $this->grantSaudiAlone();
        DB::table('orders')->where('id', self::ORDER_OUTSIDE)->update(['order_status' => self::DELIVERED_SO_THE_WRITE_IS_OTHERWISE_ALLOWED]);
        $paymentStatusBefore = DB::table('orders')->where('id', self::ORDER_OUTSIDE)->value('payment_status');

        $write = ['order_id' => self::ORDER_OUTSIDE, 'id' => self::ORDER_OUTSIDE, 'payment_status' => 'paid'];

        $refusedByTheCurrentApi = $this->sellerApi('post', 'orders/update-payment-status', $write);
        $afterTheCurrentApi = DB::table('orders')->where('id', self::ORDER_OUTSIDE)->value('payment_status');

        $this->legacySellerApi('post', 'orders/update-payment-status', $write);
        $afterTheLegacyApi = DB::table('orders')->where('id', self::ORDER_OUTSIDE)->value('payment_status');

        $this->assertSame('unpaid', $paymentStatusBefore, 'the order must start unpaid for this to be a reading of who moved it');
        $this->assertSame(404, $refusedByTheCurrentApi->status(), 'the current seller API refuses a money write on an ungranted market');
        $this->assertSame($paymentStatusBefore, $afterTheCurrentApi, 'and leaves the money status of that order exactly as it was');

        $this->assertSame(
            'paid',
            $afterTheLegacyApi,
            'the legacy API no longer marks an ungranted market\'s order paid. If that is a fix, this file should say so instead of '
            . 'recording the exposure -- read what changed and rewrite it.',
        );
    }
}
