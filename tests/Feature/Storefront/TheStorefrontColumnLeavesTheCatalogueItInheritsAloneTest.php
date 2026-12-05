<?php

namespace Tests\Feature\Storefront;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\TestCase;

/**
 * M2-17, first criterion: every product a Saudi installation already has is a Saudi product once the storefront column exists, and it
 * becomes one WITHOUT a pass over the rows.
 *
 * The distinction is the whole criterion. Two migrations can leave the same catalogue behind and only one of them is acceptable: adding
 * the column with a DEFAULT lets the engine answer for rows it never touches, while adding it empty and then running
 * `UPDATE products SET storefront_country = 'SA'` rewrites every product row in the installation. The second is what the criterion
 * forbids, and nothing in StorefrontCatalogTest could see the difference, because that class runs the migration in setUp and inserts its
 * products afterwards -- so every product it has is one the column already existed for, and the question of what happens to a product
 * that predates the column is never asked.
 *
 * So this class builds the world the other one cannot: a populated `products` table with no such column, which is what a real
 * installation hands the migration.
 */
class TheStorefrontColumnLeavesTheCatalogueItInheritsAloneTest extends TestCase
{
    use BuildsStorefrontCatalog;

    private const MIGRATION = 'migrations/2026_11_25_100000_add_storefront_country_to_products.php';

    private const COLUMN = 'storefront_country';

    /**
     * The catalogue the migration inherits. The ids are deliberately not 1..n and one of them is past the 32-bit boundary, because an id
     * that a rebuild had renumbered would still look right in a contiguous table. One name is Arabic and one price has twenty decimal
     * places, because `products.name` is utf8mb4 and `unit_price` is `decimal(40,20)`: a migration that rebuilt the table under a
     * narrower charset or a shorter decimal would mangle those two columns through DDL alone, writing no row and logging no UPDATE.
     */
    private const THE_CATALOGUE_IT_INHERITS = [
        ['id' => 7, 'name' => 'Vitamin C serum', 'unit_price' => '40.50000000000000000000', 'current_stock' => 12],
        ['id' => 9, 'name' => 'سيروم فيتامين سي', 'unit_price' => '7.12345678901234567890', 'current_stock' => 0],
        ['id' => 4294967297, 'name' => 'Paracetamol 500mg', 'unit_price' => '0.00000000000000000001', 'current_stock' => 3],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCatalogTables();

        foreach (self::THE_CATALOGUE_IT_INHERITS as $index => $product) {
            DB::table('products')->insert($product + [
                'user_id' => 1,
                'added_by' => 'admin',
                'brand_id' => $index + 1,
                'status' => 1,
                'request_status' => 1,
            ]);
        }
    }

    private function theMigration(): object
    {
        return require database_path(self::MIGRATION);
    }

    /** Every column of every product, ordered, as the database holds it now. Values are compared as the driver returns them. */
    private function fingerprintOfTheCatalogue(): array
    {
        return array_map(
            static fn (object $row) => array_map(static fn ($value) => is_null($value) ? null : (string) $value, (array) $row),
            DB::table('products')->orderBy('id')->get()->all(),
        );
    }

    /** Runs the given work and returns every data-modifying statement the connection carried out, ids and all. */
    private function theDataStatementsOf(callable $work): array
    {
        $statements = [];
        DB::listen(function (QueryExecuted $query) use (&$statements) {
            if (preg_match('/^\s*(insert|update|delete|replace|truncate)\b/i', $query->sql)) {
                $statements[] = $query->sql;
            }
        });

        $work();

        return $statements;
    }

    public function test_the_world_this_class_builds_is_the_one_before_the_migration(): void
    {
        $this->assertFalse(
            Schema::hasColumn('products', self::COLUMN),
            'the harness already carries the column, so nothing here is a product that predates the migration',
        );
        $this->assertCount(3, $this->fingerprintOfTheCatalogue());
    }

    public function test_every_product_the_installation_already_had_is_a_saudi_product_after_the_migration(): void
    {
        $this->theMigration()->up();

        $this->assertSame(
            3,
            DB::table('products')->where(self::COLUMN, 'SA')->count(),
            'a product that existed before the column does not answer Saudi, so the catalogue of a live installation would come out of the migration belonging to no market',
        );
        $this->assertSame(0, DB::table('products')->whereNull(self::COLUMN)->count());
    }

    public function test_not_one_row_is_rewritten_to_get_that_answer(): void
    {
        $statements = $this->theDataStatementsOf(fn () => $this->theMigration()->up());

        $this->assertSame(
            [],
            $statements,
            'the migration writes rows to give them their market, so an installation with a real catalogue pays a rewrite of every product row for a value the column default would have answered for free',
        );
        $this->assertSame(3, DB::table('products')->where(self::COLUMN, 'SA')->count(), 'and the answer did not arrive either');
    }

    /** Deliberately says nothing about the new column's value -- that is the case above -- so that a missing default reddens one case and not two. */
    public function test_no_id_changes_and_no_row_loses_or_gains_a_value(): void
    {
        $before = $this->fingerprintOfTheCatalogue();

        $this->theMigration()->up();

        $after = $this->fingerprintOfTheCatalogue();
        $this->assertSame(
            array_column($before, 'id'),
            array_column($after, 'id'),
            'the ids are not the ids the installation had, so every order line, review and cart row that points at a product now points at a different one',
        );

        foreach ($before as $index => $row) {
            foreach ($row as $column => $value) {
                $this->assertSame($value, $after[$index][$column] ?? null, "products.{$column} of id {$row['id']} came out of the migration changed");
            }
            $this->assertSame(count($row) + 1, count($after[$index]), 'the row gained or lost a column besides the storefront one');
        }
    }

    public function test_the_rollback_hands_back_the_catalogue_the_migration_inherited(): void
    {
        $before = $this->fingerprintOfTheCatalogue();
        $this->theMigration()->up();

        $statements = $this->theDataStatementsOf(fn () => $this->theMigration()->down());

        $this->assertFalse(Schema::hasColumn('products', self::COLUMN));
        $this->assertSame($before, $this->fingerprintOfTheCatalogue(), 'the rollback did not hand back the catalogue it was given');
        $this->assertSame([], $statements, 'the rollback rewrites rows, so a recovery costs a write of every product row');
    }
}
