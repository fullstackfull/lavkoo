<?php

namespace Tests\Feature\Migrations;

use App\Services\Migrations\DatabaseStructure;
use FilesystemIterator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Tests\Support\Structure\TheInstallation;
use Tests\TestCase;

/**
 * What a model reads and writes is in the database of a shop that imported its installation and ran the migrations.
 *
 * The other worlds of the tests infer a table from the code that reads it, so they have it whether or not anything makes it. That is how six tables and two columns were
 * missing for good while every test passed: a new shop's apps could not start, and no seller could be read.
 */
class EveryTableAndColumnTheCodeNamesIsMadeTest extends TestCase
{
    /** Tables a model names and nothing uses: the model has no caller. */
    private const NOBODY_ASKS_FOR = ['customers', 'referrla_customers'];

    /** Names a model lists that are no column of its table, each with what it is. An entry whose column comes to exist has to leave. */
    private const NO_COLUMN = [
        'ai_setting_logs.action' => 'left in the list of what may be filled; nothing fills it',
        'brands.brand_products_count' => 'a count the query adds',
        'customer_wallets.royalty_points' => 'of the wallet before loyalty points had a table; nothing fills it',
        'digital_product_variations.updated-at' => 'misspelt in the list of what may be filled; Laravel writes updated_at by itself',
        'order_transactions.admin_expense' => 'a sum the report adds',
        'products.seller_id' => 'a cast with nothing to cast: a product names its shop in user_id',
        'sellers.orders_count' => 'a count the query adds',
        'sellers.product_count' => 'a count the query adds',
        'seo_meta_info.product_id' => 'left in the list of what may be filled; the row names what it is about in seoable_id',
    ];

    private const THE_FILE = 'installation-tables/2026_08_07_000001_create_what_the_code_reads_and_no_installation_has.php';

    protected function tearDown(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::dropAllTables();
        }

        parent::tearDown();
    }

    public function test_a_new_shop_has_every_table_and_every_column_the_models_name(): void
    {
        TheInstallation::ofThisTree()->migrated();
        $has = $this->columnsOfTheShop();
        $models = $this->models();
        $this->assertGreaterThan(200, count($models), 'the models were not found');

        $tables = [];
        $columns = [];
        foreach ($models as $model) {
            $table = $model->getTable();
            if (!isset($has[$table])) {
                $tables[] = $table;
                continue;
            }
            foreach ($this->namesOf($model) as $column) {
                if (!in_array(strtolower($column), $has[$table], true)) {
                    $columns[] = "$table.$column";
                }
            }
        }
        sort($tables);
        sort($columns);

        $this->assertSame(
            ['tables nothing makes' => self::NOBODY_ASKS_FOR, 'columns nothing makes' => array_keys(self::NO_COLUMN), 'tables only a query names' => []],
            [
                'tables nothing makes' => array_values(array_unique($tables)),
                'columns nothing makes' => array_values(array_unique($columns)),
                'tables only a query names' => array_values(array_diff($this->tablesTheQueriesName(), array_keys($has), $tables)),
            ],
        );
    }

    public function test_a_shop_that_was_given_them_by_hand_keeps_them_as_they_are(): void
    {
        $byHand = ['meta_app_integrations', 'zender_settings', 'app_carousel_settings', 'notification_template_mappings', 'mtn_cash_transactions', 'mtn_cash_terminals'];
        foreach ($byHand as $table) {
            Schema::dropIfExists($table);
            Schema::create($table, static function (Blueprint $blueprint): void {
                $blueprint->increments('number');
                $blueprint->longText('kept')->nullable();
            });
            DB::table($table)->insert(['kept' => 'as it was']);
        }
        Schema::dropIfExists('sellers');
        Schema::create('sellers', static function (Blueprint $blueprint): void {
            $blueprint->increments('id');
            $blueprint->dateTime('deleted_at')->nullable();
            $blueprint->text('country_code')->nullable();
        });
        DB::table('sellers')->insert(['deleted_at' => '2026-01-02 03:04:05', 'country_code' => '+966']);
        $structure = app(DatabaseStructure::class)->now();

        $file = require database_path(self::THE_FILE);
        $file->up();
        $file->down();

        $this->assertSame($structure, app(DatabaseStructure::class)->now());
        $this->assertSame(['as it was'], array_values(array_unique(array_map(static fn (string $table): string => DB::table($table)->sole()->kept, $byHand))));
        $this->assertSame(['2026-01-02 03:04:05', '+966'], array_values(array_slice((array) DB::table('sellers')->sole(), 1)));
    }

    /** @return array<string, list<string>> */
    private function columnsOfTheShop(): array
    {
        $columns = [];
        foreach (Schema::getTableListing(schema: Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            $columns[$table] = array_map('strtolower', Schema::getColumnListing($table));
        }

        return $columns;
    }

    /** What the model says of its own columns: how it is deleted, when it was written, what may be filled and what is cast. @return list<string> */
    private function namesOf(Model $model): array
    {
        return [
            ...(method_exists($model, 'getDeletedAtColumn') ? [$model->getDeletedAtColumn()] : []),
            ...($model->usesTimestamps() ? array_filter([$model->getCreatedAtColumn(), $model->getUpdatedAtColumn()]) : []),
            ...$model->getFillable(),
            ...array_keys($model->getCasts()),
        ];
    }

    /** @return list<Model> */
    private function models(): array
    {
        $folders = ['app/Models' => 'App\\Models\\'];
        foreach (glob(base_path('Modules/*/app/Models')) ?: [] as $folder) {
            $module = basename(dirname($folder, 2));
            $folders["Modules/$module/app/Models"] = "Modules\\$module\\app\\Models\\";
        }

        $models = [];
        foreach ($folders as $folder => $namespace) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($folder), FilesystemIterator::SKIP_DOTS)) as $file) {
                $class = $namespace . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen(base_path($folder)) + 1));
                if ($file->getExtension() === 'php' && is_subclass_of($class, Model::class) && !(new ReflectionClass($class))->isAbstract()) {
                    $models[] = new $class();
                }
            }
        }

        return $models;
    }

    /** The tables of the installation the ownership register holds, which `TableOwnershipTest` finds in the queries. @return list<string> */
    private function tablesTheQueriesName(): array
    {
        $register = json_decode((string) file_get_contents(base_path('docs/gcc/table-ownership.json')), true, flags: JSON_THROW_ON_ERROR);

        return array_keys($register['tables_of_the_installation']['tables']);
    }
}
