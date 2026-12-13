<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One declaration of `digital_product_variations`, because nine test files declared it in seven different shapes.
 *
 * Production's shape is `database/migrations/2024_05_26_152030_create_digital_product_variations_table.php`, as altered by
 * `database/migrations/2026_05_07_000001_update_all_decimal_columns_to_40_20.php:39`, which widens `price` to
 * `DECIMAL(40,20) NULL DEFAULT NULL`. That second migration is raw SQL, which is why half the fixtures still carry the
 * pre-alter precision: a reader who opens only the create migration sees `decimal('price', 24, 8)`.
 *
 * Measured in the tree on 2026-12-13, the nine were:
 *
 * | fixture | what it declared | how it differs from production |
 * |---|---|---|
 * | `ADiscountThatIsNotAFigureIsRefusedNotCrashedTest`, `EveryPathThatTakesASellersUploadRefusesWhatTheInstallationWillNotTakeTest` | all seven | nothing -- these two were right |
 * | `BuildsProductCatalog` | all seven | `price` NOT NULL `default(0)` where production is NULL DEFAULT NULL |
 * | `BuildsStaffOrderWorld` | all seven | the same `default(0)`, and `product_id` nullable |
 * | `VendorPanelTestCase` | all seven | `price` `decimal(24, 8)`: the shape before the 2026-05-07 alter |
 * | `BuildsStorefrontAddressSchema` | five | `sku` and `price` absent |
 * | `BuildsStaffScopeWorld` | four | `variant_key`, `sku` and `price` absent |
 * | `UploadedFileExtensionTest` | three | `variant_key`, `sku`, `price` and the timestamps absent |
 * | `StorefrontCartGuardTest` | two | everything but `id` and `product_id` absent |
 *
 * Both kinds of drift are measured, not theoretical. The application reads `price` at 18 sites, `variant_key` at 13, `file`
 * and `sku` at 3 each (`grep -c "digitalVariation\['...'\]"` over `app/`, `Modules/` and `resources/`); a read of a column the
 * fixture never declared is SILENT on SQLite and an error on MySQL, for the reason
 * {@see \Tests\Feature\Catalog\AColumnAFixtureNeverDeclaredIsSilentOnSqliteTest} measures. The `default(0)` is worse than
 * that, because it is silent on every engine: a variation inserted without a price came out `0` in those two worlds and
 * `null` in production, and a null price reaching `currencyConverter(float|null)` is the 500 that card #212 closed. A
 * fixture that cannot produce a null price cannot catch the next one.
 */
final class DigitalProductVariationsTable
{
    /** Production's seven columns, with production's nullability and the widened money precision. */
    public static function declare(Blueprint $table): void
    {
        $table->id();
        $table->integer('product_id');
        $table->string('variant_key')->nullable();
        $table->string('sku')->nullable();
        $table->decimal('price', 40, 20)->nullable();
        $table->string('file')->nullable();
        $table->timestamps();
    }

    /**
     * Create it if it is absent, and WIDEN it if a narrower fixture got there first.
     *
     * Seven of the nine created it unconditionally, so two world builders in one test was already an error; the two that
     * guarded with `hasTable` let the narrowest shape win. Widening removes both: a builder that runs second no longer has
     * to hope the first one declared enough. Every column production allows to be absent from an insert is addable, which
     * is all of them but `product_id`, so a planted table without it is left as it is rather than given a NOT NULL column
     * SQLite cannot add to rows that already exist.
     */
    public static function createOnceAndWiden(): void
    {
        if (!Schema::hasTable('digital_product_variations')) {
            Schema::create('digital_product_variations', static fn (Blueprint $table) => self::declare($table));

            return;
        }

        $missing = array_diff(self::WIDENABLE, Schema::getColumnListing('digital_product_variations'));
        if ($missing === []) {
            return;
        }

        Schema::table('digital_product_variations', static function (Blueprint $table) use ($missing): void {
            foreach ($missing as $column) {
                self::addOne($table, $column);
            }
        });
    }

    /** Production's columns, in production's order. */
    public const COLUMNS = ['id', 'product_id', 'variant_key', 'sku', 'price', 'file', 'created_at', 'updated_at'];

    /** All of them but `id` and `product_id`, which a table that already holds rows cannot be given. */
    private const WIDENABLE = ['variant_key', 'sku', 'price', 'file', 'created_at', 'updated_at'];

    private static function addOne(Blueprint $table, string $column): void
    {
        match ($column) {
            'variant_key' => $table->string('variant_key')->nullable(),
            'sku' => $table->string('sku')->nullable(),
            'price' => $table->decimal('price', 40, 20)->nullable(),
            'file' => $table->string('file')->nullable(),
            'created_at', 'updated_at' => $table->timestamp($column)->nullable(),
            default => null,
        };
    }
}
