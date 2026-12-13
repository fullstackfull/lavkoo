<?php

namespace Tests\Unit\Architecture;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ColumnTypeFidelity;
use Tests\Support\SystemTaxSetupsTable;
use Tests\TestCase;

/**
 * One fixture declares `system_tax_setups`, after TEN declared it and five of them disagreed.
 *
 * `VatTaxManagement` is reached by the product forms, the tills, the bulk import and the storefront, so almost every world builder in
 * this harness has to create this table, and each one created it for itself. Measured in the tree on 2026-12-13:
 *
 * | shape | fixtures |
 * |---|---|
 * | production's eight columns | `BuildsApiAddressSchema`, `BuildsTaxModuleWorld`, `CallsSellerProductApi` |
 * | three: `id`, `is_active`, `is_default`, `is_default` defaulting **true** where production defaults false | `BuildsProductCatalog`, `RunsBulkImport` |
 * | three, with production's defaults | `PlatformMaintenanceModeTest`, `StaffBulkImportTest`, `BulkImportTargetsAChosenCountryTest` |
 * | five, `tax_type` nullable with no default and `is_active` defaulting **false** where production defaults true | `BuildsApiConfigWorld` |
 * | six, `tax_payer` an unbounded string in place of `string(20)` | `SellerApiOrderScopingTest` |
 *
 * Nine of the ten are wrapped in `if (!Schema::hasTable(...))`, so in a test that builds two worlds the FIRST one wins: a three-column
 * table shadows the correct eight and the five columns nobody declared are read as their own names on SQLite and refused on MySQL, the
 * way {@see \Tests\Feature\Catalog\AColumnAFixtureNeverDeclaredIsSilentOnSqliteTest} measures.
 *
 * The two wrong DEFAULTS are the worse half, because no engine complains about either: a row inserted as `['id' => 1]` came out of the
 * three-column fixture as `is_default = 1`, which production would have written 0, and out of the five-column one as `is_active = 0`,
 * which production would have written 1. A query for "the default, active setup" therefore answered differently in a test than in the
 * application, and nothing in either file said so.
 */
class OneFixtureDeclaresSystemTaxSetupsTest extends TestCase
{
    /**
     * The files that may hold `Schema::create('system_tax_setups'`, each with the reason it may.
     *
     * Two, and no more: the owner, and this guard, which has to plant a THREE-column table to prove that the owner widens one rather
     * than leaving it to shadow the correct shape. A fixture cannot be added here to keep its own copy.
     */
    private const MAY_DECLARE_IT = [
        'tests/Support/SystemTaxSetupsTable.php' => 'the one owner',
        'tests/Unit/Architecture/OneFixtureDeclaresSystemTaxSetupsTest.php' => 'plants a narrow table on purpose, to prove the widening',
    ];

    public function test_no_other_test_file_declares_the_table_itself(): void
    {
        $declaredElsewhere = [];

        foreach ($this->everyTestFile() as $path) {
            $relative = substr($path, strlen(base_path()) + 1);
            if (isset(self::MAY_DECLARE_IT[$relative])) {
                continue;
            }

            if (str_contains((string) file_get_contents($path), "Schema::create('system_tax_setups'")) {
                $declaredElsewhere[] = $relative;
            }
        }

        sort($declaredElsewhere);

        $this->assertSame(
            [],
            $declaredElsewhere,
            "These files declare `system_tax_setups` for themselves. Ten did, in five shapes, and the narrowest shadowed the rest.\n"
            . "Call SystemTaxSetupsTable::createOnceAndWiden() instead:\n  " . implode("\n  ", $declaredElsewhere),
        );
    }

    /** An exception that no longer declares the table is an exception nobody needs. */
    public function test_every_file_allowed_to_declare_it_still_does(): void
    {
        $idle = [];
        foreach (array_keys(self::MAY_DECLARE_IT) as $relative) {
            if (!str_contains((string) file_get_contents(base_path($relative)), "Schema::create('system_tax_setups'")) {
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
            if ($table === 'system_tax_setups') {
                $production[] = $column;
            }
        }
        sort($production);

        $this->assertNotSame([], $production, 'the migration scanner found no column of this table, so this guard proves nothing');

        Schema::dropIfExists('system_tax_setups');
        SystemTaxSetupsTable::createOnceAndWiden();
        $declared = Schema::getColumnListing('system_tax_setups');
        sort($declared);

        $this->assertSame(
            [],
            array_values(array_diff($production, $declared)),
            'the owner is narrower than the migration: ' . implode(', ', array_diff($production, $declared)),
        );
    }

    /** The three figures that drifted, read off a built table rather than off the source that claims them. */
    public function test_the_owner_keeps_the_figures_two_fixtures_got_wrong(): void
    {
        Schema::dropIfExists('system_tax_setups');
        SystemTaxSetupsTable::createOnceAndWiden();

        DB::table('system_tax_setups')->insert(['id' => 7]);
        $row = DB::table('system_tax_setups')->where('id', 7)->first();

        $this->assertSame(0, (int) $row->is_default, 'production defaults is_default to false; two fixtures defaulted it to true');
        $this->assertSame(1, (int) $row->is_active, 'production defaults is_active to true; one fixture defaulted it to false');
        $this->assertSame('order_wise', $row->tax_type, 'production defaults tax_type; one fixture left it nullable with no default');
        $this->assertSame('vendor', $row->tax_payer);
    }

    public function test_a_narrower_table_built_first_is_widened_rather_than_left_to_shadow(): void
    {
        Schema::dropIfExists('system_tax_setups');
        Schema::create('system_tax_setups', function (Blueprint $table): void {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(true);
        });

        SystemTaxSetupsTable::createOnceAndWiden();

        foreach (['tax_type', 'country_code', 'tax_payer', 'tax_ids', 'is_included', 'created_at', 'updated_at'] as $column) {
            $this->assertTrue(
                Schema::hasColumn('system_tax_setups', $column),
                $column . ' is still missing, so a world builder that ran second is still shadowed by one that ran first',
            );
        }
    }

    /** A fixture row states what it is. The narrow fixtures inherited `is_default` from a column default no reader could see. */
    public function test_the_seeded_row_states_what_it_is_instead_of_inheriting_it(): void
    {
        Schema::dropIfExists('system_tax_setups');
        SystemTaxSetupsTable::createOnceAndWiden();
        SystemTaxSetupsTable::seedTheDefaultSetup();

        $row = DB::table('system_tax_setups')->where('id', 1)->first();

        $this->assertSame(1, (int) $row->is_default);
        $this->assertSame(1, (int) $row->is_active);
        $this->assertSame(0, (int) $row->is_included);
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
