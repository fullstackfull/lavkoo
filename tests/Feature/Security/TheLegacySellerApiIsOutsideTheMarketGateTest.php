<?php

namespace Tests\Feature\Security;

use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * The old seller API, `api/v2/seller`, stands outside the market gate of v3, and is closed at its own door to a shop limited to some markets (k:206).
 *
 * The gate of v3 reads the principal the token middleware put on the request. v2 authenticates inside each controller and puts none there, and it finds every
 * row by the shop alone, so that gate would pass straight through and a bound market would have nothing to narrow. Until 2026-12-23 a token granted Saudi
 * Arabia alone was therefore answered every market's orders here, and could mark a Kuwaiti one paid.
 *
 * `EnsureLegacySellerIsLimitedToNoMarket` refuses such a shop the whole of it. A shop nobody limited, which is every shop while no grant is stored, is
 * answered as before, and no query is made for it while grants are not read. The handlers are still blind to markets, which the cases on their source say:
 * the door is what holds, so a route added outside it is a hole and fails here by name.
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
     * The legacy surface, counted rather than listed, so a route added to it cannot appear unnoticed.
     *
     * Fifty-eight routes, measured on this head. The seven under `api/v1/seller` are NOT here: they are the public shop pages a shopper
     * browses, they carry no seller credential, and they already pass through `VaryByStorefront`.
     */
    private const LEGACY_ROUTES = 58;

    /** Where the legacy surface's handlers live, read whole so that a controller added beside them cannot arrive unexamined. */
    private const LEGACY_HANDLERS = 'app/Http/Controllers/RestAPI/v2/seller';

    private const LEGACY_HANDLER_FILES = 11;

    /** Any mention of a market at all, in any of the spellings the current lane uses. Not one of them appears on the legacy surface. */
    /** The codes of the one refusal a limited shop is given. */
    private const REFUSED = ['market_scope'];

    private const DOOR = 'legacy_seller_market';

    /** Where a shop signs in or is created: open to all, because what a limited shop does next it does through v3. */
    private const BEFORE_THE_DOOR = ['api/v2/seller/auth/', 'api/v2/seller/registration'];

    private const OPEN_ROUTES = 5;

    /** Every order of the shop: one of each market, one that names none and one more. */
    private const ITS_ORDERS = [101, 102, 103, 104, 105];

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

    // ---- the surface --------------------------------------------------------------------------------------------------------------

    public function test_every_legacy_seller_route_stands_behind_the_door(): void
    {
        $legacy = $this->routesUnder(self::LEGACY);

        $this->assertCount(
            self::LEGACY_ROUTES,
            $legacy,
            'the legacy seller API has grown or shrunk. Read what was added: its handlers know no market, so the door is all that holds it.',
        );

        $open = array_filter($legacy, fn (RoutingRoute $route): bool => !in_array(self::DOOR, $this->middlewareOf($route), true)
            || in_array(self::DOOR, $route->excludedMiddleware(), true));

        $this->assertSame(
            [],
            array_values(array_map($this->nameOf(...), array_filter($open, fn (RoutingRoute $route): bool => !$this->isBeforeTheDoor($route)))),
            'a legacy seller route is reached without the door, so a shop granted one market reaches every market through it',
        );
        $this->assertCount(self::OPEN_ROUTES, $open, 'signing in, a forgotten password and registering are the only routes left open');
    }

    private function isBeforeTheDoor(RoutingRoute $route): bool
    {
        return array_filter(self::BEFORE_THE_DOOR, static fn (string $prefix): bool => str_starts_with($route->uri(), $prefix)) !== [];
    }

    private function nameOf(RoutingRoute $route): string
    {
        return implode('|', $route->methods()) . ' ' . $route->uri();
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

    /** Every route of it, not the ones somebody thought of: each is refused, says nothing but why, and writes nothing. */
    public function test_every_route_of_it_refuses_a_shop_limited_to_some_markets(): void
    {
        $this->grantSaudiAlone();

        $answered = $this->routesThatDoNotRefuse();

        $this->assertSame([], $answered);
    }

    /** With the feature off and the kill switch on, the stored grant still closes it: turning a switch off opens no market. */
    public function test_it_stays_closed_to_a_limited_shop_while_the_kill_switch_holds_everybody_to_one_market(): void
    {
        $this->switchStorefrontsOn();
        config([SellerMarketScope::OFF_IS_ONE_MARKET => true]);
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');

        $this->assertSame([], $this->routesThatDoNotRefuse());
        $this->assertSame(200, $this->legacySellerApi('get', 'orders/list', token: self::OTHER_SELLER_TOKEN)->status(), 'a shop nobody limited is not');
    }

    /** A shop with no grant, and a shop given every market there is, are answered every market as they always were. */
    public function test_a_shop_nobody_limited_is_answered_as_before(): void
    {
        $this->switchMarketScopesOn();
        $this->assertEqualsCanonicalizing(self::ITS_ORDERS, $this->ordersListed(), 'no grant is stored');

        foreach (app(SellerMarketScope::class)->configuredMarkets() as $market) {
            $this->grantMarket(sellerId: self::SELLER, market: $market);
        }
        $this->assertEqualsCanonicalizing(self::ITS_ORDERS, $this->ordersListed(), 'every market is');
    }

    /** Each of these lists decoded a column its model had decoded already, and answered 500 for a row that held something there. */
    public function test_the_address_of_an_order_and_the_pictures_of_a_refund_and_of_a_review_are_in_its_lists(): void
    {
        $this->createTheReviewTables();
        $this->createTheRefundTables();
        Schema::table('orders', static fn (Blueprint $table) => $table->text('billing_address_data')->nullable());
        $product = (int) DB::table('products')->where('user_id', self::SELLER)->value('id');
        $this->insertRefundRequest(id: 9, orderId: 101, productId: $product, amount: 5);
        DB::table('refund_requests')->where('id', 9)->update(['images' => json_encode(['broken.webp'])]);
        DB::table('reviews')->insert(['id' => 4, 'product_id' => $product, 'customer_id' => 1, 'attachment' => json_encode(['worn.webp'])]);
        DB::table('orders')->where('id', 101)->update(['billing_address_data' => json_encode(['city' => 'Riyadh'])]);

        $this->assertSame(['broken.webp'], $this->legacySellerApi('get', 'refund/list')->json('0.images'));
        $this->assertSame(['worn.webp'], $this->legacySellerApi('get', 'shop-product-reviews')->json('0.attachment'));
        $this->assertSame('Riyadh', collect($this->legacySellerApi('get', 'orders/list')->json())->firstWhere('id', 101)['billing_address_data']['city']);
    }

    /** As the platform ships: a stored grant is not even asked for. */
    public function test_nothing_is_asked_of_the_database_while_grants_are_not_read(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $asked = [];
        DB::listen(static function ($query) use (&$asked): void {
            $asked[] = $query->sql;
        });

        $this->assertEqualsCanonicalizing(self::ITS_ORDERS, $this->ordersListed());
        $this->assertSame([], array_values(array_filter($asked, static fn (string $sql): bool => str_contains($sql, SellerMarketScope::TABLE))));
    }

    public function test_a_limited_shop_still_signs_in_there_and_an_unknown_token_is_the_controllers_to_refuse(): void
    {
        $this->grantSaudiAlone();

        $this->assertNotSame(self::REFUSED, $this->codesOf($this->legacySellerApi('post', 'auth/login', ['email' => 'nobody@example.test'])));
        $this->assertNotSame(self::REFUSED, $this->codesOf($this->legacySellerApi('get', 'orders/list', token: 'a-token-of-nobody-that-is-longer-than-thirty-characters')));
    }

    /** @return list<int> */
    private function ordersListed(): array
    {
        $answer = $this->legacySellerApi('get', 'orders/list');
        $this->assertSame(200, $answer->status());

        return array_column((array) $answer->json(), 'id');
    }

    /** @return list<string> the routes behind the door that answered this shop anything but the refusal, or wrote */
    private function routesThatDoNotRefuse(): array
    {
        $wrote = 0;
        DB::listen(static function ($query) use (&$wrote): void {
            $wrote += preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql);
        });
        $answered = [];
        $asked = 0;

        foreach ($this->routesUnder(self::LEGACY) as $route) {
            if ($this->isBeforeTheDoor($route)) {
                continue;
            }

            $asked++;
            $uri = substr((string) preg_replace('/\{[^}]+\}/', '1', $route->uri()), strlen(self::LEGACY) + 1);
            $answer = $this->legacySellerApi($route->methods()[0], $uri, ['id' => 101, 'order_id' => 101]);

            if ($answer->status() !== 403 || array_keys((array) $answer->json()) !== ['errors'] || $this->codesOf($answer) !== self::REFUSED) {
                $answered[] = $this->nameOf($route) . ' answered ' . $answer->status();
            }
        }

        $this->assertSame(self::LEGACY_ROUTES - self::OPEN_ROUTES, $asked);
        $this->assertSame(0, $wrote, 'a refused request wrote');

        return $answered;
    }

    /** @return list<string> */
    private function codesOf(TestResponse $answer): array
    {
        return array_column((array) $answer->json('errors'), 'code');
    }

    /**
     * Why a limited shop is refused here rather than narrowed, stated as a fact about the handlers rather than as an argument: the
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

    /** The write the old API was the sharpest hole for: the same token, the same order, both versions. */
    public function test_neither_version_marks_an_ungranted_markets_order_paid(): void
    {
        $this->grantSaudiAlone();
        DB::table('orders')->where('id', self::ORDER_OUTSIDE)->update(['order_status' => self::DELIVERED_SO_THE_WRITE_IS_OTHERWISE_ALLOWED]);
        $write = ['order_id' => self::ORDER_OUTSIDE, 'id' => self::ORDER_OUTSIDE, 'payment_status' => 'paid'];

        $this->assertSame(404, $this->sellerApi('post', 'orders/update-payment-status', $write)->status());
        $this->assertSame(403, $this->legacySellerApi('post', 'orders/update-payment-status', $write)->status());
        $this->assertSame('unpaid', DB::table('orders')->where('id', self::ORDER_OUTSIDE)->value('payment_status'));

        DB::table(SellerMarketScope::TABLE)->delete();
        $this->legacySellerApi('post', 'orders/update-payment-status', $write);
        $this->assertSame('paid', DB::table('orders')->where('id', self::ORDER_OUTSIDE)->value('payment_status'), 'nothing but the grant stood in its way');
    }
}
