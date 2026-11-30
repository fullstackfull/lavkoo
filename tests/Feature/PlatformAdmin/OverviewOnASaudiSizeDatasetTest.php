<?php

namespace Tests\Feature\PlatformAdmin;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the all-markets overview costs on a dataset the size a real Saudi marketplace reaches (L-18, GCC-20 AC6).
 *
 * The statement-count tests of L-18 already prove the read is a FIXED number of statements whatever the data size
 * (`OverviewTest::test_a_read_runs_the_same_bounded_statements_whatever_the_amount_of_data`). A fixed number of statements is
 * not a fixed amount of work: twenty statements that each scan a million rows are twenty statements. Every run so far used the
 * small scenario of `SeedsPlatformMarketData` -- seventeen orders -- so nothing measured the work itself, and the criterion
 * "measured plans or latency on a Saudi-size dataset stay within a stated budget" was MISSING for that reason and no other.
 *
 * This measures it, on MariaDB or MySQL only, because a plan is the engine's and SQLite has neither these plans nor these
 * indexes. It is skipped unless `PLATFORM_ADMIN_PERF=1` is set, because seeding a quarter of a million rows is not something
 * every run of the suite should pay for; the gate's own chunk therefore skips it, and it is run deliberately. The sizes are
 * overridable so the figures can be re-measured larger without editing the test.
 *
 * WHAT IT MEASURES, and what each assertion is worth:
 *
 *   * WITHOUT the index on `orders.created_at`, both statements that read the orders read the whole table. That is the finding this file
 *     exists to produce rather than a property to be proud of: the test schema of this suite is INFERRED
 *     (`Tests\Support\BuildsFulfillmentSchema`), not the production dump -- which is not in the repository -- and it declares no index at
 *     all on these tables. So the plans here are evidence about the QUERIES, and `INDEXES_THE_QUERIES_NEED` is the list production has to
 *     be checked against. That check is a production read and belongs to the owner.
 *   * WITH the four indexes, the window read is bounded by the window: of 200,000 orders the default thirty days are about 6,000, and the
 *     engine reads them as a RANGE over the date index. This is the plan half of the criterion, and it is load-independent -- the same
 *     verdict on a busy machine as on an idle one.
 *   * The 600,000 order lines are never read whole, and nothing reads a table more than twice over, which is what a pass PER ORDER would
 *     look like: each order reaches its lines by the index on the order id (`ref`, one row) and each line its product by the primary key.
 *   * THREE reads are NOT bounded by a window, and they are recorded rather than asserted away, because the engine is right about each:
 *     the backlog's window is the 92 days the API may read at all, which at this data shape is a fifth of the orders, and a fifth of a
 *     table is cheaper read than sought 39,000 times; the refund requests are a table of 20,000 rows; and the products' population IS the
 *     whole live catalogue and not a window. For those three the thing to bound is the TIME, which is the budget below. On a table ten
 *     times longer the same windows become ranges again, so these are figures to re-measure and not rules.
 *   * The read is answered inside a stated budget. The budget is this file's own constant, not the owner's: L-18 records "the acceptable
 *     latency budget" as an OPEN OWNER DECISION, so the number here is a ceiling generous enough to fail on a regression of KIND -- a
 *     scan creeping back into the window read -- rather than on the noise of a shared runner.
 *
 * Every figure it measures is written to `storage/gate/platform-admin-overview-perf.json`, because a measurement nobody can
 * read again is not evidence.
 */
class OverviewOnASaudiSizeDatasetTest extends PlatformAdminTestCase
{
    private const URL = self::PREFIX . '/overview';

    /**
     * The indexes the overview's statements need. Each is named for the clause that wants it.
     *
     * @var array<string, array{table: string, columns: list<string>}>
     */
    private const INDEXES_THE_QUERIES_NEED = [
        'orders_created_at_index' => ['table' => 'orders', 'columns' => ['created_at']],
        'order_details_order_id_index' => ['table' => 'order_details', 'columns' => ['order_id']],
        'order_details_product_id_index' => ['table' => 'order_details', 'columns' => ['product_id']],
        'refund_requests_created_at_index' => ['table' => 'refund_requests', 'columns' => ['created_at']],
    ];

    /**
     * The tables whose read is BOUNDED BY A DATE, and so the ones a full scan would be a regression of.
     *
     * `products` is deliberately not among them: the stock figures count the whole live catalogue, which is their population and not a
     * window, so one pass over the products is the shape of that query rather than a fault in it. What would be a fault there is a pass
     * PER ORDER, which the join type of the plan shows and the artefact records.
     */
    private const DATE_BOUNDED_TABLES = ['orders', 'order_details', 'refund_requests'];

    /** The tables this test makes big, so that a plan over them means something. */
    private const BIG_TABLES = ['orders', 'order_details', 'products', 'refund_requests'];

    /** Generous on purpose: it must fail on a scan creeping back, not on a shared runner being busy. See the docblock. */
    private const BUDGET_SECONDS = 10.0;

    private int $orders = 0;

    private int $lines = 0;

    private int $products = 0;

    private int $refunds = 0;

    /** @var array<string, int> the row count of each table this test fills, read by the plan assertions */
    private array $seeded = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('a plan is the engine\'s: this measures MariaDB or MySQL and nothing else');
        }

        if ((string) env('PLATFORM_ADMIN_PERF') !== '1') {
            $this->markTestSkipped('seeding a quarter of a million rows is asked for with PLATFORM_ADMIN_PERF=1');
        }

        $this->travelTo('2026-11-17 12:00:00');
        DB::table('business_settings')->insert(['type' => 'stock_limit', 'value' => '5']);

        $this->seedASaudiSizeDataset();
    }

    /**
     * One seeding, three measurements, in the order that needs them: what the read costs with no index, what it costs with the four, and
     * how long it takes.
     *
     * They are one test method and not three because this class builds its world in `setUp` and keeps no transaction, so three methods
     * would seed a quarter of a million rows three times over for figures that are about one dataset.
     */
    public function test_the_overview_of_a_saudi_size_dataset_is_bounded_by_its_window_and_answered_within_its_budget(): void
    {
        // FIRST, the finding, because it needs the schema as this suite declares it: no index on these tables at all.
        $unindexedScans = [];
        foreach ($this->statementsOfAnOverviewRead() as $statement) {
            foreach ($this->explain($statement['sql'], $statement['bindings']) as $row) {
                if ($row->table === 'orders' && $row->type === 'ALL') {
                    $unindexedScans[] = (int) $row->rows;
                }
            }
        }

        $this->record('without_the_indexes', ['order_table_scans' => $unindexedScans, 'orders' => $this->orders]);
        $this->assertNotEmpty(
            $unindexedScans,
            'the unindexed read was expected to scan the order table; it did not, so either the plan or the test schema has changed',
        );
        $this->assertGreaterThan($this->orders / 2, max($unindexedScans), 'and the scan is of the table, not of a part of it');

        // THEN the indexes the queries need, which is what production must be checked against.
        $this->addTheIndexesTheQueriesNeed();

        $statements = $this->statementsOfAnOverviewRead();
        $this->assertNotEmpty($statements, 'the overview ran no statement over a big table, so nothing below means anything');

        $measured = [];
        $rangeOverTheDateIndex = [];
        $scannedWhole = [];
        $blownUp = [];

        foreach ($statements as $index => $statement) {
            $plan = [];

            foreach ($this->explain($statement['sql'], $statement['bindings']) as $row) {
                $table = (string) $row->table;
                $rows = (int) $row->rows;
                $plan[] = ['table' => $table, 'type' => $row->type, 'key' => $row->key, 'rows' => $rows];

                if ($table === 'orders' && $row->type === 'range' && $row->key === 'orders_created_at_index') {
                    $rangeOverTheDateIndex[] = $rows;
                }

                if ($row->type === 'ALL' && in_array($table, self::BIG_TABLES, true)) {
                    $scannedWhole[] = $table;
                }

                // Twice the table, not the table: `rows` is the optimizer's estimate and may overshoot the real count by a little. What
                // this is for is the order of magnitude a pass PER ORDER would show -- 200,000 orders times three lines -- and not a
                // tight bound on an estimate.
                if (isset($this->seeded[$table]) && $rows > 2 * $this->seeded[$table]) {
                    $blownUp[] = "{$table} reads {$rows} rows of {$this->seeded[$table]} in statement {$index}";
                }
            }

            $measured[] = ['sql' => $statement['sql'], 'plan' => $plan];
        }

        $this->record('with_the_indexes', ['statements' => $measured, 'scanned_whole' => $scannedWhole]);

        // The window read is bounded by the window: of 200,000 orders the default thirty days are about 6,000, and the engine reads them
        // as a range over the date index rather than by reading the table.
        $this->assertNotEmpty($rangeOverTheDateIndex, 'no statement reads the orders as a range over the date index');
        $this->assertLessThan(
            $this->orders / 10,
            max($rangeOverTheDateIndex),
            'the window read is a small part of the table, not most of it',
        );

        // The 600,000 lines are the table a join could blow up on, and they are never read whole: each order reaches its own lines by the
        // index on the order id, and each line its product by the primary key.
        $this->assertNotContains('order_details', $scannedWhole, 'a statement reads the whole order-line table');

        // Nothing reads more rows than the table it reads holds, which is what a pass PER ORDER would look like.
        $this->assertSame([], $blownUp, 'a statement reads a table more than once over');

        // What IS read whole, and why it is recorded rather than asserted away: the backlog's window is the 92 days the API may read at
        // all, which at this data shape is about a fifth of the orders, and a fifth of a table is cheaper to read than to seek 39,000
        // times -- so the engine reads it, with the index in place and available. The same is true of the refund requests, a table of
        // 20,000 rows, and of the products, whose population IS the whole live catalogue and not a window. That leaves the latency as
        // the thing to bound for those statements, which is what the budget below is for; on a table ten times longer the same window
        // becomes a range again, so this is a figure to re-measure and not a rule.
        $this->assertSame(
            ['orders', 'refund_requests', 'products'],
            array_values(array_unique($scannedWhole)),
            'the tables read whole are the three whose read is not bounded by a window at this data shape, and no others',
        );

        // AND the time it takes. The first read warms no cache of the API's own -- it keeps none, which is L-18's own criterion -- but it
        // does warm the engine's buffer pool, so the figure asserted is the second read: what an operator opening the screen again waits
        // for. Both are recorded.
        $token = $this->mintToken($this->platformAdmin());
        $cold = $this->timeOfAnOverviewRead($token);
        $warm = $this->timeOfAnOverviewRead($token);

        $this->record('latency_seconds', [
            'cold' => round($cold, 3),
            'warm' => round($warm, 3),
            'budget' => self::BUDGET_SECONDS,
            'rows' => [
                'orders' => $this->orders,
                'order_details' => $this->lines,
                'products' => $this->products,
                'refund_requests' => $this->refunds,
            ],
        ]);

        $this->assertLessThan(self::BUDGET_SECONDS, $warm, 'the overview answers inside the stated budget');
    }

    /** @return list<array{sql: string, bindings: array<int, mixed>}> */
    private function statementsOfAnOverviewRead(): array
    {
        $token = $this->mintToken($this->platformAdmin());

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(self::URL, $this->bearer($token))->assertOk();
        DB::disableQueryLog();

        return collect(DB::getQueryLog())
            ->filter(static fn (array $query): bool => str_starts_with(ltrim(strtolower((string) $query['query'])), 'select'))
            ->filter(fn (array $query): bool => $this->touchesABigTable((string) $query['query']))
            ->map(static fn (array $query): array => ['sql' => (string) $query['query'], 'bindings' => (array) $query['bindings']])
            ->values()
            ->all();
    }

    private function touchesABigTable(string $sql): bool
    {
        foreach (self::BIG_TABLES as $table) {
            if (str_contains($sql, '`' . $table . '`')) {
                return true;
            }
        }

        return false;
    }

    private function timeOfAnOverviewRead(string $token): float
    {
        $startedAt = microtime(true);
        $this->getJson(self::URL, $this->bearer($token))->assertOk();

        return microtime(true) - $startedAt;
    }

    /**
     * @param array<int, mixed> $bindings
     * @return list<object>
     */
    private function explain(string $sql, array $bindings): array
    {
        return DB::select('EXPLAIN ' . $sql, $bindings);
    }

    private function addTheIndexesTheQueriesNeed(): void
    {
        foreach (self::INDEXES_THE_QUERIES_NEED as $name => $index) {
            Schema::table($index['table'], static function (Blueprint $table) use ($name, $index): void {
                $table->index($index['columns'], $name);
            });
        }

        DB::statement('ANALYZE TABLE orders, order_details, products, refund_requests');
    }

    /**
     * A dataset of the shape a Saudi marketplace reaches: six markets, three years of orders with most of them inside the
     * windows the API may read, three lines to an order, and a catalogue to join them to.
     *
     * Written with multi-row inserts rather than a factory because a factory of 200,000 orders is a test that times out.
     */
    private function seedASaudiSizeDataset(): void
    {
        $this->products = (int) env('PLATFORM_ADMIN_PERF_PRODUCTS', 50_000);
        $this->orders = (int) env('PLATFORM_ADMIN_PERF_ORDERS', 200_000);
        $this->lines = 0;
        $this->refunds = (int) env('PLATFORM_ADMIN_PERF_REFUNDS', 20_000);

        $markets = ['SA', 'SA', 'SA', 'SA', 'AE', 'KW', 'QA', 'BH', 'OM'];
        $statuses = ['pending', 'confirmed', 'processing', 'delivered', 'delivered', 'canceled'];

        DB::table('sellers')->insert([
            'id' => 10, 'f_name' => 'Big shop', 'status' => 'approved', 'stock_limit' => 2, 'deleted_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (array_chunk(range(1, $this->products), 2_000) as $chunk) {
            DB::table('products')->insert(array_map(static fn (int $id): array => [
                'id' => $id,
                'name' => 'Product ' . $id,
                'added_by' => $id % 2 === 0 ? 'seller' : 'admin',
                'user_id' => $id % 2 === 0 ? 10 : null,
                'product_type' => 'physical',
                'status' => 1,
                'request_status' => 1,
                'current_stock' => $id % 11,
                'storefront_country' => $markets[$id % count($markets)],
            ], $chunk));
        }

        $placedAt = static fn (int $id): string => now()->copy()->subMinutes($id * 7)->format('Y-m-d H:i:s');

        foreach (array_chunk(range(1, $this->orders), 2_000) as $chunk) {
            $rows = [];
            $lines = [];
            foreach ($chunk as $id) {
                $at = $placedAt($id);
                $rows[] = ['id' => $id, 'order_status' => $statuses[$id % count($statuses)], 'created_at' => $at, 'updated_at' => $at];

                // Three lines, all of one market, which is the shape the market attribution is written for: an order whose
                // lines span two markets belongs to neither and is counted in the bucket of its own.
                $first = (($id * 3) % $this->products) + 1;
                foreach ([0, count($markets), 2 * count($markets)] as $step) {
                    $lines[] = [
                        'order_id' => $id,
                        'product_id' => (($first + $step - 1) % $this->products) + 1,
                        'qty' => 1,
                        'created_at' => $at,
                        'updated_at' => $at,
                    ];
                }
            }

            DB::table('orders')->insert($rows);
            foreach (array_chunk($lines, 2_000) as $lineChunk) {
                DB::table('order_details')->insert($lineChunk);
                $this->lines += count($lineChunk);
            }
        }

        $catalogue = $this->products;

        foreach (array_chunk(range(1, $this->refunds), 2_000) as $chunk) {
            DB::table('refund_requests')->insert(array_map(static fn (int $id): array => [
                'status' => $id % 3 === 0 ? 'pending' : 'approved',
                'product_id' => (($id * 7) % $catalogue) + 1,
                'created_at' => now()->copy()->subMinutes($id * 11)->format('Y-m-d H:i:s'),
                'updated_at' => now()->copy()->subMinutes($id * 11)->format('Y-m-d H:i:s'),
            ], $chunk));
        }

        $this->seeded = [
            'orders' => $this->orders,
            'order_details' => $this->lines,
            'products' => $this->products,
            'refund_requests' => $this->refunds,
        ];
    }

    /** @param array<string, mixed> $figures */
    private function record(string $what, array $figures): void
    {
        $path = storage_path('gate/platform-admin-overview-perf.json');
        @mkdir(dirname($path), 0775, true);

        $recorded = is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
        $recorded['engine'] ??= (string) DB::selectOne('SELECT VERSION() AS v')->v;
        $recorded['measured_at'] = date('c');
        $recorded[$what] = $figures;

        file_put_contents($path, json_encode($recorded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
