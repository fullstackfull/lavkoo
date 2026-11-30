<?php

namespace Tests\Feature\SellerV3;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\RecordsAnswerShapes;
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
    use DatabaseTransactions;
    use GrantsSellerMarkets;
    use RecordsAnswerShapes;

    private const DIRECTORY = 'docs/gcc/seller-v3-shapes';

    private const UPDATE = 'SELLER_V3_SHAPES_UPDATE';

    private const PRODUCT = 955;

    private const ORDER = 101;

    private const REFUND_REQUEST = 12;

    private const RETURN_SHIPMENT = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheSellerLedger();
        $this->createTheDigitalCatalogueTables();
        $this->createTheSellerCentreTables();
        $this->createWhatTheStockAndPayoutScreensRead();

        $this->insertSellerProduct(id: self::PRODUCT, sellerId: self::SELLER, market: 'SA', stock: 5, unitPrice: 10);
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'SAR', credit: 300, debit: 0);
        $this->insertRefundRequest(id: self::REFUND_REQUEST, orderId: self::ORDER, productId: self::PRODUCT, amount: 50);
        $this->insertReturnShipment(id: self::RETURN_SHIPMENT, sellerId: self::SELLER, orderId: self::ORDER, productId: self::PRODUCT);
        $this->recordOneStockMovement();
        $this->fillTheListsThatWouldOtherwiseBeEmpty();
    }

    protected function tearDown(): void
    {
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
        ];
    }

    #[DataProvider('everyAnswerTheAppReads')]
    public function test_the_answer_is_the_shape_the_app_was_written_against(string $name, string $method, string $uri, array $payload): void
    {
        $answer = $this->sellerApi($method, $uri, $payload);

        $this->assertSame(200, $answer->status(), "{$uri} must answer before its shape means anything: " . substr((string) $answer->getContent(), 0, 300));

        $shape = $this->shapeOf($answer->json());
        $file = base_path(self::DIRECTORY . '/' . $name . '.json');

        if (getenv(self::UPDATE)) {
            $this->assertTrue($this->onTheEngineThePlatformRunsOn(), 'a shape is recorded on the engine the platform runs on: run the update with -c phpunit.mysql.xml');
            file_put_contents($file, json_encode(['endpoint' => strtoupper($method) . ' /api/v3/seller/' . $uri, 'shape' => $shape], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }

        $this->assertFileExists($file, "no recorded shape for {$uri}; regenerate with " . self::UPDATE . '=1');
        $recorded = json_decode((string) file_get_contents($file), true);
        $drift = "the answer of {$uri} is no longer the shape the seller app was written against. Read the difference above key by key,"
            . ' say which screen of the app reads the key that moved, then regenerate with ' . self::UPDATE . '=1 against'
            . ' phpunit.mysql.xml and carry the file into lavkooappseller with tool/sync_seller_v3_shapes.sh.';

        if ($this->onTheEngineThePlatformRunsOn()) {
            $this->assertSame($this->pathsOf($recorded['shape']), $this->pathsOf($shape), $drift);
        } else {
            $this->assertSame($this->keysOf($recorded['shape']), $this->keysOf($shape), $drift . ' (keys only: see the note on the engine.)');
        }

        $this->assertSame(strtoupper($method) . ' /api/v3/seller/' . $uri, $recorded['endpoint'], 'the recorded file names the endpoint it belongs to');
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

    /**
     * Whether this run is on the engine the platform runs on, and so whether the LEAF TYPES of an answer are the ones a device gets.
     *
     * Part of the shape of an answer belongs to the engine and not to the code. `orders.currency_rate` is a DECIMAL: MySQL and
     * MariaDB hand PHP the string '1.000000' and SQLite hands it the integer 1, so the app is served a string in production and
     * this test would record whichever engine happened to run it. Measured, and it is the difference that made this run red on
     * MariaDB after the files were recorded on SQLite. So the types are recorded and checked on the real engine, and the SQLite
     * run -- which is the whole suite, and runs on every push -- checks the KEYS, which are the code's own and are the half that
     * a rename or a dropped field moves.
     */
    private function onTheEngineThePlatformRunsOn(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** The key paths of a shape without the type at each leaf. @param mixed $shape @return list<string> */
    private function keysOf($shape): array
    {
        return array_map(
            static fn (string $path): string => str_contains($path, ': ') ? substr($path, 0, strrpos($path, ': ')) : $path,
            $this->pathsOf($shape),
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
