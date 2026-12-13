<?php

namespace Tests\Unit\Architecture;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ColumnTypeFidelity;
use Tests\Support\DigitalProductVariationsTable;
use Tests\TestCase;

/**
 * One fixture declares `digital_product_variations`, after NINE declared it in seven shapes.
 *
 * The table is read by the product forms, the storefront cart, the till, the digital-delivery paths and the file-deletion
 * sweep, so most world builders in this harness had to create it, and each created it for itself. Measured in the tree on
 * 2026-12-13, against production's
 * `database/migrations/2024_05_26_152030_create_digital_product_variations_table.php` as widened by
 * `database/migrations/2026_05_07_000001_update_all_decimal_columns_to_40_20.php:39`:
 *
 * | shape | files |
 * |---|---|
 * | production's seven columns | `ADiscountThatIsNotAFigureIsRefusedNotCrashedTest`, `EveryPathThatTakesASellersUploadRefusesWhatTheInstallationWillNotTakeTest` |
 * | seven, `price` NOT NULL `default(0)` where production is NULL | `BuildsProductCatalog` |
 * | seven, the same `default(0)`, and `product_id` nullable | `BuildsStaffOrderWorld` |
 * | seven, `price` `decimal(24, 8)`: the shape before the 2026-05-07 sweep | `VendorPanelTestCase` |
 * | five, no `sku` and no `price` | `BuildsStorefrontAddressSchema` |
 * | four, no `variant_key`, `sku` or `price` | `BuildsStaffScopeWorld` |
 * | three, and no timestamps | `UploadedFileExtensionTest` |
 * | two: `id` and `product_id` | `StorefrontCartGuardTest` |
 *
 * Seven of the nine created it UNCONDITIONALLY, so a test that built two of those worlds was an error rather than a
 * silent shadow; the two that guarded with `hasTable` let whichever ran first decide, and the narrowest of them declares
 * two columns of the seven. The application reads `price` at 18 sites, `variant_key` at 13, `file` and `sku` at 3 each,
 * and a read of a column the fixture never declared is silent on SQLite and an error on MySQL.
 *
 * `HarnessColumnTypesMatchProductionTest`, `HarnessMoneyColumnsMatchProductionTest`,
 * `FixturesKeepProductionsNullabilityTest` and `InlineTablesDoNotDivergeFurtherFromProductionTest` each read part of this
 * already -- kind, decimal width, nullability -- and between them none reads a column DEFAULT, which is how `price`
 * `default(0)` survived in two shared traits. A variation inserted without a price came out `0` there and `null` in
 * production, on every engine, and a null price reaching `currencyConverter(float|null)` is the 500 that card #212
 * closed: a fixture that cannot produce the null cannot catch the next one.
 */
class OneFixtureDeclaresDigitalProductVariationsTest extends TestCase
{
    /**
     * The files that may hold `Schema::create('digital_product_variations'`, each with the reason it may.
     *
     * Two, and no more: the owner, and this guard, which plants a two-column table on purpose to prove that the owner
     * widens one rather than leaving it to shadow the correct shape.
     */
    private const MAY_DECLARE_IT = [
        'tests/Support/DigitalProductVariationsTable.php' => 'the one owner',
        'tests/Unit/Architecture/OneFixtureDeclaresDigitalProductVariationsTest.php' => 'plants a narrow table on purpose, to prove the widening',
    ];

    public function test_no_other_test_file_declares_the_table_itself(): void
    {
        $declaredElsewhere = [];

        foreach ($this->everyTestFile() as $path) {
            $relative = substr($path, strlen(base_path()) + 1);
            if (isset(self::MAY_DECLARE_IT[$relative])) {
                continue;
            }

            if (str_contains((string) file_get_contents($path), "Schema::create('digital_product_variations'")) {
                $declaredElsewhere[] = $relative;
            }
        }

        sort($declaredElsewhere);

        $this->assertSame(
            [],
            $declaredElsewhere,
            "These files declare `digital_product_variations` for themselves. Nine did, in seven shapes, and the narrowest held two\n"
            . "of production's seven columns. Call DigitalProductVariationsTable::createOnceAndWiden() instead:\n  "
            . implode("\n  ", $declaredElsewhere),
        );
    }

    /** An exception that no longer declares the table is an exception nobody needs. */
    public function test_every_file_allowed_to_declare_it_still_does(): void
    {
        $idle = [];
        foreach (array_keys(self::MAY_DECLARE_IT) as $relative) {
            if (!str_contains((string) file_get_contents(base_path($relative)), "Schema::create('digital_product_variations'")) {
                $idle[] = $relative;
            }
        }

        $this->assertSame([], $idle, 'these files are allowed to declare the table and do not, so the allowance is stale: ' . implode(', ', $idle));
    }

    public function test_the_owner_declares_every_column_production_declares(): void
    {
        $production = [];
        foreach (array_keys(ColumnTypeFidelity::production()) as $key) {
            [$table, $column] = explode('.', $key, 2);
            if ($table === 'digital_product_variations') {
                $production[] = $column;
            }
        }
        sort($production);

        $this->assertNotSame([], $production, 'the migration scanner found no column of this table, so this guard proves nothing');

        Schema::dropIfExists('digital_product_variations');
        DigitalProductVariationsTable::createOnceAndWiden();
        $declared = Schema::getColumnListing('digital_product_variations');
        sort($declared);

        $this->assertSame(
            [],
            array_values(array_diff($production, $declared)),
            'the owner is narrower than the migrations: ' . implode(', ', array_diff($production, $declared)),
        );
    }

    /**
     * The money column's width is read off the migrations, not off a remembered figure.
     *
     * The create migration says `decimal(24, 8)` and the 2026-05-07 sweep says `DECIMAL(40,20)`; three fixtures carried
     * the first. SQLite stores whatever it is given, so this is a claim about the declaration and not about a value --
     * which is the whole of what bites on MySQL, where half of CI runs.
     */
    public function test_the_owner_carries_the_widened_money_precision_the_sweep_gave_production(): void
    {
        $price = ColumnTypeFidelity::production()['digital_product_variations.price'] ?? null;

        $this->assertNotNull($price, 'the scanner no longer finds this column at all, so the figure below is unchecked');
        $this->assertSame('decimal', $price['type']);
        $this->assertSame(40, $price['precision'], 'production was swept to 40,20; a fixture at 24,8 models the state before it');
        $this->assertSame(20, $price['scale']);
        $this->assertTrue($price['nullable'], 'production leaves a variation price NULL; two shared traits defaulted it to 0');

        $owner = (string) file_get_contents(base_path('tests/Support/DigitalProductVariationsTable.php'));
        $this->assertStringContainsString("decimal('price', 40, 20)->nullable()", $owner);
    }

    /** The default no guard in this harness reads, and the one two shared traits got wrong. */
    public function test_a_variation_with_no_price_keeps_the_null_production_would_keep(): void
    {
        Schema::dropIfExists('digital_product_variations');
        DigitalProductVariationsTable::createOnceAndWiden();

        DB::table('digital_product_variations')->insert(['product_id' => 7]);
        $row = DB::table('digital_product_variations')->where('product_id', 7)->first();

        $this->assertNull($row->price, 'production stores NULL for a variation with no price; two fixtures stored 0');
        $this->assertNull($row->variant_key);
        $this->assertNull($row->sku);
        $this->assertNull($row->file);
    }

    public function test_a_narrower_table_built_first_is_widened_rather_than_left_to_shadow(): void
    {
        Schema::dropIfExists('digital_product_variations');
        Schema::create('digital_product_variations', function (Blueprint $table): void {
            // Production's own two types, so that what this case plants is narrow and nothing else: a wider `product_id`
            // would be a divergence of its own, and {@see InlineTablesDoNotDivergeFurtherFromProductionTest} would read it
            // as this file drifting from production rather than as the two-column table the widening is measured against.
            $table->id();
            $table->integer('product_id');
        });

        DigitalProductVariationsTable::createOnceAndWiden();

        foreach (['variant_key', 'sku', 'price', 'file', 'created_at', 'updated_at'] as $column) {
            $this->assertTrue(
                Schema::hasColumn('digital_product_variations', $column),
                $column . ' is still missing, so a world builder that ran second is still shadowed by one that ran first',
            );
        }
    }

    /** @return list<string> */
    private function everyTestFile(): array
    {
        $files = [];
        $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('tests')));
        foreach ($walk as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }
}
