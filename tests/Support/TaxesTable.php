<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One declaration of `taxes`, because eleven test fixtures declared it and they disagreed seven ways.
 *
 * Production's shape is `Modules/TaxModule/database/migrations/2025_05_26_115643_create_taxes_table.php`: seven columns, and no
 * migration has altered it since. Measured in the tree on 2026-12-14, the eleven were:
 *
 * | fixture | what it declared |
 * |---|---|
 * | `StorefrontTaxCommandTest` | production's seven, correctly |
 * | `BuildsStorefrontAddressSchema` | six: production's minus `country_code` |
 * | `SellerMarketGateCoversTheWholeSellerApiTest` | the same six with `decimal(8, 2)` -- SIX decimals narrower than production's `double(23, 8)` |
 * | `StorefrontTaxApproveCommandTest`, `StorefrontTaxReadinessTest` | the same six with `decimal(8, 3)` |
 * | `TaxReportsNeedNoLooseSqlModeTest` | the same six, and `is_default` defaulting **true** where production defaults **false** |
 * | `ProductExportCountryTest`, `BulkImportTargetsAChosenCountryTest`, `StaffBulkImportTest` | TWO: `id` and `is_active` |
 * | `BuildsProductCatalog`, `RunsBulkImport` | ONE: `id` |
 *
 * The one-column pair is what CI found. `Modules/TaxModule/app/Traits/VatTaxManagement.php:44` asks
 * `Tax::where(['is_active' => 1, 'is_default' => 1])`, which on MySQL is `Unknown column 'is_active' in 'where clause'` -- eight errors
 * in the Catalog job of dispatch run 49244038982 -- and on SQLite is no error at all, because with no column of that name in scope the
 * engine reads the double-quoted word as a STRING LITERAL and compares `'is_active' = 1`. The same blindness
 * {@see \Tests\Feature\Catalog\AColumnAFixtureNeverDeclaredIsSilentOnSqliteTest} measures.
 *
 * The wrong default is worse than a missing column, because it is silent on every engine: a row inserted without `is_default` came out
 * as the default tax where production would have written 0.
 *
 * `name` is NOT NULL in production and was nullable in all eleven. It is declared as production declares it here, and the one insert in
 * the tree that omitted it ({@see RunsBulkImport}, three `['id' => n]` rows) names its rows instead -- a tax with no name is a row
 * production refuses, so a fixture that writes one is measuring something the application cannot produce.
 */
final class TaxesTable
{
    /** Production's seven columns, with production's nullability, widths and defaults. */
    public static function declare(Blueprint $table): void
    {
        $table->id();
        $table->string('name');
        $table->double('tax_rate', 23, 8)->default(0);
        $table->string('country_code', 20)->nullable()->index();
        $table->boolean('is_default')->default(false);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    }

    /**
     * Create it if it is absent, and WIDEN it if an older fixture got there first with fewer columns.
     *
     * The widening is what removes the shadowing: every one of the eleven was wrapped in `if (!Schema::hasTable('taxes'))` or ran
     * before its neighbours, so in a test that builds two worlds the one that ran FIRST won and a one-column table stood in for
     * production's seven. `name` is not added to a table that already exists: it is NOT NULL with no default, so adding it to a table
     * that may already hold rows is what MySQL refuses. Everything else production lets an insert leave out.
     */
    public static function createOnceAndWiden(): void
    {
        if (!Schema::hasTable('taxes')) {
            Schema::create('taxes', static fn (Blueprint $table) => self::declare($table));

            return;
        }

        $missing = array_diff(self::WIDENABLE, Schema::getColumnListing('taxes'));
        if ($missing === []) {
            return;
        }

        Schema::table('taxes', static function (Blueprint $table) use ($missing): void {
            foreach ($missing as $column) {
                self::addOne($table, $column);
            }
        });
    }

    /** Every column but `name`, which cannot be added to a table that stands. */
    private const WIDENABLE = ['tax_rate', 'country_code', 'is_default', 'is_active', 'created_at', 'updated_at'];

    /**
     * One column, as production declares it.
     *
     * A `switch` rather than a `match` for the reason {@see SystemTaxSetupsTable::addOne()} records: each declaration has to be its own
     * `;`-terminated statement, because {@see \Tests\Unit\Architecture\NoTextOrJsonColumnIsGivenADefaultTest} splits source on `;`.
     */
    private static function addOne(Blueprint $table, string $column): void
    {
        switch ($column) {
            case 'tax_rate':
                $table->double('tax_rate', 23, 8)->default(0);
                break;
            case 'country_code':
                $table->string('country_code', 20)->nullable();
                break;
            case 'is_default':
                $table->boolean('is_default')->default(false);
                break;
            case 'is_active':
                $table->boolean('is_active')->default(true);
                break;
            case 'created_at':
            case 'updated_at':
                $table->timestamp($column)->nullable();
                break;
        }
    }
}
