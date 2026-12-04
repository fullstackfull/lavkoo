<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Tests\TestCase;

/**
 * Adding the country column to a products table takes no table lock -- asked of the ENGINE, and never measured with a clock (`m:880`).
 *
 * The card's standing evidence was a DURATION: the column measured on MySQL 8.0.46 with 200,000 products. A duration is the wrong
 * instrument twice over. It does not say whether anybody else could read or write while it ran, and it changes with the machine, so a fast
 * reading on a quiet runner says nothing about a release night. MariaDB, which the criterion names, was never measured at all.
 *
 * So this asks the engine instead, in the words the engine itself defines:
 *
 *  - `ALGORITHM=INSTANT` -- "do this without rebuilding the table". The engine REFUSES the statement when it cannot, so the statement being
 *    accepted is the engine's own answer, not an inference from how long it took.
 *  - `LOCK=NONE` -- "permit concurrent reads AND writes for the whole operation". Again a refusal where it cannot be honoured.
 *
 * **The negative case is what makes the two above evidence.** A column whose type is widened cannot be instant on either engine, and this
 * asks for exactly that and expects the refusal. Without it, two accepted statements could mean the engine ignores the clause.
 *
 * **What is probed, and why it is not the installation's own table.** `products` comes from `installation/backup/database.sql`, which this
 * repository has never tracked (`m:331`), so in CI there is no `products` table to alter -- which is also why
 * {@see EveryNewTableAppliesAndRollsBackTest} holds the ALTER migrations out of its walk. Where a real `products` IS present the probe is
 * made with `CREATE TABLE ... LIKE products`, so the engine judges the installation's own column count, row format and index set; where it
 * is not, the probe is a products-shaped table built here. The test says which of the two it used, in every failure message.
 *
 * **What this therefore does NOT prove**, and the card says so too: that the installation's own `products` admits an instant add. Two
 * properties of the live table can forbid it however the operation behaves here -- a `ROW_FORMAT` of `COMPRESSED`, and a table that has
 * already spent its instant-add budget (MySQL 8.0.29 onward counts `total_row_versions` and rebuilds at 64). Both are one read-only query
 * on the owner's preflight, and neither is a thing this repository can answer.
 */
class TheCountryColumnIsAddedWithoutRebuildingTheTableTest extends TestCase
{
    private const PROBE = 'products_add_column_lock_probe';

    /** The column the migration adds, spelled as the migration spells it: `char(2)`, ascii, byte-for-byte comparison, Saudi default. */
    private const COLUMN = "`storefront_country` CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'SA'";

    private string $shape = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped(
                'ALGORITHM and LOCK are MySQL and MariaDB clauses, and the criterion names those two engines. SQLite rewrites the whole '
                . 'table for any change and offers no promise to assert, so there is nothing here it could answer.',
            );
        }

        DB::statement('DROP TABLE IF EXISTS `' . self::PROBE . '`');

        if (DB::getSchemaBuilder()->hasTable('products')) {
            DB::statement('CREATE TABLE `' . self::PROBE . '` LIKE `products`');
            DB::statement('ALTER TABLE `' . self::PROBE . '` DROP COLUMN `storefront_country`');
            $this->shape = 'a copy of this installation\'s own `products` (CREATE TABLE ... LIKE), so the engine judged its real column count, row format and indexes';
        } else {
            DB::statement(
                'CREATE TABLE `' . self::PROBE . '` ('
                . '`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,'
                . '`name` VARCHAR(255) NOT NULL,'
                . '`slug` VARCHAR(255) NULL,'
                . '`user_id` BIGINT UNSIGNED NULL,'
                . '`added_by` VARCHAR(16) NULL,'
                . '`category_ids` TEXT NULL,'
                . '`unit_price` DECIMAL(24,3) NOT NULL DEFAULT 0,'
                . '`current_stock` INT NOT NULL DEFAULT 0,'
                . '`code` VARCHAR(191) NULL,'
                . '`status` TINYINT NOT NULL DEFAULT 1,'
                . '`created_at` TIMESTAMP NULL,'
                . '`updated_at` TIMESTAMP NULL,'
                . 'PRIMARY KEY (`id`),'
                . 'KEY `probe_user_idx` (`user_id`),'
                . 'KEY `probe_status_idx` (`status`),'
                . 'KEY `probe_code_idx` (`code`)'
                . ') ENGINE=InnoDB ROW_FORMAT=DYNAMIC',
            );
            $this->shape = 'a products-shaped table built by this test, because this installation\'s own `products` is not in the repository (`m:331`)';
        }

        DB::table(self::PROBE)->insert(array_map(
            static fn (int $number): array => ['name' => 'probe ' . $number, 'unit_price' => 1, 'current_stock' => 1],
            range(1, 200),
        ));
    }

    protected function tearDown(): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('DROP TABLE IF EXISTS `' . self::PROBE . '`');
        }

        parent::tearDown();
    }

    public function test_the_engine_adds_the_column_without_rebuilding_the_table(): void
    {
        DB::statement('ALTER TABLE `' . self::PROBE . '` ADD COLUMN ' . self::COLUMN . ', ALGORITHM=INSTANT');

        $this->assertTrue(
            DB::getSchemaBuilder()->hasColumn(self::PROBE, 'storefront_country'),
            $this->on('the statement was accepted and the column is not there, which would mean the clause was ignored'),
        );

        $this->assertSame(
            200,
            DB::table(self::PROBE)->where('storefront_country', 'SA')->count(),
            $this->on('every row that existed before reads as Saudi, which is what makes the add additive'),
        );
    }

    public function test_the_engine_adds_the_column_while_other_sessions_may_still_read_and_write(): void
    {
        DB::statement('ALTER TABLE `' . self::PROBE . '` ADD COLUMN ' . self::COLUMN . ', ALGORITHM=INPLACE, LOCK=NONE');

        $this->assertTrue(
            DB::getSchemaBuilder()->hasColumn(self::PROBE, 'storefront_country'),
            $this->on('LOCK=NONE was accepted and the column is not there'),
        );
    }

    /**
     * The clause bites for THIS operation, and the thing that makes it bite is the one property of the live table nobody here can read.
     *
     * An instant add is refused outright on a `ROW_FORMAT=COMPRESSED` table -- measured, error 1845, "ALGORITHM=INSTANT is not supported
     * for this operation. Try ALGORITHM=INPLACE". That is why the cases above are evidence about the OPERATION and not about this
     * installation's `products`: if the live table is compressed, the add rebuilds it however it behaves here, and whether it is compressed
     * is one read-only query on the owner's preflight.
     */
    public function test_the_same_add_is_refused_on_a_compressed_table_which_is_why_the_live_row_format_still_matters(): void
    {
        $compressed = self::PROBE . '_compressed';

        DB::statement('DROP TABLE IF EXISTS `' . $compressed . '`');
        DB::statement(
            'CREATE TABLE `' . $compressed . '` ('
            . '`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, `name` VARCHAR(255) NOT NULL, PRIMARY KEY (`id`)'
            . ') ENGINE=InnoDB ROW_FORMAT=COMPRESSED',
        );

        $this->assertSame(
            'Compressed',
            (string) DB::selectOne('SELECT ROW_FORMAT AS f FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$compressed])->f,
            $this->on('the engine did not store the probe compressed, so this case is not asking what it means to ask'),
        );

        $refusal = null;

        try {
            DB::statement('ALTER TABLE `' . $compressed . '` ADD COLUMN ' . self::COLUMN . ', ALGORITHM=INSTANT');
        } catch (PDOException | \Illuminate\Database\QueryException $thrown) {
            $refusal = $thrown->getMessage();
        } finally {
            DB::statement('DROP TABLE IF EXISTS `' . $compressed . '`');
        }

        $this->assertNotNull(
            $refusal,
            $this->on(
                'a compressed table accepted an INSTANT add. Either this engine has gained that ability -- which would be news worth '
                . 'recording -- or the clause is not enforced here and the accepted statements above mean nothing',
            ),
        );

        $this->assertStringContainsString(
            'ALGORITHM=INSTANT is not supported',
            (string) $refusal,
            $this->on('the refusal does not name the clause: ' . $refusal),
        );
    }

    /** Two accepted statements prove nothing if the engine ignores the clause; this is the case that says it does not. */
    public function test_the_engine_refuses_the_same_promise_for_a_change_that_does_need_a_rebuild(): void
    {
        $refusal = null;

        try {
            DB::statement('ALTER TABLE `' . self::PROBE . '` MODIFY COLUMN `name` TEXT NOT NULL, ALGORITHM=INSTANT');
        } catch (PDOException | \Illuminate\Database\QueryException $thrown) {
            $refusal = $thrown->getMessage();
        }

        $this->assertNotNull(
            $refusal,
            $this->on(
                'widening a column to TEXT was accepted as INSTANT, which no version of either engine can do. The clause is therefore not '
                . 'being enforced here, and the two cases above are not evidence of anything',
            ),
        );

        $this->assertMatchesRegularExpression(
            '/ALGORITHM=INSTANT is not supported|not supported for this operation|Operation not supported|ALGORITHM=INSTANT/i',
            (string) $refusal,
            $this->on('the refusal does not name the clause it refused: ' . $refusal),
        );
    }

    public function test_another_connection_reads_and_writes_the_table_once_the_column_is_there(): void
    {
        DB::statement('ALTER TABLE `' . self::PROBE . '` ADD COLUMN ' . self::COLUMN . ', ALGORITHM=INPLACE, LOCK=NONE');

        $second = $this->aSecondConnection();

        $this->assertSame(
            200,
            (int) $second->query('SELECT COUNT(*) FROM `' . self::PROBE . '`')->fetchColumn(),
            $this->on('a second connection cannot read the table'),
        );

        $this->assertSame(
            1,
            $second->exec('INSERT INTO `' . self::PROBE . '` (`name`, `unit_price`, `current_stock`) VALUES (\'written by another session\', 1, 1)'),
            $this->on('a second connection cannot write the table'),
        );

        $this->assertSame(
            'SA',
            $second->query('SELECT `storefront_country` FROM `' . self::PROBE . '` ORDER BY `id` DESC LIMIT 1')->fetchColumn(),
            $this->on('a row another session wrote without naming the column did not take the Saudi default'),
        );
    }

    public function test_the_reading_says_which_server_it_was_taken_from(): void
    {
        $version = (string) DB::selectOne('SELECT VERSION() AS v')->v;

        $this->assertNotSame('', $version, 'the engine did not report its version, so no reading here could be attributed to one');

        $expected = (string) env('EXPECT_DB_VERSION', '');

        if ($expected === '') {
            $this->addToAssertionCount(1);

            return;
        }

        $this->assertMatchesRegularExpression(
            '/' . $expected . '/',
            $version,
            'the run is pointed at ' . $version . ' and EXPECT_DB_VERSION asks for ' . $expected
            . ': a lock reading recorded against the wrong engine is worse than none',
        );
    }

    /** A connection of its own, so that "another session can write" is a second session and not this one's own handle. */
    private function aSecondConnection(): PDO
    {
        $config = DB::connection()->getConfig();

        return new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'] ?? 3306, $config['database']),
            (string) $config['username'],
            (string) ($config['password'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    /** Every failure message says which server answered and which table it answered about. */
    private function on(string $message): string
    {
        return $message . ".\nServer: " . (string) DB::selectOne('SELECT VERSION() AS v')->v . "\nProbe: " . $this->shape;
    }
}
