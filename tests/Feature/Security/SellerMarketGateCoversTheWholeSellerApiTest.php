<?php

namespace Tests\Feature\Security;

use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * K-09.2, the half a matrix of surfaces cannot give: NO AUTHENTICATED SELLER ROUTE ESCAPES THE MARKET GATE.
 *
 * `SellerMarketScopeTest` asks fourteen named surfaces and gets fourteen 403s with nothing but `errors` in the body, in both directions
 * (the header and the request field). That is the right test and it has a blind spot of its own shape: a route it does not name is a
 * route nobody asked. The gate is declared on two route GROUPS, so whether it covers the API is a question about the routing table and
 * not about any one handler.
 *
 * Asked here, and the answer is a census rather than a hope: **20 authenticated seller routes carry no market gate.** One is deliberate and
 * documented in the route file itself (signing out: being unable to see anything must never stop a seller handing their credential back).
 * The other nineteen are the AI writing helpers of `Modules/AI`, which take text and images from the request and read no market's rows.
 *
 * **And the half this file could not see until ROUND 20: NINE ROUTES REACH THIS API WITH NO CREDENTIAL AT ALL.** The census above reads
 * the routes that carry the token gate and asks whether they also carry the market gate; a route with no token gate is skipped by it,
 * because there is no principal for a market gate to read, and skipped again by the count -- so it was measured by nothing. That is how
 * `GET api/v3/seller/products/barcode/sheet` lived through the whole market-bound programme: a signed link the app hands the phone's
 * browser, reading a product by the shop clause alone, named by no census and caught only by the source ratchet in
 * `Tests\Unit\Architecture\TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest`. `WITHOUT_A_SELLER_CREDENTIAL` now names all
 * nine with what authorises each in a credential's place, and the last case states the partition: the routes inside the gate, plus the
 * named exceptions to it, plus the credential-less doors, ARE the routing table. There is no fourth place for a route to sit unasked.
 *
 * **There was a twenty-first, and it read money.** `GET api/v3/seller/get-vat-tax-report-list` carried the token gate and not the market
 * gate, and `VendorTaxReportController::vendorWiseTaxes` narrowed by `shop_id` and by nothing else -- so a token granted Saudi Arabia alone
 * was answered the tax figures of EVERY market's delivered orders of that shop. The same shape of leak the refund decision had before
 * PR 150 closed it, one module along, and missed for the same reason: `SellerMarketScopeTest` asks fourteen named surfaces, and a route it
 * does not name is a route nobody asked.
 *
 * **It is closed, and the second group below now asserts the closed state.** The gate is on the route and the bound is in the query,
 * through `SellerMarketScope::narrowByOrder()` -- the helper the order list uses, because an `order_transactions` row carries no market of
 * its own. Both halves had to land together and the first case here is what keeps them together: taking the gate off the route fails it by
 * name. What a seller is shown moves only where the market switch is ON and the grant table exists; on a platform that has not turned
 * markets on, `narrowByOrder()` hands back the builder untouched and the report answers exactly what it answered before.
 */
class SellerMarketGateCoversTheWholeSellerApiTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use BuildsTaxModuleWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    private const AUTH_GATE = 'seller_api_auth';

    /** The one prefix this census reads. The file's name claims the whole seller API, so the claim is settled below and not assumed. */
    private const READ_HERE = 'api/v3/seller';

    /**
     * The seller API prefixes this census does NOT read, each with what accounts for it instead.
     *
     * Without this the file's name is false: `sellerApiRoutes()` reads one prefix of three, and a surface it never looks at cannot be
     * said by it to be gated or ungated. A fourth prefix -- an `api/v4/seller`, a `sellers`, a renamed group -- fails the case below
     * naming itself, which is the point: a new seller API version is a market-scope decision before it is a routing decision.
     *
     * @var array<string, string>
     */
    private const THE_PREFIXES_THIS_CENSUS_DOES_NOT_READ = [
        'api/v1/seller' => 'public shop pages a shopper browses: no seller credential on them, and they already pass through VaryByStorefront',
        'api/v2/seller' => 'the legacy seller API, ungated whole and not gateable by middleware alone -- recorded, counted and reproduced by TheLegacySellerApiIsOutsideTheMarketGateTest',
    ];

    private const MARKET_GATE = 'seller_market';

    /**
     * Every authenticated seller route that carries no market gate, as the table reads today, with why each one is here.
     *
     * A route added to this API appears in neither list and the first test below fails naming it, which is the point: the next person to
     * add a seller route decides whether it is market-scoped, instead of the decision being made by whichever group they happened to
     * paste it into.
     *
     * @var array<string, string>
     */
    private const OUTSIDE_THE_GATE = [
        'POST api/v3/seller/auth/logout' => 'deliberate, and said so in the route file: being unable to see anything must never be a reason a seller cannot give their credential back',
        'POST api/v3/seller/product/title-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/product/description-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/product/general-setup-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/product/price-others-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/product/seo-section-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/product/variation-setup-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/product/analyze-image-auto-fill' => 'AI helper: reads the images in the request',
        'POST api/v3/seller/product/generate-title-suggestions' => 'AI helper: writes text from the request',
        'GET|HEAD api/v3/seller/product/generate-limit-check' => 'AI helper: answers the shop\'s own quota, which is not per market',
        'POST api/v3/seller/auction/product/title-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/auction/product/description-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/auction/product/general-setup-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/auction/product/shipping-policy-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/auction/product/auction-info-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/auction/product/seo-section-auto-fill' => 'AI helper: writes text from the request',
        'POST api/v3/seller/auction/product/analyze-image-auto-fill' => 'AI helper: reads the images in the request',
        'POST api/v3/seller/auction/product/generate-title-suggestions' => 'AI helper: writes text from the request',
        'POST api/v3/seller/auction/product/setup-auto-fill' => 'AI helper: writes text from the request',
        'GET|HEAD api/v3/seller/auction/product/generate-limit-check' => 'AI helper: answers the shop\'s own quota, which is not per market',
    ];

    /**
     * Every route of this API that reaches it with NO seller credential at all, with what authorises it in place of one.
     *
     * Without this list such a route is counted NOWHERE. Both cases above read the routes that carry the TOKEN gate and ask whether they
     * also carry the market gate; a route that carries no token gate is skipped by each of them, by the same `continue`, and skipped
     * again by the count below. That is not a hypothetical: `GET api/v3/seller/products/barcode/sheet` sat in that blind spot through
     * the whole market-bound programme, reading a product by the shop clause alone, and the one file in the tree that named it was the
     * ratchet in `Tests\Unit\Architecture\TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest`.
     *
     * A route that reaches a seller API with no credential is a decision about who may knock, so each is named here with what stands in a
     * credential's place: a login throttle, a signature, or nothing but the API group's flood ceiling because the route is the door
     * itself.
     *
     * @var array<string, string>
     */
    private const WITHOUT_A_SELLER_CREDENTIAL = [
        'POST api/v3/seller/auth/login' => 'the door: it is how a credential is got. Paced by `throttle:auth`, three attempts a minute per source address by default (`auth_attempts_per_minute`)',
        'POST api/v3/seller/auth/forgot-password' => 'the door: asks for a reset code. `throttle:auth`',
        'POST api/v3/seller/auth/verify-otp' => 'the door: spends a reset code. `throttle:auth`',
        'PUT api/v3/seller/auth/reset-password' => 'the door: sets a password from a verified code. `throttle:auth`',
        'POST api/v3/seller/auth/firebase-auth-token-store' => 'the door: hands over a Firebase token to be exchanged. `throttle:auth`',
        'POST api/v3/seller/auth/firebase-auth-verify' => 'the door: exchanges that token for a credential. `throttle:auth`',
        'POST api/v3/seller/auth/check-vendor-exist-info' => 'the door: answers whether an account exists, which has to be answerable before anyone can sign in. `throttle:auth`',
        'POST api/v3/seller/registration' => 'the door that CREATES a shop. It carried no throttle of its own until ROUND 20 -- the API group\'s own flood ceiling, 3,000 a minute per client by default, was all that paced it, where the website\'s own seller registration and the customer\'s both sit inside `throttle:auth` -- and now carries `throttle:auth` too, driven in SellerRegistrationGatesTest',
        'GET|HEAD api/v3/seller/products/barcode/sheet' => 'a link the app hands to the phone\'s browser, which holds no token: `signed:relative` is the credential, it names the seller and the product and dies in ten minutes (`ProductBarcodeSheetService::LINK_LIFETIME_IN_MINUTES`), and because nothing can bind a principal here the handler narrows the read to the SHOP\'s own grant through `SellerMarketScope::narrowQueryToTheShopGrant()`',
    ];

    private const VAT_REPORT = 'get-vat-tax-report-list';

    private const TAX_ON_A_SAUDI_ORDER = 15.0;

    private const TAX_ON_AN_EMIRATES_ORDER = 777.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheSellerLedger();
    }

    protected function tearDown(): void
    {
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    // ---- the routing table -------------------------------------------------------------------------------------------------------

    /**
     * The census's own reach, asserted before anything it measures is believed: every seller API prefix the table serves is either the
     * one read here or one named above with what covers it.
     */
    public function test_every_seller_api_prefix_is_either_read_here_or_named_with_what_covers_it(): void
    {
        $served = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (preg_match('#^api/v\\d+/[^/]*seller[^/]*#', $route->uri(), $found) === 1) {
                $served[$found[0]] = true;
            }
        }

        $served = array_keys($served);
        sort($served);

        $accounted = [self::READ_HERE, ...array_keys(self::THE_PREFIXES_THIS_CENSUS_DOES_NOT_READ)];
        sort($accounted);

        $this->assertSame(
            $accounted,
            $served,
            'a seller API prefix exists that this file neither reads nor names. Decide whether its routes are market-scoped, gate them '
            . 'or record why not, and only then add the prefix here -- adding it first makes this file say it is covered when it is not.',
        );
    }

    public function test_every_authenticated_seller_route_carries_the_market_gate_or_is_a_named_exception(): void
    {
        $unguarded = [];

        foreach ($this->sellerApiRoutes() as $route) {
            $declared = $this->middlewareOf($route);

            if (!in_array(self::AUTH_GATE, $declared, true) || in_array(self::MARKET_GATE, $declared, true)) {
                continue;
            }

            $unguarded[] = implode('|', $route->methods()) . ' ' . $route->uri();
        }

        sort($unguarded);
        $named = array_keys(self::OUTSIDE_THE_GATE);
        sort($named);

        $this->assertSame(
            $named,
            $unguarded,
            'A seller route that carries the token gate and not the market gate is a route a token granted one market can use in every '
            . 'market. Each one above is either new -- decide whether it is market-scoped and add the gate, or name it here with the '
            . 'reason -- or has been given the gate, in which case take it out of OUTSIDE_THE_GATE.',
        );
    }

    /** A gate with no principal to read is no gate: the market middleware is never declared where the token middleware is not. */
    public function test_the_market_gate_is_never_declared_without_the_token_gate(): void
    {
        $withoutAPrincipal = [];

        foreach ($this->sellerApiRoutes() as $route) {
            $declared = $this->middlewareOf($route);

            if (in_array(self::MARKET_GATE, $declared, true) && !in_array(self::AUTH_GATE, $declared, true)) {
                $withoutAPrincipal[] = $route->uri();
            }
        }

        $this->assertSame([], $withoutAPrincipal, 'the market gate reads the principal the token gate puts on the request');
    }

    /** The count is recorded so that the gate's reach cannot shrink quietly: a group that loses the gate takes dozens of routes with it. */
    public function test_most_of_the_seller_api_is_inside_the_gate(): void
    {
        $inside = 0;
        $authenticated = 0;

        foreach ($this->sellerApiRoutes() as $route) {
            $declared = $this->middlewareOf($route);

            if (!in_array(self::AUTH_GATE, $declared, true)) {
                continue;
            }

            $authenticated++;
            $inside += in_array(self::MARKET_GATE, $declared, true) ? 1 : 0;
        }

        $this->assertGreaterThan(200, $authenticated, 'the seller API has shrunk unrecognisably; read the table before trusting this file');
        $this->assertSame($authenticated - count(self::OUTSIDE_THE_GATE), $inside, 'the routes inside the gate are all of them but the named exceptions');
    }

    /**
     * The other half of the census, and the half that was missing: a route carrying no token gate is skipped by both cases above, so
     * until this one existed it was measured by nothing at all.
     */
    public function test_every_seller_route_with_no_credential_is_named_with_what_authorises_it_instead(): void
    {
        $withoutACredential = [];

        foreach ($this->sellerApiRoutes() as $route) {
            if (in_array(self::AUTH_GATE, $this->middlewareOf($route), true)) {
                continue;
            }

            $withoutACredential[] = implode('|', $route->methods()) . ' ' . $route->uri();
        }

        sort($withoutACredential);
        $named = array_keys(self::WITHOUT_A_SELLER_CREDENTIAL);
        sort($named);

        $this->assertSame(
            $named,
            $withoutACredential,
            'a route reaches this seller API with no credential and is named nowhere. It is answered to anyone who can reach the host, '
            . 'so decide what authorises it -- a signature, a login throttle, or the token gate it should have carried -- and record it '
            . 'in WITHOUT_A_SELLER_CREDENTIAL with that reason. One that reads a seller\'s rows cannot be given the market gate, '
            . 'because nothing binds a principal without the token gate: it narrows by the SHOP\'s own grant instead, the way the '
            . 'barcode sheet does.',
        );
    }

    /**
     * The partition, so that "counted nowhere" cannot be reached again: the size of this API is the routes inside the market gate, plus
     * the named exceptions that carry a token and no market, plus the named routes that carry no credential -- and nothing else.
     */
    public function test_every_route_of_this_api_is_counted_by_one_of_the_three_lists(): void
    {
        $routes = $this->sellerApiRoutes();
        $inside = 0;

        foreach ($routes as $route) {
            $declared = $this->middlewareOf($route);

            $inside += in_array(self::AUTH_GATE, $declared, true) && in_array(self::MARKET_GATE, $declared, true) ? 1 : 0;
        }

        $this->assertSame(
            count($routes),
            $inside + count(self::OUTSIDE_THE_GATE) + count(self::WITHOUT_A_SELLER_CREDENTIAL),
            'the three lists no longer account for every route of this API. A route is inside the market gate, or named in '
            . 'OUTSIDE_THE_GATE with why it carries a token and no market, or named in WITHOUT_A_SELLER_CREDENTIAL with what authorises '
            . 'it instead; there is no fourth place for one to sit, and a route in none of them is a route no test is asking about.',
        );
    }

    // ---- the bound, driven -------------------------------------------------------------------------------------------------------

    /**
     * The control, so that the next test's silence is a bound and not an empty answer: a token granted Saudi Arabia alone is answered its
     * own market's tax.
     */
    public function test_the_vat_report_answers_the_granted_markets_tax(): void
    {
        $this->theShopSoldInTwoMarkets();
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');

        $answer = $this->sellerApi('get', self::VAT_REPORT);

        $answer->assertStatus(200);
        $this->assertStringContainsString((string) (int) self::TAX_ON_A_SAUDI_ORDER, $answer->getContent(), 'the granted market\'s own tax is answered');
    }

    /**
     * **THE BOUND.** The tax of an order sold in a market this token was not granted is not in the answer, and neither is it in the
     * totals: `total_tax` is the granted market's figure alone.
     *
     * Both are asserted because the report answers the same money twice -- once per transaction and once as a sum -- and a bound applied
     * to the list while the total was computed from an unbounded query would read as fixed in the rows and leak in the heading.
     */
    public function test_the_vat_report_does_not_answer_the_tax_of_a_market_the_token_was_not_granted(): void
    {
        $this->theShopSoldInTwoMarkets();
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');

        $answer = $this->sellerApi('get', self::VAT_REPORT);

        $answer->assertStatus(200);
        $this->assertStringNotContainsString(
            (string) (int) self::TAX_ON_AN_EMIRATES_ORDER,
            $answer->getContent(),
            'the VAT report must not answer the tax of an order of a market this token was not granted: the orders list refuses that '
            . 'order with 404 and the refund family refuses its refund with 404',
        );
        $this->assertEquals(self::TAX_ON_A_SAUDI_ORDER, $answer->json('total_tax'), 'and the total is the granted market\'s alone');
        $this->assertSame(1, $answer->json('total_orders'), 'counted over the same bounded set');
    }

    /**
     * **The safety claim of this change, asserted and not asserted of itself.** With the market switch OFF -- which is every platform
     * that has not turned the six-market programme on, including the Saudi one in service today -- the report answers BOTH markets' tax,
     * exactly as it did before the gate and the bound existed.
     *
     * This is the case that says the change is dormant. `narrowByOrder()` hands back the builder untouched when the request carries no
     * grant, and the gate refuses nothing when `SellerMarketScope::enabled()` is false, so no seller is shown a smaller total until
     * somebody turns markets on and grants a market. Without this case "it is dormant" is a sentence in a commit message; with it, it is
     * a figure.
     */
    public function test_with_the_market_switch_off_the_report_answers_what_it_always_answered(): void
    {
        $this->theShopSoldInTwoMarkets();

        $answer = $this->sellerApi('get', self::VAT_REPORT);

        $answer->assertStatus(200);
        $this->assertStringContainsString((string) (int) self::TAX_ON_A_SAUDI_ORDER, $answer->getContent(), 'the Saudi tax is answered');
        $this->assertStringContainsString(
            (string) (int) self::TAX_ON_AN_EMIRATES_ORDER,
            $answer->getContent(),
            'and so is the Emirati one, because nothing narrows a request that holds no grant',
        );
        $this->assertEquals(
            self::TAX_ON_A_SAUDI_ORDER + self::TAX_ON_AN_EMIRATES_ORDER,
            $answer->json('total_tax'),
            'the total is both markets, as it was before this change',
        );
    }

    /**
     * The header every other surface refuses is refused here too, which is the gate seen from the request's side.
     *
     * No engine skip on this pair: the refusal comes from the middleware, so the request never reaches the report's constructor and the
     * `SET sql_mode` statement that only MySQL and MariaDB understand. That is a property of the fix and not an accident -- before the
     * gate was on the route, these two cases could only be driven on a real engine.
     */
    public function test_a_market_outside_the_grant_is_refused_on_the_vat_report(): void
    {
        $this->theShopSoldInTwoMarkets(needsTheReportsEngine: false);
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');

        $answer = $this->withHeaders([
            'Authorization' => 'Bearer ' . self::SELLER_TOKEN,
            'Accept' => 'application/json',
            StorefrontResolver::HEADER => self::UNGRANTED_MARKET,
        ])->json('get', '/api/v3/seller/' . self::VAT_REPORT);

        $this->assertSame(403, $answer->status(), 'every surface SellerMarketScopeTest names answers 403 to this header, and so does this one');
        $this->assertSame('market_scope', $answer->json('errors.0.code'), 'with the same refusal code and nothing else in the body');
    }

    /** The field is the header's twin everywhere else, and is refused here too. */
    public function test_the_request_field_is_refused_on_the_vat_report_too(): void
    {
        $this->theShopSoldInTwoMarkets(needsTheReportsEngine: false);
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');

        $answer = $this->sellerApi('get', self::VAT_REPORT . '?' . SellerMarketScope::REQUEST_FIELD . '=' . self::UNGRANTED_MARKET);

        $this->assertSame(403, $answer->status(), 'the field is refused on every surface the matrix names');
        $this->assertSame('market_scope', $answer->json('errors.0.code'));
    }

    // ---- the world ----------------------------------------------------------------------------------------------------------------

    /** @return list<RoutingRoute> every route of the seller API v3 */
    private function sellerApiRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(static fn (RoutingRoute $route): bool => str_starts_with($route->uri(), self::READ_HERE))
            ->values()
            ->all();
    }

    /**
     * The middleware a route is declared with, by alias and by class. Not `gatherMiddleware()`, which builds every controller and so
     * needs services this test has no credentials for.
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

    /**
     * One delivered order in Saudi Arabia and one in the Emirates, each with its own tax, each disbursed to the shop.
     *
     * Dated yesterday rather than on a fixed day, because the report's default window is the last seven days
     * (`apiTaxReportDateRange`): a fixed date would answer nothing a month later and the file would record an empty answer as proof.
     */
    private function theShopSoldInTwoMarkets(bool $needsTheReportsEngine = true): void
    {
        // The report's own constructor runs `SET sql_mode=(SELECT REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''))`, which SQLite refuses
        // as a syntax error before the handler is reached at all. So a case that READS the report is a real-engine question: on SQLite it
        // would record a 500 that says nothing about the market bound.
        //
        // A case that expects a REFUSAL is not: the market gate answers 403 from the middleware, so the request never reaches the
        // constructor. Those two pass `needsTheReportsEngine: false` and run on every engine, which they could not do before the gate was
        // on this route.
        if ($needsTheReportsEngine && !in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('the VAT report sets sql_mode in its constructor, which only MySQL and MariaDB understand');
        }

        $this->createTaxModuleTables();
        $this->createWhatTheVatReportReads();

        DB::table('shops')->where('id', self::SELLER)->update(['author_type' => 'vendor']);
        DB::table('orders')->whereIn('id', [101, 102])->update(['order_status' => 'delivered']);

        foreach ([101 => self::TAX_ON_A_SAUDI_ORDER, 102 => self::TAX_ON_AN_EMIRATES_ORDER] as $orderId => $tax) {
            DB::table('order_transactions')->insert([
                'seller_id' => self::SELLER, 'shop_id' => self::SELLER, 'order_id' => $orderId, 'order_amount' => 100,
                'seller_amount' => 85, 'admin_commission' => 15, 'admin_expense' => 0, 'received_by' => 'seller',
                'status' => 'disburse', 'delivery_charge' => 0, 'tax' => $tax, 'customer_id' => 1, 'seller_is' => 'seller',
                'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
            ]);
            DB::table('order_taxes')->insert([
                'tax_name' => 'VAT', 'tax_type' => 'percentage', 'tax_on' => 'basic', 'tax_rate' => 15, 'tax_amount' => $tax,
                'before_tax_amount' => 100, 'after_tax_amount' => 100 + $tax, 'tax_payer' => 'vendor', 'order_id' => $orderId,
                'order_type' => 'default_type', 'quantity' => 1, 'tax_id' => 1, 'seller_id' => self::SELLER, 'seller_type' => 'seller',
                'system_tax_setup_id' => 1, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
            ]);
        }
    }

    /** The two tables the report reads that the seller world does not build, and the column the shop lookup asks for. */
    private function createWhatTheVatReportReads(): void
    {
        if (!Schema::hasColumn('shops', 'author_type')) {
            Schema::table('shops', function (Blueprint $table): void {
                $table->string('author_type')->nullable();
            });
        }

        Schema::dropIfExists('order_transactions');
        Schema::create('order_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('seller_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->decimal('admin_expense', 24, 2)->default(0);
            $table->string('received_by')->nullable();
            $table->string('status')->nullable();
            $table->decimal('delivery_charge', 40, 20)->default(0);
            $table->decimal('tax', 40, 20)->default(0);
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('taxes');
        Schema::create('taxes', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->decimal('tax_rate', 8, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
        DB::table('taxes')->insert(['id' => 1, 'name' => 'VAT', 'tax_rate' => 15, 'is_active' => 1, 'is_default' => 1]);
    }
}
