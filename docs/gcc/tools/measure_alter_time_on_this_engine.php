<?php

/**
 * How long the storefront-flag ALTER takes on the engine this script is pointed at (M2-V4, `axis-m`:993).
 *
 * `docs/gcc/STOREFRONT_FLAG_RUNBOOK.md` tells an operator to read `@@version`, `@@lock_wait_timeout` and `@@alter_algorithm` before
 * scheduling the ALTER that adds `products.storefront_country`, and it carries one figure: the column was added instantly on MySQL 8.0.46
 * with 200,000 products. The engine it does NOT carry a figure for is MariaDB 11.4.2 -- the one the pilot server runs -- which is the wrong
 * way round. This script is how that figure is taken, on any engine, by a job rather than by hand.
 *
 * WHAT IT MEASURES, and the three answers are one measurement:
 *
 *   as the migration writes it   the statement an operator will actually run, with no ALGORITHM clause: the engine chooses.
 *   ALGORITHM=INSTANT            whether the engine CAN add this column without rebuilding the table. A failure here is a result and not
 *                                an error -- it is the engine saying the operator's statement will rebuild 200,000 rows.
 *   ALGORITHM=COPY               what that rebuild costs on this engine and this table, so the first figure is legible. Without it
 *                                "0.01s" reads as a fast disk rather than as "no rebuild happened".
 *
 * Each of the three runs on its own copy of the table, never on a table a previous ALTER has already touched. The reason is that a sequence
 * of ALTERs is not the statement an operator runs once: MySQL documents a per-table limit on instant column additions, after which the next
 * one rebuilds the table. Whether MariaDB has one was measured rather than assumed -- 70 instant additions in a row on 10.11.14 and not one
 * refusal -- so on that engine the separation buys clarity rather than correctness. One copy per reading costs a minute and takes the
 * question away.
 *
 * WHAT THE TABLE IS, stated rather than implied: a table of the SHAPE the runbook's MySQL figure was taken on -- 200,000 rows, 62 columns,
 * 15 indexes counting the primary key -- with a realistic mix of integers, decimals, text and timestamps, and index values scattered so an
 * index build is not the degenerate all-one-value case. It is NOT a copy of the real Saudi schema: that copy is P0-C, it is not available
 * to this programme, and the criteria that need it (`axis-m`:857, `axis-m`:994) say so and stay MISSING. What this answers is the question
 * that belongs to the ENGINE -- does adding this column rewrite the table -- which the engine answers the same way for any table of this
 * shape.
 *
 * Usage:
 *   DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=x DB_USERNAME=root DB_PASSWORD=y php docs/gcc/tools/measure_alter_time_on_this_engine.php
 *   --rows=20000   fewer rows, for developing the script itself. The measurement a figure is quoted from uses the default.
 */

const ROWS_THE_RUNBOOK_MEASURED = 200000;

const COLUMNS_THE_RUNBOOK_MEASURED = 62;

const INDEXES_THE_RUNBOOK_MEASURED = 15;

/**
 * The column exactly as `database/migrations/2026_11_25_100000_add_storefront_country_to_products.php` adds it: `char(2)` with the ascii
 * charset and the `ascii_bin` collation, NOT NULL, default 'SA'. Measuring a different column would measure a different ALTER.
 */
const THE_COLUMN = "ADD `storefront_country` CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'SA'";

const BASE_TABLE = 'alter_measurement_base';

/** Each measurement gets a table of its own; see the docblock. */
const MEASUREMENTS = [
    'as the migration writes it' => '',
    'ALGORITHM=INSTANT' => ', ALGORITHM=INSTANT',
    'ALGORITHM=COPY' => ', ALGORITHM=COPY, LOCK=SHARED',
];

/**
 * 62 columns of the mix a catalogue row holds. The names are this platform's own (`products` as the installation dump creates it and the
 * migrations extend it), so a reader can see that the shape is a catalogue row and not 62 integers.
 *
 * @return array<string, string> column name => its definition
 */
function theColumns(): array
{
    $columns = [
        'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
        'added_by' => "VARCHAR(255) NOT NULL DEFAULT 'seller'",
        'user_id' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
        'name' => 'VARCHAR(255) NULL',
        'slug' => 'VARCHAR(255) NULL',
        'code' => 'VARCHAR(255) NULL',
        'product_type' => "VARCHAR(255) NOT NULL DEFAULT 'physical'",
        'category_ids' => 'TEXT NULL',
        'category_id' => 'BIGINT UNSIGNED NULL',
        'sub_category_id' => 'BIGINT UNSIGNED NULL',
        'sub_sub_category_id' => 'BIGINT UNSIGNED NULL',
        'brand_id' => 'BIGINT UNSIGNED NULL',
        'unit' => 'VARCHAR(255) NULL',
        'min_qty' => 'INT NOT NULL DEFAULT 1',
        'refundable' => 'TINYINT NOT NULL DEFAULT 1',
        'digital_product_type' => 'VARCHAR(255) NULL',
        'digital_file_ready' => 'VARCHAR(255) NULL',
        'images' => 'TEXT NULL',
        'thumbnail' => 'VARCHAR(255) NULL',
        'preview_file' => 'VARCHAR(255) NULL',
        'featured' => 'TINYINT NOT NULL DEFAULT 0',
        'flash_deal' => 'TINYINT NOT NULL DEFAULT 0',
        'colors' => 'TEXT NULL',
        'variant_product' => 'TINYINT NOT NULL DEFAULT 0',
        'attributes' => 'TEXT NULL',
        'choice_options' => 'TEXT NULL',
        'variation' => 'TEXT NULL',
        'published' => 'TINYINT NOT NULL DEFAULT 1',
        'unit_price' => 'DECIMAL(24,3) NOT NULL DEFAULT 0.000',
        'purchase_price' => 'DECIMAL(24,3) NOT NULL DEFAULT 0.000',
        'tax' => 'DECIMAL(24,3) NOT NULL DEFAULT 0.000',
        'tax_type' => "VARCHAR(255) NOT NULL DEFAULT 'percent'",
        'tax_model' => "VARCHAR(255) NOT NULL DEFAULT 'exclude'",
        'discount' => 'DECIMAL(24,3) NOT NULL DEFAULT 0.000',
        'discount_type' => "VARCHAR(255) NOT NULL DEFAULT 'flat'",
        'current_stock' => 'INT NOT NULL DEFAULT 0',
        'minimum_order_qty' => 'INT NOT NULL DEFAULT 1',
        'details' => 'LONGTEXT NULL',
        'free_shipping' => 'TINYINT NOT NULL DEFAULT 0',
        'attachment' => 'VARCHAR(255) NULL',
        'created_at' => 'TIMESTAMP NULL',
        'updated_at' => 'TIMESTAMP NULL',
        'status' => 'TINYINT NOT NULL DEFAULT 1',
        'featured_status' => 'TINYINT NOT NULL DEFAULT 1',
        'meta_title' => 'VARCHAR(255) NULL',
        'meta_description' => 'TEXT NULL',
        'meta_image' => 'VARCHAR(255) NULL',
        'request_status' => 'TINYINT NOT NULL DEFAULT 1',
        'denied_note' => 'TEXT NULL',
        'shipping_cost' => 'DECIMAL(24,3) NOT NULL DEFAULT 0.000',
        'multiply_qty' => 'TINYINT NOT NULL DEFAULT 0',
        'temp_shipping_cost' => 'DECIMAL(24,3) NOT NULL DEFAULT 0.000',
        'is_shipping_cost_updated' => 'TINYINT NOT NULL DEFAULT 0',
        'translations' => 'TEXT NULL',
        'reviews_count' => 'INT NOT NULL DEFAULT 0',
        'average_review' => 'DECIMAL(24,3) NOT NULL DEFAULT 0.000',
        'is_prescription_required' => 'TINYINT NOT NULL DEFAULT 0',
        'generic_name' => 'VARCHAR(255) NULL',
        'dosage_form' => 'VARCHAR(255) NULL',
        'strength' => 'VARCHAR(255) NULL',
        'manufacturer' => 'VARCHAR(255) NULL',
        'barcode' => 'VARCHAR(255) NULL',
    ];

    if (count($columns) !== COLUMNS_THE_RUNBOOK_MEASURED) {
        fail('the column list is ' . count($columns) . ' columns and the shape measured is ' . COLUMNS_THE_RUNBOOK_MEASURED);
    }

    return $columns;
}

/**
 * 14 secondary indexes, which with the primary key are the 15 the shape carries. The selective seller index and the three category
 * indexes are the ones the runbook's index-merge note is about, so they are here by name and not as filler.
 *
 * @return array<string, string> index name => its definition
 */
function theIndexes(): array
{
    $indexes = [
        'products_user_id_idx' => '(`user_id`)',
        'products_category_id_idx' => '(`category_id`)',
        'products_sub_category_id_idx' => '(`sub_category_id`)',
        'products_sub_sub_category_id_idx' => '(`sub_sub_category_id`)',
        'products_brand_id_idx' => '(`brand_id`)',
        'products_slug_unq' => '(`slug`)',
        'products_code_idx' => '(`code`)',
        'products_status_idx' => '(`status`)',
        'products_published_idx' => '(`published`)',
        'products_featured_idx' => '(`featured`)',
        'products_request_status_idx' => '(`request_status`)',
        'products_product_type_idx' => '(`product_type`)',
        'products_created_at_idx' => '(`created_at`)',
        'products_price_status_idx' => '(`unit_price`, `status`)',
    ];

    if (count($indexes) + 1 !== INDEXES_THE_RUNBOOK_MEASURED) {
        fail('the index list is ' . (count($indexes) + 1) . ' indexes with the primary key and the shape measured is ' . INDEXES_THE_RUNBOOK_MEASURED);
    }

    return $indexes;
}

function fail(string $why): never
{
    fwrite(STDERR, "measure_alter_time: {$why}\n");
    exit(1);
}

function connect(): PDO
{
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $database = getenv('DB_DATABASE') ?: fail('DB_DATABASE is not set');
    $username = getenv('DB_USERNAME') ?: 'root';
    $password = getenv('DB_PASSWORD') ?: '';

    return new PDO("mysql:host={$host};port={$port};dbname={$database}", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 600,
    ]);
}

/**
 * The three facts the runbook tells an operator to read before scheduling this ALTER, plus what the server calls itself. A variable one
 * engine has and the other has not raises under ERRMODE_EXCEPTION rather than returning false, so each is read on its own and a server
 * without it says so -- `alter_algorithm` is MariaDB's and MySQL 8 has never had it.
 */
function theFactsAnOperatorIsToldToRead(PDO $engine): array
{
    $facts = [];
    foreach (['version', 'version_comment', 'lock_wait_timeout', 'innodb_lock_wait_timeout', 'alter_algorithm'] as $variable) {
        try {
            $facts[$variable] = (string) $engine->query("SELECT @@{$variable} AS value")->fetchColumn();
        } catch (PDOException) {
            $facts[$variable] = 'the server has no such variable';
        }
    }

    return $facts;
}

function buildTheTable(PDO $engine, int $rows): void
{
    $engine->exec('DROP TABLE IF EXISTS `' . BASE_TABLE . '`');

    $definitions = [];
    foreach (theColumns() as $column => $definition) {
        $definitions[] = "`{$column}` {$definition}";
    }
    $definitions[] = 'PRIMARY KEY (`id`)';

    $engine->exec('CREATE TABLE `' . BASE_TABLE . '` (' . implode(', ', $definitions) . ') ENGINE=InnoDB');

    $written = implode(', ', array_map(fn (string $column): string => "`{$column}`", ['name', 'details', 'created_at', 'updated_at']));
    $engine->exec('INSERT INTO `' . BASE_TABLE . "` ({$written}) VALUES (REPEAT('a', 120), REPEAT('b', 900), NOW(), NOW())");

    // Doubling is the one way to write 200,000 rows without 200,000 round trips that both engines do the same way. The unique index is
    // added afterwards, so the copies may share a slug while the table is being filled.
    while (true) {
        $held = (int) $engine->query('SELECT COUNT(*) FROM `' . BASE_TABLE . '`')->fetchColumn();
        if ($held >= $rows) {
            break;
        }
        $engine->exec('INSERT INTO `' . BASE_TABLE . "` ({$written}) SELECT {$written} FROM `" . BASE_TABLE . '` LIMIT ' . min($held, $rows - $held));
    }

    // Index values that differ per row, so building an index is the work it would be on a real catalogue and not the all-one-value case.
    $engine->exec('UPDATE `' . BASE_TABLE . '` SET
        `user_id` = `id` % 500,
        `category_id` = `id` % 90,
        `sub_category_id` = `id` % 400,
        `sub_sub_category_id` = `id` % 1200,
        `brand_id` = `id` % 300,
        `slug` = CONCAT(\'product-\', `id`),
        `code` = CONCAT(\'C\', LPAD(`id`, 10, \'0\')),
        `status` = `id` % 2,
        `published` = `id` % 2,
        `featured` = `id` % 7 = 0,
        `request_status` = `id` % 3,
        `product_type` = IF(`id` % 11 = 0, \'digital\', \'physical\'),
        `created_at` = DATE_SUB(NOW(), INTERVAL (`id` % 900) DAY),
        `unit_price` = (`id` % 100000) / 100');

    $additions = [];
    foreach (theIndexes() as $index => $definition) {
        $additions[] = ($index === 'products_slug_unq' ? 'ADD UNIQUE ' : 'ADD INDEX ') . "`{$index}` {$definition}";
    }
    $engine->exec('ALTER TABLE `' . BASE_TABLE . '` ' . implode(', ', $additions));
}

/** @return array{rows:int, columns:int, indexes:int, bytes:int} what the engine itself says the built table is */
function theTableAsTheEngineSeesIt(PDO $engine, string $database): array
{
    $rows = (int) $engine->query('SELECT COUNT(*) FROM `' . BASE_TABLE . '`')->fetchColumn();

    $columns = (int) $engine->query('SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = ' . $engine->quote($database) . ' AND table_name = ' . $engine->quote(BASE_TABLE))->fetchColumn();

    $indexes = (int) $engine->query('SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics
        WHERE table_schema = ' . $engine->quote($database) . ' AND table_name = ' . $engine->quote(BASE_TABLE))->fetchColumn();

    $bytes = (int) $engine->query('SELECT data_length + index_length FROM information_schema.tables
        WHERE table_schema = ' . $engine->quote($database) . ' AND table_name = ' . $engine->quote(BASE_TABLE))->fetchColumn();

    return ['rows' => $rows, 'columns' => $columns, 'indexes' => $indexes, 'bytes' => $bytes];
}

/**
 * @return array{seconds:float|null, refused:string|null} the time the ALTER took, or why the engine refused to do it that way
 */
function timeTheAlter(PDO $engine, string $table, string $clause): array
{
    $started = hrtime(true);

    try {
        $engine->exec("ALTER TABLE `{$table}` " . THE_COLUMN . $clause);
    } catch (PDOException $refusal) {
        // A refusal is the measurement, not a failure of it: ALGORITHM=INSTANT refused means this engine rebuilds the table.
        return ['seconds' => null, 'refused' => $refusal->getMessage()];
    }

    return ['seconds' => (hrtime(true) - $started) / 1e9, 'refused' => null];
}

$rows = ROWS_THE_RUNBOOK_MEASURED;
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--rows=(\d+)$/', $argument, $given) === 1) {
        $rows = (int) $given[1];
        continue;
    }
    fail("unknown argument {$argument}");
}

$database = getenv('DB_DATABASE') ?: fail('DB_DATABASE is not set');
$engine = connect();
$facts = theFactsAnOperatorIsToldToRead($engine);

echo "The engine, as it describes itself\n";
foreach ($facts as $variable => $value) {
    printf("  @@%-24s %s\n", $variable, $value);
}

$startedBuilding = hrtime(true);
buildTheTable($engine, $rows);
$table = theTableAsTheEngineSeesIt($engine, $database);

printf(
    "\nThe table the ALTER is measured on: %s rows, %d columns, %d indexes (the primary key counted), %.1f MiB, built in %.1fs\n",
    number_format($table['rows']),
    $table['columns'],
    $table['indexes'],
    $table['bytes'] / 1048576,
    (hrtime(true) - $startedBuilding) / 1e9,
);

if ($table['rows'] !== $rows || $table['columns'] !== COLUMNS_THE_RUNBOOK_MEASURED || $table['indexes'] !== INDEXES_THE_RUNBOOK_MEASURED) {
    fail('the table built is not the shape this measurement claims');
}

echo "\n" . THE_COLUMN . "\n";

$measured = [];
foreach (MEASUREMENTS as $name => $clause) {
    $copy = 'alter_measurement_' . preg_replace('/[^a-z]+/', '_', strtolower($name));
    $engine->exec("DROP TABLE IF EXISTS `{$copy}`");
    $engine->exec("CREATE TABLE `{$copy}` LIKE `" . BASE_TABLE . '`');
    $engine->exec("INSERT INTO `{$copy}` SELECT * FROM `" . BASE_TABLE . '`');

    $measured[$name] = timeTheAlter($engine, $copy, $clause);
    $engine->exec("DROP TABLE IF EXISTS `{$copy}`");

    printf(
        "  %-28s %s\n",
        $name,
        $measured[$name]['refused'] === null ? sprintf('%.3fs', $measured[$name]['seconds']) : 'refused by the engine: ' . $measured[$name]['refused'],
    );
}

$engine->exec('DROP TABLE IF EXISTS `' . BASE_TABLE . '`');

echo "\n" . json_encode([
    'engine' => $facts['version'],
    'comment' => $facts['version_comment'],
    'lock_wait_timeout' => $facts['lock_wait_timeout'],
    'innodb_lock_wait_timeout' => $facts['innodb_lock_wait_timeout'],
    'alter_algorithm' => $facts['alter_algorithm'],
    'table' => $table,
    'measured' => $measured,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
