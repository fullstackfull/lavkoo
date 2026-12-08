<?php

namespace Tests\Unit\Architecture;

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tests\Support\MoneyColumnPrecisionScanner;

/**
 * Every `$casts` key of a module's model names a column one of that module's migrations creates, and every money column of those
 * tables is cast.
 *
 * ## The two defects this was written for, both in `Modules/TaxModule`
 *
 * `order_taxes.tax_rate` is declared `double(23, 8)` -- the same money type as `tax_amount`, `before_tax_amount` and
 * `after_tax_amount` -- and it was the ONLY one of the four left out of `OrderTax::$casts`. Without a cast the driver hands a
 * floating column back as a string and Eloquent passes it through, so the seller app's VAT report received
 * `"tax_rate": "15.00000000"` beside `"tax_amount": 7.5`. It is reached: `Api/v3/VendorTaxReportController` eager-loads
 * `orderTaxes.tax` and returns the rows, and `lavkooappseller:lib/features/vat_management/domain/models/vat_report_model.dart:414`
 * parses the field. That is `OrderMoneyColumnsAreAllCastTest`'s defect exactly -- on a table that guard does not cover, because it
 * reads `orders` and this table belongs to a module.
 *
 * And four casts named columns that no migration creates: `tax_percentage` and `store_id` on `OrderTax`, `is_default` and
 * `is_included` on `TaxAdditionalSetup` (both of those are `system_tax_setups`' columns, not its own). A cast for an attribute
 * that does not exist never fires, so none of them was doing harm -- which is why none of them was noticed. They are the same
 * mistake as a fixture that invents a column: a reader who believes them looks for a column that is not there, and the next
 * person to write a query against `store_id` finds out from production. `CalculateTaxService::calculateTax()` already did:
 * its `$storeData` branch assigns `country_code` and `store_id` on a new `OrderTax` and saves, and `order_taxes` has neither.
 *
 * ## Why the modules, and only the modules
 *
 * The same boundary `TableOwnershipTest` draws. A column of `app/Models` mostly belongs to a table the platform dump creates, and
 * `installation/backup/database.sql` is not in version control, so a migration-source scan cannot see those columns and a guard
 * over them would fail on arrival rather than find anything. The four modules under `Modules/` ship their own migrations, so for
 * their eleven tables the source IS the whole truth -- and nobody had looked.
 */
class EveryCastOfAModuleModelNamesAColumnThatExistsTest extends TestCase
{
    /** Columns Laravel's own Blueprint helpers add without naming, which a column scan would otherwise miss. */
    private const IMPLICIT_COLUMNS = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /** Where the modules declare their own columns. */
    private const THE_MODULE_MIGRATIONS = ['Modules/AI/database/migrations', 'Modules/Blog/database/migrations', 'Modules/TaxModule/database/migrations'];

    /** The Blueprint types that hold money, which the apps parse as numbers and must therefore not arrive as strings. */
    private const MONEY_TYPES = ['decimal', 'unsignedDecimal', 'double', 'float'];

    public function test_every_cast_of_a_module_model_names_a_column_a_migration_creates(): void
    {
        $columns = $this->columnsTheModulesCreate();
        $wrong = [];

        foreach ($this->moduleModels() as $class => $table) {
            if (!array_key_exists($table, $columns)) {
                continue;
            }

            foreach (array_keys($this->castsOf(class: $class)) as $cast) {
                if (!in_array($cast, $columns[$table], true)) {
                    $wrong[] = $class . ' casts `' . $cast . '`, which no migration declares on `' . $table . '`';
                }
            }
        }

        $this->assertSame([], $wrong, "A cast names a column that does not exist:\n  " . implode("\n  ", $wrong));
    }

    /**
     * And the other direction, which is the one that reached a customer: a money column the model does not cast.
     *
     * Only columns the model could expose are asked about -- a table with no model of its own is nobody's answer to serialize.
     */
    public function test_every_money_column_of_a_module_table_is_cast(): void
    {
        $money = $this->moneyColumnsTheModulesCreate();
        $uncast = [];

        foreach ($this->moduleModels() as $class => $table) {
            $casts = $this->castsOf(class: $class);

            foreach ($money[$table] ?? [] as $column) {
                if (!array_key_exists($column, $casts)) {
                    $uncast[] = $class . ' does not cast `' . $table . '.' . $column . '`, which a migration declares as money';
                }
            }
        }

        $this->assertSame(
            [],
            $uncast,
            "A money column reaches a response as whatever the driver hands back:\n  " . implode("\n  ", $uncast),
        );
    }

    /**
     * The branch that would fail, pinned rather than deleted.
     *
     * `CalculateTaxService::calculateTax()` writes `country_code` and `store_id` on an `OrderTax` and saves it. `order_taxes` has
     * neither column, so the save would be refused -- `Unknown column` -- and the sale it is inside would roll back. It has never
     * happened because the branch is behind `if ($storeData)` and the one caller in this repository,
     * `Modules/TaxModule/app/Http/Controllers/Api/V1/TaxController`, passes `storeData: false` explicitly; the rows that production
     * actually writes come from `OrderManager::getAddOrderTaxDetails()`, which names only real columns.
     *
     * It is left in place because the module is vendor code a later update may rewrite, and deleting a branch to make a test pass
     * hides what the next person needs to know. This states it instead: the day someone passes `storeData: true`, or adds the two
     * columns, this test is the thing that tells them which half they have done.
     */
    public function test_the_dead_store_data_branch_still_names_two_columns_that_do_not_exist(): void
    {
        $service = (string) file_get_contents($this->root() . '/Modules/TaxModule/app/Services/CalculateTaxService.php');
        $columns = $this->columnsTheModulesCreate()['order_taxes'];

        foreach (['country_code', 'store_id'] as $column) {
            $this->assertStringContainsString(
                '$orderTaxData->' . $column . ' =',
                $service,
                'the branch no longer writes ' . $column . ': if the write is gone, delete it from this test',
            );
            $this->assertNotContains(
                $column,
                $columns,
                'order_taxes now HAS ' . $column . '. The branch can run -- remove it from this test and from the warning above',
            );
        }

        $this->assertStringContainsString(
            'storeData: false',
            (string) file_get_contents($this->root() . '/Modules/TaxModule/app/Http/Controllers/Api/V1/TaxController.php'),
            'the only caller no longer passes storeData: false, so the branch above is reachable and would fail',
        );
    }

    /**
     * A fixture that builds a module's money column declares it as the migration does -- the hole `HarnessMoneyColumnsMatchProductionTest`
     * cannot see.
     *
     * That guard promises "every money column the shared test harness builds is at least as wide as the column the migrations give
     * production", and it does read the modules' migrations. But `MoneyColumnPrecisionScanner` is written for `decimal` and
     * `unsignedDecimal`, so a production column declared `double` has nothing on the production side of the comparison and its fixture
     * is never checked. Every money column of `Modules/TaxModule` is a `double`, which is the whole of that blind spot.
     *
     * It found one: `BuildsOrderPipelineSchema` built `taxes.tax_rate` as `decimal(8, 2)` where the migration gives
     * `double(23, 8)` -- six decimals narrower, so a rate of 7.125% truncated to 7.13 in that fixture and stayed 7.125 in production,
     * while `BuildsTaxModuleWorld` and `BuildsApiAddressSchema` built the same column faithfully. This compares the TEXT of both
     * declarations, as that guard does, so it needs no database and asks about the shape production is given rather than whichever
     * fixture a suite happened to build.
     */
    public function test_a_fixture_builds_a_module_money_column_as_the_migration_declares_it(): void
    {
        $production = $this->moneyDeclarationsOf(self::THE_MODULE_MIGRATIONS);
        $harness = $this->moneyDeclarationsOf(['tests/Support']);

        $disagree = [];
        foreach ($harness as $where => $declared) {
            [$table, $column] = explode('.', explode('  ', $where)[0]);

            if (!isset($production[$table . '.' . $column])) {
                continue;
            }

            if ($production[$table . '.' . $column] !== $declared) {
                $disagree[] = $where . ' builds ' . $declared . ' and the migration declares ' . $production[$table . '.' . $column];
            }
        }

        $this->assertSame([], $disagree, "A fixture disagrees with the column production is given:\n  " . implode("\n  ", $disagree));
        $this->assertNotEmpty($production, 'no money column of the modules was read, so the comparison above compared nothing');
    }

    /** A scan that found nothing would pass whatever the models did. */
    public function test_the_scan_reads_the_modules_tables_and_models(): void
    {
        $columns = $this->columnsTheModulesCreate();

        $this->assertSame(
            [],
            array_values(array_diff(['order_taxes', 'taxes', 'blogs', 'ai_settings'], array_keys($columns))),
            'the column scan no longer reads the modules migrations',
        );
        $this->assertContains('tax_rate', $columns['order_taxes']);
        $this->assertContains('tax_amount', $this->moneyColumnsTheModulesCreate()['order_taxes'] ?? []);
        $this->assertGreaterThan(5, count($this->moduleModels()), 'the model scan read almost nothing');
    }

    // ---- the scans ------------------------------------------------------------------------------------------------------

    /** @return array<string, list<string>> table => every column a module migration declares on it */
    private function columnsTheModulesCreate(): array
    {
        return $this->declarations(onlyMoney: false);
    }

    /** @return array<string, list<string>> table => the money columns a module migration declares on it */
    private function moneyColumnsTheModulesCreate(): array
    {
        return $this->declarations(onlyMoney: true);
    }

    /**
     * Every `$table-><type>('<column>')` of the modules' migrations, by the table the enclosing call names.
     *
     * The modules' fourteen migrations all pass a literal to `Schema::create` and `Schema::table`, which
     * `TableOwnershipTest::test_a_declaration_is_kept_only_while_the_migration_still_needs_one` keeps true, so the table a
     * declaration belongs to is the nearest literal above it.
     *
     * @return array<string, list<string>>
     */
    private function declarations(bool $onlyMoney): array
    {
        $found = [];

        foreach (glob($this->root() . '/Modules/*/database/migrations/*.php') ?: [] as $file) {
            $table = null;

            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                if (preg_match('/Schema::(?:create|table)\(\s*[\'"]([a-z_]+)[\'"]/', $line, $named) === 1) {
                    $table = $named[1];
                    $found[$table] ??= $onlyMoney ? [] : self::IMPLICIT_COLUMNS;

                    continue;
                }

                if ($table === null || preg_match('/->(\w+)\(\s*[\'"](\w+)[\'"]/', $line, $declared) !== 1) {
                    continue;
                }

                [, $type, $column] = $declared;

                if ($onlyMoney && !in_array($type, self::MONEY_TYPES, true)) {
                    continue;
                }

                if (!$onlyMoney || in_array($type, self::MONEY_TYPES, true)) {
                    $found[$table][] = $column;
                }
            }
        }

        return array_map(static fn (array $columns): array => array_values(array_unique($columns)), $found);
    }

    /**
     * `table.column` (with the file, for a harness declaration) => the declaration text, for every money column in these trees.
     *
     * @param list<string> $trees
     * @return array<string, string>
     */
    private function moneyDeclarationsOf(array $trees): array
    {
        $found = [];

        foreach ($trees as $tree) {
            foreach (glob($this->root() . '/' . $tree . '/{,*/,*/*/}*.php', GLOB_BRACE) ?: [] as $file) {
                $table = null;

                foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                    if (preg_match('/(?:Schema::(?:create|table)|createTableOnce)\(\s*[\'"]([a-z_]+)[\'"]/', $line, $named) === 1) {
                        $table = $named[1];

                        continue;
                    }

                    if (
                        $table === null
                        || preg_match('/->(\w+)\(\s*[\'"](\w+)[\'"]\s*(?:,\s*(\d+)\s*,\s*(\d+))?/', $line, $declared) !== 1
                        || !in_array($declared[1], self::MONEY_TYPES, true)
                    ) {
                        continue;
                    }

                    $text = $declared[1] . '(' . ($declared[3] ?? MoneyColumnPrecisionScanner::IMPLICIT_PRECISION)
                        . ', ' . ($declared[4] ?? MoneyColumnPrecisionScanner::IMPLICIT_SCALE) . ')';
                    $key = $table . '.' . $declared[2];
                    $found[str_starts_with($tree, 'tests') ? $key . '  (' . basename($file) . ')' : $key] = $text;
                }
            }
        }

        return $found;
    }

    /** @return array<class-string<Model>, string> model class => its table, for every Eloquent model of the modules */
    private function moduleModels(): array
    {
        $models = [];

        foreach (glob($this->root() . '/Modules/*/app/Models/*.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);

            if (
                preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1
                || preg_match('/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $source, $name) !== 1
            ) {
                continue;
            }

            $class = trim($namespace[1]) . '\\' . $name[1];

            if (!class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract() || !$reflection->isSubclassOf(Model::class)) {
                continue;
            }

            $models[$class] = (new $class)->getTable();
        }

        return $models;
    }

    /** @return array<string, string> */
    private function castsOf(string $class): array
    {
        $model = new $class;
        $casts = (new ReflectionClass($model))->getProperty('casts');
        $casts->setAccessible(true);

        return $casts->getValue($model);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
