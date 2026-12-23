<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * The indexes the monitoring pages miss are added by running a file, never by pasting SQL (m:430). Each file is driven on a table of its own
 * columns: added, asked for again, taken back, with every row left as it was.
 */
class AnIndexIsAddedByThePathOfItsFileTest extends TestCase
{
    /** @var list<string> */
    private array $built = [];

    protected function tearDown(): void
    {
        foreach ($this->built as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function files(): iterable
    {
        foreach (glob(dirname(__DIR__, 3) . '/database/prepared/*.php') ?: [] as $path) {
            yield basename($path, '.php') => [$path];
        }
    }

    #[DataProvider('files')]
    public function test_a_file_adds_its_indexes_once_and_takes_back_only_its_own(string $path): void
    {
        [$table, $indexes] = $this->tableOf($path);
        $rows = DB::table($table)->get()->toArray();
        $file = require $path;

        $file->up();
        $file->up();

        foreach ($indexes as $name => $columns) {
            $added = array_values(array_filter(Schema::getIndexes($table), static fn (array $index): bool => $index['name'] === $name));
            $this->assertCount(1, $added, "{$name} was not added");
            $this->assertSame($columns, $added[0]['columns']);
            $this->assertFalse($added[0]['unique'], 'a unique key could refuse an honest row');
        }
        $this->assertEquals($rows, DB::table($table)->get()->toArray(), 'adding an index changed a row');

        $file->down();

        $this->assertSame([], array_intersect(array_keys($indexes), array_column(Schema::getIndexes($table), 'name')));
        $this->assertEquals($rows, DB::table($table)->get()->toArray());
    }

    #[DataProvider('files')]
    public function test_an_index_the_shop_has_under_another_name_is_left_alone(string $path): void
    {
        [$table, $indexes] = $this->tableOf($path);
        foreach (array_values($indexes) as $position => $columns) {
            Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->index($columns, 'the_shops_own_' . $position));
        }
        $before = Schema::getIndexes($table);
        $file = require $path;

        $file->up();
        $this->assertEquals($before, Schema::getIndexes($table), 'the same index was built twice');

        $file->down();
        $this->assertEquals($before, Schema::getIndexes($table), 'the way back dropped an index this file never made');
    }

    public function test_a_table_that_is_not_there_is_said_and_the_step_is_not_recorded(): void
    {
        Schema::dropIfExists('paytabs_invoices');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('There is no table paytabs_invoices');

        (require database_path('prepared/2027_03_13_100600_index_paytabs_invoices.php'))->up();
    }

    public function test_no_release_runs_these_files(): void
    {
        $chain = array_map('basename', $this->app->make('migrator')->getMigrationFiles([database_path('migrations'), ...$this->app->make('migrator')->paths()]));

        foreach (self::files() as $name => $file) {
            $this->assertNotContains($name . '.php', $chain);
            $this->assertArrayNotHasKey($name, $chain);
        }
    }

    /**
     * The table the file names, with the columns it names, in the types production declares them.
     *
     * @return array{string, array<string, list<string>>}
     */
    private function tableOf(string $path): array
    {
        $file = require $path;
        $table = (fn (): string => $this->table())->call($file);
        $indexes = (fn (): array => $this->indexes())->call($file);

        Schema::dropIfExists($table);
        $this->built[] = $table;
        Schema::create($table, static function (Blueprint $blueprint) use ($indexes): void {
            foreach (array_unique(array_merge(...array_values($indexes))) as $column) {
                match ($column) {
                    'created_at' => $blueprint->timestamp($column)->nullable(),
                    'storefront_country' => $blueprint->char($column, 2)->default('SA'),
                    'id', 'transaction_id', 'payment_status' => $blueprint->string($column, 100),
                    'is_paid' => $blueprint->boolean($column)->default(false),
                    default => $blueprint->unsignedBigInteger($column),
                };
            }
        });

        $row = ['created_at' => '2026-01-01 10:00:00', 'storefront_country' => 'KW', 'is_paid' => 1];
        DB::table($table)->insert(array_map(
            static fn (string $column): string|int => $row[$column] ?? 7,
            array_combine(Schema::getColumnListing($table), Schema::getColumnListing($table)),
        ));

        return [$table, $indexes];
    }
}
