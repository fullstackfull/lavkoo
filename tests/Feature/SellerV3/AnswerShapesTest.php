<?php

namespace Tests\Feature\SellerV3;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\Coupon;
use App\Models\DiscountAgreement;
use App\Models\OrderDiscountShare;
use App\Services\DiscountShares\DecidedBy;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\ComparesRecordedAnswerShapes;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * K-V1.3, the backend half: a change to a seller v3 ANSWER cannot be made without a red test in the same commit.
 *
 * Nothing in either repository noticed one before. `ApiSnapshotService` compares routes, methods, auth, permissions, rate limits
 * and request FIELDS, and the words response and shape do not occur in it. `ResponseShapeRecorder` learns shapes from live
 * traffic and merges them without ever comparing. And the seller app's seventeen `*_contract_test.dart` files parse payloads a
 * person captured by hand, so they notice a change to the APP's parser and never a change to the SERVER's answer.
 *
 * So each answer the seller app reads is rendered here from the test world, reduced to its SHAPE -- every key path and the type
 * at each, and not one value -- and compared against a file committed beside it. A key that is renamed, that disappears, that
 * turns from a number into a string, or that appears where the app will not look for it, is a failure that names the path.
 *
 * Shapes and not bodies on purpose. A golden body fails when a seed changes, which trains people to regenerate it without
 * reading; a golden body of this API would carry a customer's name and address into the repository; and two bodies differ in a
 * hundred places where the one that matters is the key that went away. These files are also the FIXTURES OF THE APP: they are
 * copied into the seller app, which compares the payloads its own parsers are written against with the shapes recorded here, so
 * a shape the server moved and nobody carried over is a red test there too (`test/seller_v3_answer_shapes_test.dart` and
 * `tool/sync_seller_v3_shapes.sh` in lavkooappseller).
 *
 * Regenerate deliberately, never by hand: `SELLER_V3_SHAPES_UPDATE=1 vendor/bin/phpunit tests/Feature/SellerV3`. Then read the
 * diff, carry it into the app with that script, and say in the commit which app screen reads the key that moved.
 *
 * What this does NOT claim. The world is the inferred seller world of the other seller tests, not the installation dump, so a
 * key a real column would add is not here; the answers are of a shop with a little of everything rather than of every state a
 * screen has; and a refusal shape is recorded only where the route refuses from this world. The list is the READS the app makes,
 * because a write's answer is a message and a status and the app's own handler is pinned separately
 * (`api_error_handler_body_shapes_test.dart`).
 */
class AnswerShapesTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use ComparesRecordedAnswerShapes;
    use DatabaseTransactions;
    use GrantsSellerMarkets;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const DIRECTORY = 'docs/gcc/seller-v3-shapes';

    private const UPDATE = 'SELLER_V3_SHAPES_UPDATE';

    private const CARRY_OVER = 'carry the file into lavkooappseller with tool/sync_seller_v3_shapes.sh.';

    /** The market this shop's products are in, and the one the recorded shapes were taken on. */
    private const MARKET = 'SA';

    /**
     * Every difference between the committed contract and the answer a scoped platform gives, per endpoint, and nothing else.
     *
     * An endpoint absent from here must answer the contract's own key paths exactly. These do not, and in all of them the
     * cause is the MONEY and not the switch: a market in force narrows the orders and the stock to one market, so there is one
     * currency where the recording world has several, and the several-currency mode -- which nulls each single figure and says
     * in `*_refused_because` why -- gives way to the single-currency one. The app is written for both: the refusal keys are in
     * the contract. Declared path by path so that another endpoint moving, or another path moving in one of these, is red.
     *
     * The lists were measured on SQLite. The comparison itself is engine-independent -- it is made on key paths with the
     * leaf types stripped, which is the half that belongs to the code -- but a path can still move with the DATA, because an
     * empty list and a null are one path and a populated list is another. If a real engine renders a row this world does not,
     * the difference arrives here as an undeclared one with the path named: read which engine and which row, and do not widen
     * a list to make it quiet.
     */
    private const WHAT_A_MARKET_IN_FORCE_CHANGES = [
        // The caller's own answer gains the grant: `allowed_markets` is null with the switch off and a list of the markets
        // granted with it on, and `permissions_by_market` exists only where a market can narrow what the caller may do.
        'seller-center-security-me' => [
            'gone' => ['allowed_markets'],
            'new' => ['allowed_markets.[]', 'permissions_by_market.SA.[]'],
        ],
        // The order report's TWO MODES, and the contract records only one of them. `SellerReportController::money()` answers
        // `amounts`, `payments` and `chart.values` as null plus `amounts_by_currency`, `chart_by_currency` and
        // `totals_refused_because` when the period carries more than one currency, and the single figures when it carries one
        // -- so a market in force, which narrows the orders to one market and so to one currency, gets the mode the recorded
        // file does not hold. The mode is older than this programme and every one-market shop already gets it; what is new is
        // that these two cases are the only thing in either repository guarding it.
        'seller-center-reports-orders' => [
            'gone' => [
                'amounts', 'amounts_by_currency.[].cash', 'amounts_by_currency.[].currency_code', 'amounts_by_currency.[].digital',
                'amounts_by_currency.[].due', 'amounts_by_currency.[].offline', 'amounts_by_currency.[].returned',
                'amounts_by_currency.[].settled', 'amounts_by_currency.[].total', 'amounts_by_currency.[].wallet', 'chart.values',
                'chart_by_currency.[].currency_code', 'chart_by_currency.[].values.[]', 'payments', 'totals_refused_because',
            ],
            'new' => [
                'amounts.due', 'amounts.settled', 'chart.values.[]', 'payments.cash', 'payments.digital', 'payments.offline',
                'payments.returned', 'payments.total', 'payments.wallet',
            ],
        ],
        // Whoever is held to some markets is told which currency every figure is in, whatever the setting for a shop's own revenue says,
        // because a shop that names its markets sells in more than one. Both are additions beside keys the app already reads.
        'seller-center-statement' => ['gone' => [], 'new' => ['entries.[].currency_code']],
        'seller-center-control-tower-briefing' => [
            'gone' => [],
            'new' => [
                'previous_day.currency_code', 'previous_day.revenue_by_currency.[].currency_code', 'previous_day.revenue_by_currency.[].revenue',
                'today.currency_code', 'today.revenue_by_currency.[].currency_code', 'today.revenue_by_currency.[].revenue',
            ],
        ],
        // The stock overview is purely additive: nothing the app reads goes, and a scoped platform adds the per-market counts,
        // the combined ones and the stock value per currency with its own refusal key.
        'seller-center-inventory-overview' => [
            'gone' => [],
            'new' => [
                'by_market.[].out_of_stock', 'by_market.[].products', 'by_market.[].running_low', 'by_market.[].storefront_country',
                'by_market.[].units_on_hand', 'combined_counts.out_of_stock', 'combined_counts.products', 'combined_counts.running_low',
                'combined_counts.units_on_hand', 'stock_value_by_currency.[].currency_code', 'stock_value_by_currency.[].stock_value',
                'stock_value_combined.stock_value', 'stock_value_refused_because',
            ],
        ],
    ];

    /** The one case the shop has sold something for: see sellSomethingForTheFigures(). */
    private const FIGURES = 'the figures of a period';

    private const PRODUCT = 955;

    private const ORDER = 101;

    private const REFUND_REQUEST = 12;

    private const RETURN_SHIPMENT = 1;

    /** A refund that has been PAID, which is the only state the column carrying how it was paid is written in. */
    private const PAID_REFUND = 13;

    /** The shipment of order 101 that a hold is recorded against, so the holds answer is a list with a row in it. */
    private const HELD_SHIPMENT = 1;

    /**
     * The hold the shipment carries. A reason reaches the seller through `translate()` (`SellerHeldShipments::ofOrder`), so a key
     * no language file knows would be written into `resources/lang` by the recording itself -- which `Tests\TestCase` restores and,
     * with `GCC_TEST_LANGUAGE_FILE_WRITES_ARE_FAILURES=1`, fails the test for. This one has a text
     * (`resources/lang/en/new-messages.php`) and is a reason the platform really records: `FulfillmentRouter` writes
     * `$money->blockedReason` into `hold_reason`, and `CheckoutCodGuard` is what produces that sentence.
     */
    private const HOLD_REASON = 'cash_on_delivery_unavailable_for_mixed_provider_cart';

    /**
     * Where inside the hour the clock is held while an answer is taken, because one leaf of one answer is sensitive
     * to it and nothing else in the suite is.
     *
     * `sla.hours_left` is `round(minutes_to_the_deadline / 60, 2)` (`SlaService::hoursUntilDeadline`) over a deadline
     * that falls ON an hour: the world dates order 101 `2026-11-01 10:00:00` and the processing window is a whole 24
     * hours, so the deadline is `2026-11-02 10:00:00`. The value is therefore a WHOLE NUMBER whenever the clock is
     * within eighteen seconds of an hour boundary -- and `json_encode` writes a whole float without its fraction, so
     * the leaf a device receives is `int` for about 36 seconds of every hour and `float` for the other 59.4 minutes.
     *
     * That is what reddened PR 183's `Strict-mode tests, MariaDB 11.4.2` on `9449798e`:
     * `-'sla.hours_left: float' +'sla.hours_left: int'`, in a branch whose diff is a rate limiter and touches no SLA
     * code. Any branch would have taken it, at random, roughly once every hundred runs.
     *
     * Held to an offset INSIDE the hour the suite really runs in, and not to an absolute date, so the only part of
     * the clock that stops moving is the part this contract is sensitive to: the age of a seed, a token window and a
     * market window are all where they were. 23 minutes and 7 seconds past the hour divides into no whole number of
     * hours, so the recorded `float` is a property of the fixture rather than of the moment the job started.
     *
     * It does NOT make `float` true of every value production can answer: an order placed exactly a whole number of
     * hours before the clock answers `int`, which is the server's real behaviour and is pinned by
     * `TheSlaCountdownIsWholeOrFractionalByValueTest` beside this file. The seller app survives both because
     * `OrderBreakdownModel._double` widens any `num`; a reader written against `as double` would throw on the int.
     */
    private const MINUTES_PAST_THE_HOUR = 23;

    private const SECONDS_PAST_THE_MINUTE = 7;

    protected function setUp(): void
    {
        parent::setUp();

        // Before the world is built, which is the order the lifecycle-screen failure of 2026-12-03 taught: a fixture
        // dated relative to `now()` and a clock moved afterwards are two different moments. The year is that of the orders of the world:
        // the reports are read for "this year", and answer nothing about them once it has turned.
        $this->travelTo(now()->setDate(2026, 12, 3)->startOfHour()
            ->addMinutes(self::MINUTES_PAST_THE_HOUR)
            ->addSeconds(self::SECONDS_PAST_THE_MINUTE));

        $this->buildSellerMarketWorld();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->giveOrdersTheColumnsTheAnswerCarries();
        $this->giveUsersTheColumnsTheAnswerCarries();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheSellerLedger();
        $this->createTheCommissionLedger();
        $this->createTheDigitalCatalogueTables();
        $this->createTheSellerCentreTables();
        $this->createWhatTheStockAndPayoutScreensRead();
        $this->createWhatTheHeldShipmentScreenReads();

        $this->insertSellerProduct(id: self::PRODUCT, sellerId: self::SELLER, market: 'SA', stock: 5, unitPrice: 10);
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'SAR', credit: 300, debit: 0);
        $this->insertRefundRequest(id: self::REFUND_REQUEST, orderId: self::ORDER, productId: self::PRODUCT, amount: 50);
        $this->insertRefundRequest(
            id: self::PAID_REFUND,
            orderId: self::ORDER,
            productId: self::PRODUCT,
            amount: 25,
            paymentInfo: 'Paid back to the customer by bank transfer, reference TRF-99812',
        );
        $this->insertReturnShipment(id: self::RETURN_SHIPMENT, sellerId: self::SELLER, orderId: self::ORDER, productId: self::PRODUCT);
        $this->recordOneStockMovement();
        $this->recordWhatTheOrderEarnedTheSeller();
        $this->holdTheOrdersShipment();
        $this->giveTheOrdersTheirAddressCopies();
        $this->payTheOrderOffline(orderId: self::ORDER);
        $this->fillTheListsThatWouldOtherwiseBeEmpty();
        $this->answerAnOfferOfThePlatform();

        if ($this->dataName() === self::FIGURES) {
            $this->sellSomethingForTheFigures();
        }
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        $this->dropTheSellerCentreTables();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /**
     * Every seller v3 read the app makes that this world can render, each with the name of the file its shape lives in.
     *
     * A route added to the seller API is NOT added here by itself, which is the honest limit of this file: `SellerApiPermissionGateTest`
     * walks the routing table and so asks the question of every route there is, and this one asks a sharper question of a named list.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: array<string, mixed>}>
     */
    public static function everyAnswerTheAppReads(): array
    {
        $get = static fn (string $name, string $uri, array $payload = []): array => [$name, 'get', $uri, $payload];

        return [
            'the order list' => ['order-list', 'post', 'orders/list', ['limit' => 10, 'offset' => 1]],
            'one order' => $get('order-detail', 'orders/' . self::ORDER),
            'what one order is made of' => $get('order-breakdown', 'orders/' . self::ORDER . '/breakdown'),
            'why a shipment has not left' => $get('order-shipment-holds', 'orders/' . self::ORDER . '/shipment-holds'),
            'the refund list' => $get('refund-list', 'refund/list'),
            'one refund' => $get('refund-single-item', 'refund/single-item', ['id' => self::REFUND_REQUEST]),
            'the shop overview' => $get('seller-center-overview', 'seller-center/overview'),
            'the payout screen' => $get('seller-center-payouts', 'seller-center/payouts'),
            'the account, line by line' => $get('seller-center-statement', 'seller-center/statement'),
            'the returns list' => $get('seller-center-returns', 'seller-center/returns'),
            'one return' => $get('seller-center-return', 'seller-center/returns/' . self::RETURN_SHIPMENT),
            'who the caller is and what they may do' => $get('seller-center-security-me', 'seller-center/security/me'),
            'the shop audit trail' => $get('seller-center-security-audit', 'seller-center/security/audit'),
            'the order report' => $get('seller-center-reports-orders', 'seller-center/reports/orders'),
            'the product report' => $get('seller-center-reports-products', 'seller-center/reports/products'),
            'the stock report' => $get('seller-center-reports-stock', 'seller-center/reports/stock'),
            self::FIGURES => $get('seller-center-figures', 'seller-center/figures?period=custom_date&from=2026-11-01&to=2026-11-30'),
            'the bulk jobs' => $get('seller-center-bulk-jobs', 'seller-center/bulk-jobs'),
            'one bulk job' => $get('seller-center-bulk-job', 'seller-center/bulk-jobs/1'),
            'the automation rules' => $get('seller-center-automation-rules', 'seller-center/automation/rules'),
            'the stock shelves' => $get('seller-center-inventory-warehouses', 'seller-center/inventory/warehouses'),
            'what an automation rule can be made of' => $get('seller-center-automation-catalogue', 'seller-center/automation/catalogue'),
            'the shop reconciliation' => $get('seller-center-finance-reconciliation', 'seller-center/finance/reconciliation'),
            'the price floor' => $get('seller-center-finance-pricing-policy', 'seller-center/finance/pricing-policy'),
            'the daily briefing' => $get('seller-center-control-tower-briefing', 'seller-center/control-tower/briefing'),
            'what needs attention' => $get('seller-center-action-center', 'seller-center/action-center'),
            'the stock movements' => $get('seller-center-inventory-movements', 'seller-center/inventory/movements'),
            'the stock overview' => $get('seller-center-inventory-overview', 'seller-center/inventory/overview'),
            'the brand claims' => $get('seller-center-brand-claims', 'seller-center/brand-claims'),
            'the markets the seller may work in' => $get('seller-center-markets', 'seller-center/markets'),
            'the till catalogue' => $get('pos-product-list', 'pos/product-list?limit=10&offset=1'),
            'the product list' => $get('product-list', 'products/list?limit=10&offset=1'),
            'the shop' => $get('shop-info', 'shop-info'),
            'the offers of the platform' => $get('platform-offers', 'platform-offers'),
            'what the shop answered to them' => $get('platform-offers-history', 'platform-offers/history'),
        ];
    }

    #[DataProvider('everyAnswerTheAppReads')]
    public function test_the_answer_is_the_shape_the_app_was_written_against(string $name, string $method, string $uri, array $payload): void
    {
        $this->assertAnswerIsTheRecordedShape(
            answer: $this->sellerApi($method, $uri, $payload),
            name: $name,
            endpoint: self::endpointOf(method: $method, uri: $uri),
            directory: self::DIRECTORY,
            updateVariable: self::UPDATE,
            carryOver: self::CARRY_OVER,
        );
    }

    /**
     * The same answers during the staged upgrade: market scopes ON, the shop granted the market it sells in, and the request
     * NAMING that market in the `X-Storefront` header the seller app sends.
     *
     * **This is M2-17's staged-upgrade clause from the seller side, and the contract above cannot see it.** `sellerApi()` sends
     * `Authorization` and `Accept` and nothing else, so every shape in `docs/gcc/seller-v3-shapes` is the answer to a request
     * that names no market with the scope switch off -- which is exactly what a seller build released before this programme
     * asks, and the half this file already proves. What it says nothing about is the build that DOES name one: `lavkooappseller`
     * sends `AppConstants.storefrontHeader` from its market chooser and its till cart, and during the upgrade that build and the
     * older ones are both on phones while the switch is being turned on market by market. So all three states are compared
     * against the SAME committed files: the recorded one, the new build's, and an old build's with the switch on.
     *
     * Each compares and never records (`record: false`): a regeneration run drives all three, and without that the committed
     * contract would be whichever ran last, which is a comparison of an answer with itself.
     */
    #[DataProvider('everyAnswerTheAppReads')]
    public function test_a_seller_build_that_names_its_market_is_answered_the_same_shape(string $name, string $method, string $uri, array $payload): void
    {
        $this->openTheMarketTheShopSellsIn();

        $this->assertTheAnswerDiffersFromTheContractOnlyWhereItIsDeclaredTo(
            answer: $this->sellerApi($method, $uri, $payload, headers: [StorefrontResolver::HEADER => self::MARKET]),
            name: $name,
            uri: $uri,
        );
    }

    /**
     * And the build that has never heard of a market, asking the same questions of a platform whose scope switch is ON.
     *
     * The case above and this one are not the same question asked twice: a scoped platform decides the market of a request that
     * names none from the grant itself (`SellerMarketScope::workingMarketOf`), so an old build is served through a branch the
     * new build never reaches. An answer narrowed there -- a list that comes back empty, a key dropped because no market was
     * resolved -- is a seller app that stops working the day the switch goes on, and nothing else in either repository is
     * looking at it.
     */
    #[DataProvider('everyAnswerTheAppReads')]
    public function test_an_old_seller_build_naming_no_market_is_answered_the_same_shape_once_the_switch_is_on(string $name, string $method, string $uri, array $payload): void
    {
        $this->openTheMarketTheShopSellsIn();

        $this->assertTheAnswerDiffersFromTheContractOnlyWhereItIsDeclaredTo(
            answer: $this->sellerApi($method, $uri, $payload),
            name: $name,
            uri: $uri,
        );
    }

    /**
     * **Why the two cases above see the SAME three differences, measured rather than assumed.** The first mutation tried here --
     * `workingMarketOf()` resolving a headerless request to no market instead of the one market of the grant -- left all 98 green,
     * and that is the mutation's fault and not this file's: with a grant of ONE market `permissionsAcross()` intersects one set
     * and so equals `permissionsIn()` for that market, which makes naming it and not naming it the same request. Sharpened to
     * resolving the headerless request to a market the shop was never granted, it turns 6 red and all 6 are the old-build case.
     *
     * The comparison the two cases above make: every key path of the committed contract is still there, at the same type, and
     * every path the scoped answer adds or drops is one this file declares -- with the reason it changes.
     *
     * Path EQUALITY is the wrong assertion here and path equality is what the recorded case makes. Three of these answers change
     * body with the MONEY rather than with the switch, and a market in force means one currency, so the figures the several-
     * currency mode nulls come back filled. A subset check would let a key the app reads disappear, and equality would make the
     * file red for a documented mode. So the difference itself is the thing compared.
     */
    private function assertTheAnswerDiffersFromTheContractOnlyWhereItIsDeclaredTo(TestResponse $answer, string $name, string $uri): void
    {
        $this->assertSame(200, $answer->status(), "{$uri} must answer before its shape means anything: " . substr((string) $answer->getContent(), 0, 300));

        $recorded = json_decode((string) file_get_contents(base_path(self::DIRECTORY . '/' . $name . '.json')), true);
        $contract = $this->keysOf($recorded['shape']);
        $served = $this->keysOf($this->shapeOf($answer->json()));
        $declared = self::WHAT_A_MARKET_IN_FORCE_CHANGES[$name] ?? ['gone' => [], 'new' => []];

        $difference = ['gone' => array_values(array_diff($contract, $served)), 'new' => array_values(array_diff($served, $contract))];

        $this->assertSame(
            $declared,
            $difference,
            "the answer of {$uri} differs from the contract in a way this file does not declare: " . json_encode($difference, JSON_UNESCAPED_SLASHES)
                . '. A path under `gone` is a key the seller app reads and no longer gets, which is an app that stops working the day the'
                . ' switch goes on; a path under `new` is a key no recorded shape carries. Read which it is, then either fix the answer or'
                . ' declare the difference in WHAT_A_MARKET_IN_FORCE_CHANGES with the reason it changes.',
        );
    }

    /** The world of the two cases above: the scope switch on, and the one market this shop's products are in granted to it. */
    private function openTheMarketTheShopSellsIn(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: self::MARKET);
        $this->switchMarketScopesOn();
    }

    private static function endpointOf(string $method, string $uri): string
    {
        return strtoupper($method) . ' /api/v3/seller/' . $uri;
    }

    /** The recorded set is exactly the driven set: a file left behind by an endpoint that is gone is a shape nobody checks. */
    public function test_no_recorded_shape_belongs_to_an_endpoint_nobody_drives_any_more(): void
    {
        $driven = array_map(static fn (array $case): string => $case[0] . '.json', array_values(self::everyAnswerTheAppReads()));
        $recorded = array_values(array_diff(scandir(base_path(self::DIRECTORY)) ?: [], ['.', '..', 'MANIFEST.json', 'README.md']));

        sort($driven);
        sort($recorded);

        $this->assertSame($driven, $recorded, 'every file in ' . self::DIRECTORY . ' is driven by a case above, and every case has a file');
    }

    /**
     * The manifest the seller app checks its copy against: one digest per shape.
     *
     * Without it, the app's copy and this one could drift apart by a hand edit on either side and both suites would stay green,
     * which is the whole failure this criterion is about, one repository further along.
     */
    public function test_the_manifest_carries_the_digest_of_every_recorded_shape(): void
    {
        $file = base_path(self::DIRECTORY . '/MANIFEST.json');
        $digests = [];

        foreach (self::everyAnswerTheAppReads() as [$name]) {
            $digests[$name . '.json'] = hash_file('sha256', base_path(self::DIRECTORY . '/' . $name . '.json'));
        }

        ksort($digests);

        if (getenv(self::UPDATE)) {
            file_put_contents($file, json_encode(['files' => $digests], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }

        $this->assertFileExists($file);
        $this->assertSame(
            $digests,
            (array) json_decode((string) file_get_contents($file), true)['files'],
            'the manifest is stale: regenerate with ' . self::UPDATE . '=1 and run tool/sync_seller_v3_shapes.sh in lavkooappseller',
        );
    }

    /** The two tables the stock and payout screens read that the shared seller world does not build, because nothing had read them. */
    private function createWhatTheStockAndPayoutScreensRead(): void
    {
        foreach (['stock_movements', 'withdrawal_methods', 'warehouses'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('type', 24);
            $table->integer('qty_change');
            $table->integer('balance_after')->nullable();
            $table->string('reason', 40)->nullable();
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('created_by_type', 24)->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_default')->default(false);
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('withdrawal_methods', function (Blueprint $table) {
            $table->id();
            $table->string('method_name')->nullable();
            $table->text('method_fields')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * A row in each list an answer carries, because the SHAPE OF AN EMPTY LIST TEACHES NOTHING.
     *
     * Measured rather than assumed: with these rows absent, the recorded shape of the audit trail was two keys and of the bulk
     * jobs five, and the app's own models read 37 and 17 keys that the recording therefore said nothing about. A fixture a
     * contract cannot be checked against is a fixture that makes a green test mean less than it looks.
     */
    private function fillTheListsThatWouldOtherwiseBeEmpty(): void
    {
        $this->insertBulkJob(id: 1, sellerId: self::SELLER, productIds: [self::PRODUCT]);
        $this->insertAutomationRule(id: 1, sellerId: self::SELLER, productIds: [self::PRODUCT]);
        $this->insertAuditLine(sellerId: self::SELLER, action: 'seller.product.updated', market: 'SA');

        DB::table('warehouses')->insert([
            'id' => 1, 'seller_id' => self::SELLER, 'name' => 'Riyadh shelf', 'code' => 'RUH-1', 'address' => 'King Fahd Rd 12',
            'is_default' => 1, 'status' => 'active', 'created_by' => self::SELLER,
            'created_at' => '2026-11-01 09:00:00', 'updated_at' => '2026-11-01 09:00:00',
        ]);
    }

    /**
     * A sale that was paid and delivered and an order that did not stay sold, in the period of the figures and in the one before it.
     *
     * Only for the answer that counts them: their amounts have a fraction, which the figures must be recorded with, and which would turn the whole
     * numbers of every other answer about orders into fractions beside them. Three orders in the period before make the change a fraction too.
     */
    private function sellSomethingForTheFigures(): void
    {
        $this->teachSqliteTheDateFunctionsOfMysql();

        $orders = [
            106 => ['2026-11-02 09:30:00', 187.35, 'paid', 'delivered'],
            107 => ['2026-10-20 09:30:00', 120.5, 'paid', 'delivered'],
            108 => ['2026-11-05 11:00:00', 40.25, 'unpaid', 'returned'],
            109 => ['2026-10-21 11:00:00', 15.75, 'unpaid', 'returned'],
            110 => ['2026-10-22 11:00:00', 9.5, 'unpaid', 'canceled'],
        ];

        foreach ($orders as $id => [$orderedAt, $amount, $paid, $status]) {
            $this->insertSellerMarketOrder(id: $id, sellerId: self::SELLER, country: self::MARKET, currency: 'SAR');
            DB::table('orders')->where('id', $id)->update(['order_amount' => $amount, 'payment_status' => $paid, 'order_status' => $status, 'created_at' => $orderedAt]);
            DB::table('order_details')->where('order_id', $id)->update(['product_id' => self::PRODUCT, 'delivery_status' => $status, 'created_at' => $orderedAt]);
        }
    }

    /**
     * The shipment tables of the fulfillment feature, created by their REAL migration rather than redeclared here.
     *
     * `SellerHeldShipments::ofOrder()` reads `provider_fulfillments` and answers an empty list when the table is absent, so with
     * nothing built the holds answer was `{"holds": []}` and the four keys `ShipmentHoldModel` parses had no recorded type at all.
     * Only the tables migration is run and not `BuildsFulfillmentSchema::runFulfillmentMigrations()`, which also runs
     * `2026_11_05_100100_add_fulfillment_provider_to_products_table`: that one adds a column to `products`, and this world's product
     * row is nested in four recorded answers, so it would widen three contracts to seed one. The migration guards every table with
     * `Schema::hasTable`, so running it in each test's setUp is the same work twice and not an error.
     */
    private function createWhatTheHeldShipmentScreenReads(): void
    {
        (require database_path('migrations/2026_11_05_100000_create_provider_fulfillment_tables.php'))->up();
    }

    /**
     * One shipment of the order, held for a reason the seller can act on.
     *
     * `reference` and `idempotency_key` are both unique in the real table and are written here the way
     * `ProviderOrderDispatcher` composes them -- the order, the provider and the generation -- so the row is one the live schema
     * would accept rather than one only a test database would.
     */
    private function holdTheOrdersShipment(): void
    {
        DB::table('provider_fulfillments')->insert([
            'id' => self::HELD_SHIPMENT, 'reference' => self::ORDER . '-TP1', 'order_id' => self::ORDER, 'provider' => 'torod_point',
            'generation' => 1, 'idempotency_key' => hash('sha256', self::ORDER . '-torod_point-1'),
            'status' => FulfillmentStatus::Held->value, 'hold_reason' => self::HOLD_REASON,
            'payment_mode' => 'prepaid', 'cod_amount' => 0, 'currency' => 'SAR', 'items_total' => 100,
            'shipping_allocation' => 10, 'total_amount' => 110, 'attempts' => 1,
            'created_at' => '2026-11-01 10:05:00', 'updated_at' => '2026-11-01 10:06:00',
        ]);
    }

    /**
     * What the order earned the seller: the frozen commission of its line, and the ledger row that credit became.
     *
     * Both are what `SellerOrderBreakdownService` looks for, in the order it looks: with neither, the breakdown answered
     * `source: not_recorded` with `commission_amount`, `commissionable_amount`, `reversed_amount` and `seller_receives` all null and
     * `commission_rules` and `ledger` both empty -- so eleven keys the seller app's `OrderBreakdownModel` parses were measured
     * against nothing at all. The ledger row's reference is the ORDER LINE and not the order, because that is what the service
     * matches on (`reference_type = 'order_details'`), and an entry referencing the order itself is one no breakdown can find.
     */
    private function recordWhatTheOrderEarnedTheSeller(): void
    {
        $lineId = (int) DB::table('order_details')->where('order_id', self::ORDER)->value('id');

        $this->insertCommissionLine(
            orderId: self::ORDER,
            lineId: $lineId,
            productId: self::PRODUCT,
            sellerId: self::SELLER,
            currency: 'SAR',
            commissionableAmount: 100,
            percentage: 12.5,
        );

        $this->insertLedgerEntry(
            sellerId: self::SELLER,
            currency: 'SAR',
            credit: 87.5,
            debit: 0,
            status: 'pending',
            referenceType: 'order_details',
            referenceId: $lineId,
            description: 'Earning on order ' . self::ORDER,
            availableAt: '2026-11-15 10:00:00',
        );

        $this->recordWhoPaidForADiscountOf(lineId: $lineId);
    }

    /** A set of the platform's that the shop agreed to share, so that the breakdown names what each party paid of it. */
    private function recordWhoPaidForADiscountOf(int $lineId): void
    {
        if (!Schema::hasTable('order_discount_shares')) {
            (require database_path('migrations/2027_03_25_100000_say_who_pays_for_a_discount.php'))->up();
        }

        OrderDiscountShare::query()->create([
            'order_id' => self::ORDER, 'order_details_id' => $lineId, 'seller_id' => self::SELLER, 'seller_is' => 'seller', 'source' => DiscountTerms::SET,
            'taken_off' => OrderDiscountShare::OFF_THE_GOODS, 'asked_who_pays' => DiscountTerms::SHARED, 'who_pays' => DiscountTerms::SHARED, 'shop_percent' => 40,
            'discount' => 5.25, 'platform_amount' => 3.15, 'shop_amount' => 2.10, 'currency_code' => 'SAR',
        ]);
    }

    /** A coupon of the platform's that the shop agreed to share, beside bounds it agreed to beforehand, so the offers and their history both hold a row. */
    private function answerAnOfferOfThePlatform(): void
    {
        Schema::dropIfExists('coupons');
        Schema::create('coupons', static function (Blueprint $table): void {
            $table->id();
            $table->string('added_by');
            $table->string('coupon_type');
            $table->string('coupon_bearer');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('title');
            $table->string('code');
            $table->date('start_date');
            $table->date('expire_date');
            $table->decimal('min_purchase', 40, 20)->default(0);
            $table->decimal('max_discount', 40, 20)->default(0);
            $table->decimal('discount', 40, 20)->default(0);
            $table->string('discount_type');
            $table->integer('limit')->nullable();
            $table->integer('status');
            $table->decimal('shop_share_percent', 5, 2)->nullable();
            $table->timestamps();
        });
        $coupon = Coupon::query()->create([
            'added_by' => 'admin', 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'shared', 'shop_share_percent' => 40, 'seller_id' => self::SELLER,
            'title' => 'Ten off', 'code' => 'TENOFF', 'start_date' => '2026-01-01', 'expire_date' => '2099-12-31', 'min_purchase' => 20, 'max_discount' => 15,
            'discount' => 10, 'discount_type' => 'percentage', 'limit' => 1,
        ]);

        $owner = new DecidedBy(type: DecidedBy::OWNER, id: self::SELLER, name: 'The owner', through: DecidedBy::APP);
        $agreements = app(DiscountAgreements::class);
        $agreements->agreeBeforehand(
            sellerId: self::SELLER, bounds: ['shop_percent_up_to' => 25.5, 'discount_percent_up_to' => 12.5, 'until' => today()->addMonth()->toDateString()], by: $owner,
        );
        $agreements->decide(terms: DiscountTerms::ofCoupon($coupon->fresh()), sellerId: self::SELLER, decision: DiscountAgreement::ACCEPTED, by: $owner);
    }

    /** One movement of stock, so the movements answer is a list with a row in it rather than an empty one. */
    private function recordOneStockMovement(): void
    {
        DB::table('stock_movements')->insert([
            'product_id' => self::PRODUCT, 'seller_id' => self::SELLER, 'type' => 'adjustment', 'qty_change' => -1, 'balance_after' => 5,
            'reason' => 'damaged', 'reference_type' => 'manual', 'reference_id' => null, 'note' => 'One unit written off',
            'created_by' => self::SELLER, 'created_by_type' => 'seller',
            'created_at' => '2026-11-01 13:00:00', 'updated_at' => '2026-11-01 13:00:00',
        ]);
    }
}
