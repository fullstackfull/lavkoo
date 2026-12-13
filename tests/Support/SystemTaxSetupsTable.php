<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One declaration of `system_tax_setups`, because seven test fixtures declared it and four of them disagreed.
 *
 * Production's shape is `Modules/TaxModule/database/migrations/2025_05_26_115043_create_system_tax_setups_table.php`: eight columns and
 * no migration has altered it since. Measured in the tree on 2026-12-13, the seven fixtures were:
 *
 * | fixture | what it declared |
 * |---|---|
 * | `BuildsApiAddressSchema`, `BuildsTaxModuleWorld`, `CallsSellerProductApi` | production's eight, correctly |
 * | `BuildsProductCatalog`, `RunsBulkImport` | THREE: `id`, `is_active`, `is_default` -- and `is_default` defaulting **true** where production defaults **false** |
 * | `BuildsApiConfigWorld` | FIVE, with `tax_type` nullable and no default, and `is_active` defaulting **false** where production defaults **true** |
 * | `SellerApiOrderScopingTest` | SIX, with `tax_payer` an unbounded string in place of `string(20)` |
 *
 * Every one of them is wrapped in `if (!Schema::hasTable(...))`, so in a test that builds two worlds the one that runs FIRST wins and a
 * three-column table shadows the correct eight. A column no fixture declares is silent on SQLite and an error on MySQL, for the reason
 * {@see \Tests\Feature\Catalog\AColumnAFixtureNeverDeclaredIsSilentOnSqliteTest} measures -- and the two WRONG DEFAULTS are worse than
 * that, because they are silent on every engine: a row inserted as `['id' => 1]` came out `is_default = 1` where production would have
 * written 0, so a query for the default setup answered differently in the test than in the application.
 *
 * The defaults live here, and a fixture ROW is written explicitly by whoever needs one -- {@see seedTheDefaultSetup} -- so no test
 * depends on a default it cannot see.
 */
final class SystemTaxSetupsTable
{
    /** Production's eight columns, with production's nullability, lengths and defaults. */
    public static function declare(Blueprint $table): void
    {
        $table->id();
        $table->string('tax_type', 100)->default('order_wise');
        $table->string('country_code', 20)->nullable()->index();
        $table->string('tax_payer', 20)->nullable()->default('vendor');
        $table->tinyText('tax_ids')->nullable();
        $table->boolean('is_default')->default(false);
        $table->boolean('is_active')->default(true);
        $table->boolean('is_included')->default(false);
        $table->timestamps();
    }

    /**
     * Create it if it is absent, and WIDEN it if an older fixture got there first with fewer columns.
     *
     * The widening is what removes the shadowing: a world builder that runs second no longer has to hope the first one declared enough.
     * Only columns production allows to be absent from an insert are added, which is all seven of them.
     */
    public static function createOnceAndWiden(): void
    {
        if (!Schema::hasTable('system_tax_setups')) {
            Schema::create('system_tax_setups', static fn (Blueprint $table) => self::declare($table));

            return;
        }

        $missing = array_diff(self::COLUMNS, Schema::getColumnListing('system_tax_setups'));
        if ($missing === []) {
            return;
        }

        Schema::table('system_tax_setups', static function (Blueprint $table) use ($missing): void {
            foreach ($missing as $column) {
                self::addOne($table, $column);
            }
        });
    }

    /** The row the tax reads look for. Written out, never inherited from a column default. */
    public static function seedTheDefaultSetup(int $id = 1): void
    {
        DB::table('system_tax_setups')->insert([
            'id' => $id,
            'tax_type' => 'order_wise',
            'tax_payer' => 'vendor',
            'is_default' => true,
            'is_active' => true,
            'is_included' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private const COLUMNS = [
        'id', 'tax_type', 'country_code', 'tax_payer', 'tax_ids', 'is_default', 'is_active', 'is_included', 'created_at', 'updated_at',
    ];

    /**
     * One column, as production declares it.
     *
     * A `switch` rather than a `match` so that each declaration is its own `;`-terminated statement:
     * {@see \Tests\Unit\Architecture\NoTextOrJsonColumnIsGivenADefaultTest} splits source on `;` -- deliberately, so that a chain
     * written over several lines is read whole -- and read `tax_ids`' `tinyText` and `tax_type`'s `default` as one declaration when
     * these eight arms were a single `match` expression. The guard cannot tell alternatives apart, and it is right not to try.
     */
    private static function addOne(Blueprint $table, string $column): void
    {
        switch ($column) {
            case 'tax_type':
                $table->string('tax_type', 100)->default('order_wise');
                break;
            case 'country_code':
                $table->string('country_code', 20)->nullable();
                break;
            case 'tax_payer':
                $table->string('tax_payer', 20)->nullable()->default('vendor');
                break;
            case 'tax_ids':
                $table->tinyText('tax_ids')->nullable();
                break;
            case 'is_default':
                $table->boolean('is_default')->default(false);
                break;
            case 'is_active':
                $table->boolean('is_active')->default(true);
                break;
            case 'is_included':
                $table->boolean('is_included')->default(false);
                break;
            case 'created_at':
            case 'updated_at':
                $table->timestamp($column)->nullable();
                break;
        }
    }
}
