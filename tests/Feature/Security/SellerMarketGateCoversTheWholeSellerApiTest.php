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
 * Asked here, and the answer is recorded rather than asserted hopefully: **21 authenticated seller routes carry no market gate.** One is
 * deliberate and documented in the route file itself (signing out: being unable to see anything must never stop a seller handing their
 * credential back). Nineteen are the AI writing helpers of `Modules/AI`, which take text and images from the request and read no market's
 * rows. **The twenty-first is `GET api/v3/seller/get-vat-tax-report-list`, and it reads money.** It is the same shape of leak the refund
 * decision had before PR 150 closed it, one module along: `VendorTaxReportController::vendorWiseTaxes` narrows by `shop_id` and by
 * nothing else, so a token granted Saudi Arabia alone is answered the tax figures of EVERY market's delivered orders of that shop.
 *
 * So the second group below is a CHARACTERIZATION of what the server does today, with each assertion's reason saying what it should do
 * instead. It is not a fix: putting the gate on that route changes which requests are refused, and the refusal of a report a seller may
 * be reading today is a decision for the owner and not for a test author. The reproducer is here so that the decision can be taken on a
 * measured figure rather than on a reading.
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
        'GET|HEAD api/v3/seller/get-vat-tax-report-list' => 'DEFECT, recorded by the second group of this file: it reads the tax figures of every market\'s orders of the shop',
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

    // ---- the defect, driven ------------------------------------------------------------------------------------------------------

    /**
     * The control, so that what the next test records is a figure and not an empty answer: a token granted Saudi Arabia alone is
     * answered its own market's tax.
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
     * **THE DEFECT, as the server behaves today.** Asserted as it is, with the reason saying what it should be, because changing which
     * requests are refused is the owner's decision; this file exists so that the decision rests on a measured figure.
     */
    public function test_the_vat_report_also_answers_the_tax_of_a_market_the_token_was_not_granted(): void
    {
        $this->theShopSoldInTwoMarkets();
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');

        $answer = $this->sellerApi('get', self::VAT_REPORT);

        $answer->assertStatus(200);
        $this->assertStringContainsString(
            (string) (int) self::TAX_ON_AN_EMIRATES_ORDER,
            $answer->getContent(),
            'RECORDED, NOT WANTED: the VAT report answers the tax of an order of a market this token was not granted. The orders list '
            . 'refuses that order with 404 and the refund family refuses its refund with 404; this report narrows by shop_id alone. What '
            . 'it should answer is the granted markets only, which needs the market gate on the route and the bound inside the query.',
        );
    }

    /** And the header that every other surface refuses is accepted here, which is the gate's absence seen from the request's side. */
    public function test_a_market_outside_the_grant_is_not_refused_on_the_vat_report(): void
    {
        $this->theShopSoldInTwoMarkets();
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');

        $answer = $this->withHeaders([
            'Authorization' => 'Bearer ' . self::SELLER_TOKEN,
            'Accept' => 'application/json',
            StorefrontResolver::HEADER => self::UNGRANTED_MARKET,
        ])->json('get', '/api/v3/seller/' . self::VAT_REPORT);

        $this->assertSame(
            200,
            $answer->status(),
            'RECORDED, NOT WANTED: every surface SellerMarketScopeTest names answers 403 with a market_scope refusal to this header. '
            . 'This route answers it, because the gate that produces that refusal is not on it.',
        );
        $this->assertNull($answer->json('errors'), 'and it carries no refusal at all');
    }

    /** The field is the header's twin everywhere else, and is accepted here too. */
    public function test_the_request_field_is_not_refused_on_the_vat_report_either(): void
    {
        $this->theShopSoldInTwoMarkets();
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');

        $answer = $this->sellerApi('get', self::VAT_REPORT . '?' . SellerMarketScope::REQUEST_FIELD . '=' . self::UNGRANTED_MARKET);

        $this->assertSame(200, $answer->status(), 'RECORDED, NOT WANTED: the field is refused on every surface the matrix names');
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
    private function theShopSoldInTwoMarkets(): void
    {
        // The report's own constructor runs `SET sql_mode=(SELECT REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''))`, which SQLite refuses
        // as a syntax error before the handler is reached at all. So the driven half of this file is a real-engine question: on SQLite it
        // would record a 500 that says nothing about the market bound.
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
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
