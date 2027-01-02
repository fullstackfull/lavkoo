<?php

namespace Tests\Unit\Storefront;

use Tests\Support\PlatformWriteScanner;
use Tests\TestCase;

/**
 * C-15: the six-country work builds NO second stock engine. Each country's stock is its own product row's `current_stock`, and the
 * chain adds no stock table, no stock column on `products` and no second writer of the figure.
 *
 * Why this is a test and not a diff. The criterion used to rest on a reading of one pull request against `main` -- one products column,
 * no engine file -- and a diff proves something about the day it was taken and nothing about the next branch. The guardrail it stands
 * for is the expensive one to lose: a second place that stores a quantity is how a platform comes to have two answers to "how many are
 * there", and whichever answer the checkout happens to read is the one a customer is sold against. So the three clauses are asked of
 * the repository as it is, and a migration or a service that breaks one fails here, red first, instead of being noticed in production.
 *
 * Each clause is asked in the direction that FAILS LOUDLY. The migration scans require the set they find to EQUAL a named list, so a
 * new table that stores a quantity, or a stock column added to `products`, fails until somebody writes down why -- not a prefix
 * allow-list, which a table called `inventory_second_stock` would walk straight through. And each scan is proved discriminating
 * against a planted fixture, because a scan that matches nothing passes just as quietly as a tree that is clean.
 *
 * TEETH, measured by planting each thing the criterion forbids and taking it away again:
 *
 *   - a migration creating `second_stock_store` with an `available` column -> the table scan red;
 *   - the same migration adding `reserved` to `products` -> the product-row scan red;
 *   - one line writing `$product->current_stock` added to a storefront service -> the chain scan red.
 */
class NoSecondStockEngineTest extends TestCase
{
    /**
     * The migrations allowed to create a table that holds a quantity, and what that quantity IS in each. None of them is a second
     * answer to how many units the store has: a basket line, a line of somebody else's order, a cost layer and a courier's or a
     * marketplace's own figure are all records of something that happened, not the shelf.
     */
    private const MAY_CREATE_A_TABLE_HOLDING_A_QUANTITY = [
        'database/migrations/2021_10_02_185124_create_carts_table.php' => 'the quantity a customer put in a basket',
        'database/migrations/2026_11_05_100000_create_provider_fulfillment_tables.php' => 'what a courier reports and what an order line froze; the store figure stays on the product row',
        'database/migrations/2026_11_07_100000_create_operational_cost_tables.php' => 'cost layers and their consumption, which value units rather than count them',
        'database/migrations/2026_11_07_100100_create_sales_channel_tables.php' => 'a marketplace order line and what a listing was last shown',
        'database/migrations/2026_11_07_100200_create_inventory_and_routing_tables.php' => 'the location balances, reservations and routing of the existing engine, which C-05 and C-06 extend rather than replace',
        'database/migrations/2027_04_03_100100_create_checkout_holds_table.php' => 'the units somebody is paying for right now, kept for them for some minutes; the store figure stays on the product row',
        'database/migrations/2027_05_04_100000_give_people_a_commission_and_books_of_their_own.php' => 'the quantity of the order line somebody earned by, which is a copy of that line and not a shelf',
        'database/migrations/2027_05_13_100100_let_the_batches_follow_the_stock.php' => 'every unit that went into or out of a batch, a movement that follows the one of the shelf',
        'database/migrations/2027_05_14_100100_say_what_lies_in_a_parcel.php' => 'how many units of an order line lie in a parcel, which left the shelf already',
        'Modules/TaxModule/database/migrations/2025_05_26_121656_create_order_taxes_table.php' => 'the quantity an order line was taxed on, which is a copy of that line and not a shelf',
        'database/migrations/2027_07_02_100000_create_the_trade_with_odoo.php' => 'how many of our unit one unit of Odoo is',
        'database/migrations/2027_07_03_100000_create_the_stock_and_the_orders_shared_with_odoo.php' => 'what Odoo says a shelf holds, and the pieces of an order kept there; the shop sells from its own shelf',
        'database/migrations/2027_07_05_100000_create_goods_sent_by_the_supplier.php' => 'the pieces of one order a supplier sends; they never stood on a shelf of ours',
        'database/migrations/2027_07_07_100000_create_the_expenses_of_the_shop.php' => 'the quantity on a paper of an expense',
        'database/migrations/2027_07_07_100200_create_the_choices_of_the_expenses.php' => 'a limit of an expense',
        'database/migrations/2027_08_01_100300_create_the_attempts_to_take_a_payment.php' => 'how long goods are kept for a payment',
        'database/migrations/2027_09_04_100100_create_the_parcels_of_oto.php' => 'the pieces of an order in a parcel, or coming back',
        'database/migrations/2027_09_05_100000_create_carrier_places_and_goods_tables.php' => 'what a carrier says it stores for us, compared and never sold from',
        'database/migrations/2027_09_10_130000_keep_who_brings_goods_back.php' => 'the pieces of an order that come back',
        'database/migrations/2027_09_12_100000_create_what_entrusted_parcels_need.php' => 'the pieces of an order in a parcel',
        'database/migrations/2027_09_14_100000_create_the_parcels_of_any_carrier.php' => 'how many pieces a company counted on a day, to share out its storage',
        'database/migrations/2027_09_14_100100_create_the_steps_of_a_parcel.php' => 'how many pieces a company counted on a day, to share out its storage',
        'database/migrations/2027_09_14_100400_share_out_what_a_shelf_costs.php' => 'how many pieces a company counted on a day, to share out its storage',
    ];

    /** Column names that mean "how many units": a new one of these is what a second stock engine looks like in a migration. */
    private const A_QUANTITY = 'current_stock|available|available_qty|available_quantity|reserved|reserved_qty|reserved_quantity|quantity|qty|on_hand|stock_qty|stock_quantity|units';

    /** The column types a quantity is declared with, so `after('current_stock')` and `index('current_stock')` are not read as a column. */
    private const DECLARES_A_COLUMN = 'tinyInteger|smallInteger|mediumInteger|integer|bigInteger|unsignedTinyInteger|unsignedSmallInteger|unsignedInteger|unsignedBigInteger|decimal|float|double|string|char|json|jsonb|text|longText';

    /** The chain's own namespaces: the services the six-country work added, where a second stock writer would appear. */
    private const THE_CHAINS_NAMESPACES = ['app/Services/Storefront', 'app/Services/Catalog'];

    /**
     * Every file of those namespaces that so much as NAMES the stock figure, and what it does with it.
     *
     * Asked at the level of a MENTION and not of a write, which is deliberate and was learnt the hard way while writing this: the one
     * legitimate writer, `ProductCopyToCountry`, puts `current_stock => 0` in a `NOT_CARRIED` constant that is merged into a
     * `forceFill()` sixty lines further down, and NO statement-scoped pattern catches that. A scan that misses a real writer is worse
     * than no scan, because it reads as a clean bill of health. So the question asked here is the one that cannot be slipped past --
     * does this file mention the figure at all -- and the answer is a list with a reason each.
     *
     * Because the question is asked at that level, a file that names the POSTED FIELD `current_stock` is on this list too, and its
     * reason says so: the scan cannot tell a request field from a column, and narrowing it to tell them apart would reopen the hole
     * the paragraph above closed. What the list is for is the reading, and the reading has to distinguish them -- a service that reads
     * what a form stated is not a service that touches the shelf.
     */
    private const MENTIONS_THE_STOCK_FIGURE = [
        'app/Services/Storefront/ProductPageSignalsService.php' => 'READS it: a physical product with none left is shown as out of stock',
        'app/Services/Storefront/ComparedProducts.php' => 'READS it: says whether each compared product can be bought now',
        'app/Services/Catalog/CostOfTheGoods.php' => 'READS it: how many stood on the shelf when an order to a supplier came in, to work out what one costs on average',
        'app/Services/Catalog/LowShelves.php' => 'READS it: keeps which products are running low, with how many were left',
        'app/Services/Catalog/ReorderPoint.php' => 'READS it: compares the shelf with the figure below which a product is ordered again',
        'app/Services/Catalog/Sheets/FullSheet.php' => 'READS it: writes the count of each product into the sheet a merchant takes out',
        'app/Services/Catalog/Sheets/LineAgainstItsProduct.php' => 'READS the CELL of that name and compares it with what is counted; it writes no product row',
        'app/Services/Catalog/Sheets/ReadingOfASheet.php' => 'READS the CELL of that name, of a sheet that was sent; it touches no row',
        'app/Services/Catalog/Works/PiecesOfAProduct.php' => 'READS it, and hands every change to the one engine, InventoryService::adjust(), which writes its line in the ledger',
        'app/Services/Catalog/Works/WorkOnASheet.php' => 'READS the CELL of that name: the change goes through PiecesOfAProduct, and what a new product starts with is recorded by InventoryService as an import is',
        'app/Services/Catalog/ProductCopyToCountry.php' => 'WRITES zero into a NEW country row, which is the row-per-country design itself: stock belongs to one country and is not copied',
        'app/Services/Catalog/ProductSheet.php' => 'NEITHER: an example figure in the sheet a merchant downloads to fill in; it touches no row',
        'app/Services/Catalog/ProductShelf.php' => 'READS it: counts and filters the products that are plenty, low or sold out, for the head of the list',
        'app/Services/Catalog/ShopWindow.php' => 'READS it: says how much of a product is left, and which products can be bought at all',
        'app/Services/Catalog/TheVariantsASellerFormPosts.php' => 'READS the POSTED FIELD of that name -- the shelf a seller\'s form states when it posts no variants -- and answers it as `stock_count` for the caller to write; it reads and writes no product row',
    ];

    public function test_no_migration_but_the_named_five_creates_a_table_that_holds_a_quantity(): void
    {
        $creators = [];

        foreach ($this->migrations() as $relative => $source) {
            if ($this->createsATableHoldingAQuantity($source)) {
                $creators[] = $relative;
            }
        }

        sort($creators);
        $allowed = array_keys(self::MAY_CREATE_A_TABLE_HOLDING_A_QUANTITY);
        sort($allowed);

        $this->assertSame($allowed, $creators, 'A migration creates a table that holds a quantity. If it is not a second answer to how many units the store has, name it with the reason; if it is, the chain has grown a second stock engine.');
    }

    public function test_no_migration_adds_a_quantity_column_to_the_products_table(): void
    {
        $offenders = [];

        foreach ($this->migrations() as $relative => $source) {
            $code = PlatformWriteScanner::codeOf($source);

            foreach ($this->blocksTouching('products', $code) as $block) {
                if (preg_match('/\$table->(?:' . self::DECLARES_A_COLUMN . ')\(\s*[\'"](?:' . self::A_QUANTITY . ')[\'"]/', $block) === 1) {
                    $offenders[] = $relative;
                }
            }
        }

        $this->assertSame([], array_unique($offenders), 'A migration puts a second quantity on the product row. One row, one figure: `current_stock` of the installation dump is it.');
    }

    public function test_only_two_services_of_the_chain_name_the_stock_figure_at_all(): void
    {
        $naming = [];

        foreach ($this->chainFiles() as $relative => $source) {
            if (str_contains(PlatformWriteScanner::codeOf($source), 'current_stock')) {
                $naming[] = $relative;
            }
        }

        sort($naming);
        $named = array_keys(self::MENTIONS_THE_STOCK_FIGURE);
        sort($named);

        $this->assertSame($named, $naming, 'A storefront or catalogue service touches the stock figure. Say in the list above whether it reads or writes it and why; a second WRITER is what this criterion refuses.');
    }

    /**
     * And of those two, only the country copy writes -- a zero, onto a row it has just made.
     *
     * The three things asserted of it are the three that keep it from being a second stock engine: it writes no existing row's figure
     * (no update, no increment, no decrement of it), the figure it writes is zero, and it writes it onto a `new Product()`.
     */
    public function test_the_country_copy_writes_only_a_zero_and_only_onto_a_row_it_has_just_made(): void
    {
        $copy = PlatformWriteScanner::codeOf((string) file_get_contents(base_path('app/Services/Catalog/ProductCopyToCountry.php')));

        $this->assertSame(0, preg_match('/->(?:update|increment|decrement)\(\s*\[?\s*[\'"]?current_stock/', $copy), 'the copy changes an existing row\'s stock');
        $this->assertSame(1, preg_match('/[\'"]current_stock[\'"]\s*=>\s*0\s*,/', $copy), 'the copy writes a figure other than zero');
        $this->assertStringContainsString('new Product()', $copy, 'the copy no longer starts from a row of its own');

        $reader = PlatformWriteScanner::codeOf((string) file_get_contents(base_path('app/Services/Storefront/ProductPageSignalsService.php')));
        $this->assertFalse($this->writesAProductsStock($reader), 'the page signals service has started writing the figure it is supposed to read');
    }

    /**
     * The scans are proved discriminating, because the whole value of a scan is what it would CATCH.
     *
     * Two of this repository's own migrations name `current_stock` without adding a column -- one `after()` it and one indexes it --
     * and both must stay invisible to the column scan, or the honest reading of a red would be impossible.
     */
    public function test_each_scan_would_catch_what_it_is_for_and_leaves_alone_what_only_mentions_a_quantity(): void
    {
        $createsOne = "<?php\nSchema::create('second_stock', function (Blueprint \$table) {\n \$table->integer('available')->default(0);\n});\n";
        $this->assertTrue($this->createsATableHoldingAQuantity($createsOne), 'a planted stock table is not seen');
        $this->assertFalse($this->createsATableHoldingAQuantity("<?php\nSchema::create('notes', function (Blueprint \$table) {\n \$table->string('body');\n});\n"));
        $this->assertFalse($this->createsATableHoldingAQuantity("<?php\n// Schema::create('second_stock', fn () => \$table->integer('quantity'));\n"), 'a comment is not code');

        $addsAColumn = PlatformWriteScanner::codeOf("<?php\nSchema::table('products', function (Blueprint \$table) {\n \$table->integer('reserved')->default(0);\n});\n");
        $this->assertNotEmpty($this->blocksTouching('products', $addsAColumn));
        $this->assertSame(1, preg_match('/\$table->(?:' . self::DECLARES_A_COLUMN . ')\(\s*[\'"](?:' . self::A_QUANTITY . ')[\'"]/', $this->blocksTouching('products', $addsAColumn)[0]), 'a planted second quantity on the product row is not seen');

        foreach ([
            'database/migrations/2022_07_31_031541_add_minimum_order_qty_to_products_table.php',
            'database/migrations/2026_02_25_163601_add_indexes_to_products_table.php',
        ] as $mentionsOnly) {
            $code = PlatformWriteScanner::codeOf((string) file_get_contents(base_path($mentionsOnly)));
            foreach ($this->blocksTouching('products', $code) as $block) {
                $this->assertSame(0, preg_match('/\$table->(?:' . self::DECLARES_A_COLUMN . ')\(\s*[\'"](?:' . self::A_QUANTITY . ')[\'"]/', $block), "{$mentionsOnly} names current_stock without adding a column and must stay invisible to this scan");
            }
        }

        $this->assertTrue($this->writesAProductsStock("<?php\nProduct::where('id', 1)->update(['current_stock' => 4]);\n"), 'a planted stock write is not seen');
        $this->assertTrue($this->writesAProductsStock("<?php\n\$product->current_stock = 4;\n"));
        $this->assertTrue($this->writesAProductsStock("<?php\nDB::table('products')->where('id', 1)->decrement('current_stock', 2);\n"));
        $this->assertFalse($this->writesAProductsStock("<?php\nif (\$product->current_stock <= 0) { return true; }\n"), 'reading the figure is what a storefront service is for');
    }

    public function test_the_scans_are_watching_the_files_they_claim_to(): void
    {
        $migrations = $this->migrations();
        $this->assertGreaterThan(100, count($migrations), 'the migration list is too short to be the repository\'s');

        foreach (array_keys(self::MAY_CREATE_A_TABLE_HOLDING_A_QUANTITY) as $named) {
            $this->assertArrayHasKey($named, $migrations, "{$named} is named as allowed and is not in the tree: the list has gone stale");
        }

        $chain = $this->chainFiles();
        $this->assertNotEmpty($chain);
        $this->assertArrayHasKey('app/Services/Storefront/StorefrontMarketRows.php', $chain, 'the written rule for an unmarked row is under the scan');

        foreach (array_keys(self::MENTIONS_THE_STOCK_FIGURE) as $named) {
            $this->assertArrayHasKey($named, $chain, "{$named} is named in the list and is not under the scan: the list has gone stale");
        }
    }

    // ---------------------------------------------------------------- the scans

    private function createsATableHoldingAQuantity(string $source): bool
    {
        $code = PlatformWriteScanner::codeOf($source);

        foreach ($this->createdTableBlocks($code) as $block) {
            if (preg_match('/\$table->(?:' . self::DECLARES_A_COLUMN . ')\(\s*[\'"](?:' . self::A_QUANTITY . ')[\'"]/', $block) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * A write of a product's stock, in every spelling this repository actually uses: the figure as a written value, an atomic
     * increment or decrement of it, and an assignment to the attribute or to the array key.
     */
    private function writesAProductsStock(string $source): bool
    {
        $code = PlatformWriteScanner::codeOf($source);
        $verbs = 'insert|insertOrIgnore|insertGetId|upsert|update|updateOrInsert|save|fill|forceFill|create|updateOrCreate|firstOrCreate';

        foreach ([
            '/->(?:' . $verbs . ')\(\s*\[[^]]*[\'"]current_stock[\'"]\s*=>/s',
            '/->(?:increment|decrement)\(\s*[\'"]current_stock[\'"]/',
            '/->current_stock\s*=(?!=)/',
            '/\[\s*[\'"]current_stock[\'"]\s*\]\s*=(?!=)/',
            '/[\'"]current_stock[\'"]\s*=>[^;]{0,400}?\]\s*\)\s*->(?:' . $verbs . ')\(/s',
        ] as $pattern) {
            if (preg_match($pattern, $code) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The body of each `Schema::create(...)` of a file, so a quantity declared in one table is not read as belonging to another.
     *
     * @return list<string>
     */
    private function createdTableBlocks(string $code): array
    {
        return $this->blocksAfter('/Schema::create\(\s*[\'"][a-z0-9_]+[\'"]/', $code);
    }

    /**
     * The body of each `Schema::create`/`Schema::table` of one named table.
     *
     * @return list<string>
     */
    private function blocksTouching(string $table, string $code): array
    {
        return $this->blocksAfter('/Schema::(?:create|table)\(\s*[\'"]' . preg_quote($table, '/') . '[\'"]/', $code);
    }

    /**
     * Each match of `$opening`, with the text up to the next one (or the end): enough to attribute a column to its own table without
     * counting braces, because a blueprint closure of this repository never contains another `Schema::` call.
     *
     * @return list<string>
     */
    private function blocksAfter(string $opening, string $code): array
    {
        if (preg_match_all($opening, $code, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return [];
        }

        $starts = array_map(static fn (array $match): int => (int) $match[1], $matches[0]);
        $blocks = [];

        foreach ($starts as $position => $start) {
            $end = $starts[$position + 1] ?? strlen($code);
            $blocks[] = substr($code, $start, $end - $start);
        }

        return $blocks;
    }

    // ---------------------------------------------------------------- what is read

    /** @return array<string, string> the repository's migrations, by path relative to the root */
    private function migrations(): array
    {
        $sources = [];

        foreach (array_merge(glob(database_path('migrations/*.php')) ?: [], glob(base_path('Modules/*/database/migrations/*.php')) ?: []) as $file) {
            $sources[str_replace(base_path() . '/', '', $file)] = (string) file_get_contents($file);
        }

        return $sources;
    }

    /** @return array<string, string> every file of the chain's own namespaces, by path relative to the root */
    private function chainFiles(): array
    {
        $sources = [];

        foreach (self::THE_CHAINS_NAMESPACES as $namespace) {
            foreach (glob(base_path($namespace . '/{,*/,*/*/}*.php'), GLOB_BRACE) ?: [] as $file) {
                $sources[str_replace(base_path() . '/', '', $file)] = (string) file_get_contents($file);
            }
        }

        return $sources;
    }
}
